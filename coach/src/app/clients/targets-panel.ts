import { DatePipe, DecimalPipe } from '@angular/common';
import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { toApiErrors } from '../core/api-errors';
import { AuthService } from '../core/auth.service';
import { CheckInsService } from '../core/check-ins.service';
import { Client, Macros, Suggestion, SuggestionRuleName, Target, TargetsOverview } from '../core/models';
import { formatWeight } from '../core/units';

const RULE_TEXT: Record<SuggestionRuleName, string> = {
  fat_loss_stall: 'Weight has barely moved while adherence is good',
  fat_loss_fast: 'Weight is dropping faster than planned',
  gain_stall: 'Weight has barely moved while adherence is good',
  gain_fast: 'Weight is going up faster than planned',
};

const SOURCE: Record<string, string> = { intake: 'Intake', manual: 'Set by you', suggestion: 'Suggestion' };

/** Current targets, a waiting suggestion, "Change targets", and the full history. */
@Component({
  selector: 'app-targets-panel',
  imports: [FormsModule, DatePipe, DecimalPipe, RouterLink],
  template: `
    <section class="card section">
      <div class="section__header">
        <h2>Targets</h2>
        @if (data() && !editing() && !client().archived_at) {
          <button class="btn" type="button" (click)="startEdit()">Change targets</button>
        }
      </div>

      @if (error()) {
        <p class="alert alert--error" role="alert">{{ error() }}</p>
      }
      @if (notice()) {
        <p class="alert alert--success" role="status">{{ notice() }}</p>
      }

      @if (data(); as d) {
        @if (d.suggestion; as s) {
          <div class="suggestion" role="region" aria-label="Suggested change">
            <p class="suggestion__title">
              Suggestion: {{ s.current.calories | number }} → <strong>{{ s.proposed.calories | number }} kcal</strong>
              ({{ s.proposed.calories > s.current.calories ? '+' : '' }}{{ s.proposed.calories - s.current.calories }})
            </p>
            <p class="muted">
              {{ ruleText[s.rule] }}: {{ weight(s.reason.from_kg) }} → {{ weight(s.reason.to_kg) }} from
              {{ s.reason.from_date | date: 'd MMM' }} to {{ s.reason.to_date | date: 'd MMM' }}
              @if (s.reason.avg_adherence !== null) { · adherence {{ s.reason.avg_adherence }}/10 }.
            </p>
            <p class="muted">
              New macros: {{ s.proposed.protein_g }} g protein · {{ s.proposed.carbs_g }} g carbs · {{ s.proposed.fat_g }} g fat
            </p>
            @if (s.hit_minimum) {
              <p class="warn">Stopped at your minimums (Settings), so the change is smaller than the rule asked for.</p>
            }
            <div class="actions">
              <button class="btn btn--primary" type="button" (click)="approve(s)" [disabled]="busy()">Approve</button>
              <button class="btn" type="button" (click)="startEdit(s)" [disabled]="busy()">Change and approve</button>
              <button class="link-button" type="button" (click)="dismiss(s)" [disabled]="busy()">Dismiss</button>
            </div>
            <p class="muted small">The client sees new numbers only after you approve, and gets a short email.</p>
          </div>
        }

        @if (editing()) {
          <form class="edit" (ngSubmit)="saveEdit()" novalidate>
            <h3>{{ editingSuggestion() ? 'Change the suggestion, then approve' : 'New targets' }}</h3>
            <div class="macros">
              <label class="field"><span>Calories</span><input type="number" min="0" name="calories" [(ngModel)]="form.calories" /></label>
              <label class="field"><span>Protein (g)</span><input type="number" min="0" name="protein" [(ngModel)]="form.protein_g" /></label>
              <label class="field"><span>Carbs (g)</span><input type="number" min="0" name="carbs" [(ngModel)]="form.carbs_g" /></label>
              <label class="field"><span>Fat (g)</span><input type="number" min="0" name="fat" [(ngModel)]="form.fat_g" /></label>
            </div>
            <p class="muted">Macros add up to {{ macroCalories() | number }} kcal.</p>
            <label class="field">
              <span>Note <em>(private, for your records)</em></span>
              <input name="note" [(ngModel)]="note" maxlength="2000" placeholder="e.g. Diet break for the holidays" />
            </label>
            <div class="actions">
              <button class="btn btn--primary" type="submit" [disabled]="busy()">{{ editingSuggestion() ? 'Approve' : 'Save targets' }}</button>
              <button class="btn" type="button" (click)="editing.set(false)" [disabled]="busy()">Cancel</button>
            </div>
          </form>
        }

        @if (d.current; as t) {
          <p class="current">
            <strong>{{ t.calories | number }}</strong> kcal · <strong>{{ t.protein_g }}</strong> g protein ·
            <strong>{{ t.carbs_g }}</strong> g carbs · <strong>{{ t.fat_g }}</strong> g fat
          </p>
          <p class="muted">Since {{ t.approved_at | date: 'd MMM y' }} · {{ source[t.source] ?? t.source }}</p>
        } @else if (!editing()) {
          <p class="muted">No targets yet. Approve the intake suggestion above, or set targets yourself.</p>
        }

        @if (!d.minimums_set) {
          <p class="muted small">
            Automatic suggestions are off until you set your minimum calories and fat in
            <a routerLink="/settings">Settings</a>.
          </p>
        }

        @if (d.history.length > 1) {
          <details class="history">
            <summary>History ({{ d.history.length }} changes)</summary>
            <div class="table-wrap">
              <table class="table">
                <thead>
                  <tr><th>Date</th><th>Calories</th><th class="hide-sm">P / C / F</th><th>How</th><th class="hide-sm">Note</th></tr>
                </thead>
                <tbody>
                  @for (t of d.history; track t.id) {
                    <tr>
                      <td>{{ t.approved_at | date: 'd MMM y' }}</td>
                      <td>{{ t.calories | number }}</td>
                      <td class="hide-sm">{{ t.protein_g }} / {{ t.carbs_g }} / {{ t.fat_g }} g</td>
                      <td>{{ source[t.source] ?? t.source }}</td>
                      <td class="hide-sm">{{ t.note || '—' }}</td>
                    </tr>
                  }
                </tbody>
              </table>
            </div>
          </details>
        }
      } @else {
        <p class="muted">Loading…</p>
      }
    </section>
  `,
  styles: `
    .section {
      padding: 24px;
      margin-bottom: 24px;
    }
    .section__header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      margin-bottom: 12px;
    }
    .section__header h2 {
      margin: 0;
    }
    h3 {
      font-size: 1rem;
      margin: 0 0 8px;
    }
    .suggestion {
      border: 1px solid var(--accent);
      background: var(--accent-soft);
      border-radius: 8px;
      padding: 14px 16px;
      margin-bottom: 16px;
    }
    .suggestion p {
      margin: 0 0 6px;
    }
    .suggestion__title {
      font-size: 1.05rem;
    }
    .warn {
      color: var(--warn-text);
      background: var(--warn-soft);
      padding: 6px 10px;
      border-radius: 6px;
    }
    .actions {
      display: flex;
      gap: 8px;
      align-items: center;
      flex-wrap: wrap;
      margin: 8px 0;
    }
    .edit {
      border-top: 1px solid var(--border);
      padding-top: 12px;
      margin-bottom: 16px;
    }
    .macros {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
      gap: 0 12px;
    }
    .current {
      font-size: 1.1rem;
      margin: 0 0 2px;
    }
    .small {
      font-size: 0.88rem;
    }
    .history {
      margin-top: 16px;
    }
    .history summary {
      cursor: pointer;
      font-weight: 600;
      min-height: 32px;
    }
  `,
})
export class TargetsPanel implements OnInit {
  private readonly service = inject(CheckInsService);
  private readonly auth = inject(AuthService);

  readonly client = input.required<Client>();
  readonly ruleText = RULE_TEXT;
  readonly source = SOURCE;

  readonly data = signal<TargetsOverview | null>(null);
  readonly editing = signal(false);
  readonly editingSuggestion = signal<Suggestion | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  private readonly units = computed(() => this.auth.coach()?.unit_system ?? 'metric');

  form: Macros = { calories: 0, protein_g: 0, carbs_g: 0, fat_g: 0 };
  note = '';

  ngOnInit(): void {
    this.load();
  }

  weight(kg: number): string {
    return formatWeight(kg, this.units());
  }

  macroCalories(): number {
    return (+this.form.protein_g || 0) * 4 + (+this.form.carbs_g || 0) * 4 + (+this.form.fat_g || 0) * 9;
  }

  startEdit(suggestion?: Suggestion): void {
    const from: Macros | Target | null = suggestion?.proposed ?? this.data()?.current ?? null;
    this.form = from
      ? { calories: from.calories, protein_g: from.protein_g, carbs_g: from.carbs_g, fat_g: from.fat_g }
      : { calories: 2000, protein_g: 150, carbs_g: 200, fat_g: 65 };
    this.note = '';
    this.editingSuggestion.set(suggestion ?? null);
    this.editing.set(true);
    this.notice.set(null);
  }

  saveEdit(): void {
    const body = {
      calories: Math.round(+this.form.calories),
      protein_g: Math.round(+this.form.protein_g),
      carbs_g: Math.round(+this.form.carbs_g),
      fat_g: Math.round(+this.form.fat_g),
      note: this.note.trim() || null,
    };
    const s = this.editingSuggestion();
    this.run(
      s ? this.service.approveSuggestion(s.id, body) : this.service.setTargets(this.client().id, body),
      `New targets saved. ${this.firstName()} gets a short email and sees them on their page.`,
    );
  }

  approve(s: Suggestion): void {
    this.run(this.service.approveSuggestion(s.id), `Approved. ${this.firstName()} gets a short email and sees the new targets.`);
  }

  dismiss(s: Suggestion): void {
    this.run(this.service.dismissSuggestion(s.id), 'Suggestion dismissed. Targets stay the same.');
  }

  private firstName(): string {
    return this.client().name.split(' ')[0];
  }

  private run(request: ReturnType<CheckInsService['dismissSuggestion']>, message: string): void {
    this.busy.set(true);
    this.error.set(null);
    request.subscribe({
      next: () => {
        this.busy.set(false);
        this.editing.set(false);
        this.notice.set(message);
        this.load();
      },
      error: (err) => {
        this.error.set(toApiErrors(err).message);
        this.busy.set(false);
      },
    });
  }

  private load(): void {
    this.service.targets(this.client().id).subscribe({
      next: (d) => this.data.set(d),
      error: () => this.error.set('Could not load targets.'),
    });
  }
}
