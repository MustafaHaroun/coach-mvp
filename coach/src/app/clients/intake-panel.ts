import { DatePipe } from '@angular/common';
import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { toApiErrors } from '../core/api-errors';
import { AuthService } from '../core/auth.service';
import { CheckInsService } from '../core/check-ins.service';
import { ACTIVITY_LABELS, Client, INTAKE_ANSWER_LABELS, Intake, Target } from '../core/models';
import { formatLength, formatWeight } from '../core/units';

/**
 * Intake on the client profile: send the link, read the answers, and approve
 * (or change) the suggested starting targets. Nothing reaches the client
 * until the coach approves.
 */
@Component({
  selector: 'app-intake-panel',
  imports: [FormsModule, DatePipe],
  template: `
    <section class="card section">
      <div class="section__header">
        <h2>Intake</h2>
        @if (!client().archived_at && !requestedAt()) {
          <button class="btn" type="button" (click)="sendLink()" [disabled]="busy()">
            {{ intake() ? 'Ask to fill it in again' : 'Ask for intake' }}
          </button>
        }
      </div>

      @if (error()) {
        <p class="alert alert--error" role="alert">{{ error() }}</p>
      }

      @if (sentUrl(); as url) {
        <div class="alert alert--success link-box" role="status">
          <p>
            The intake is on {{ firstName() }}'s to-do list, and we emailed them a link to their page
            ({{ client().email }}). You can also send this link by chat:
          </p>
          <div class="copy">
            <input readonly [value]="url" aria-label="Link to the client's page" (focus)="$any($event.target).select()" />
            <button class="btn" type="button" (click)="copy(url)">{{ copied() ? 'Copied' : 'Copy' }}</button>
          </div>
        </div>
      } @else if (requestedAt()) {
        <p class="waiting">
          ⏳ Asked {{ requestedAt() | date: 'd MMM, HH:mm' }}, waiting for {{ firstName() }} to fill it in.
          It's on their to-do list.
        </p>
      }

      @if (loading()) {
        <p class="muted">Loading…</p>
      } @else if (!intake()) {
        @if (!requestedAt()) {
          <p class="muted">No intake yet. Ask for it and it goes on {{ firstName() }}'s to-do list, with an email to let them know.</p>
        }
      } @else {
        @let i = intake()!;
        <p class="muted">
          Submitted {{ i.submitted_at | date: 'd MMM y, HH:mm' }} · consent given ({{ i.consent_version }})
        </p>

        <dl class="facts">
          <div><dt>Age</dt><dd>{{ i.suggestion.inputs.age }}</dd></div>
          <div><dt>Sex</dt><dd class="cap">{{ i.suggestion.inputs.sex }}</dd></div>
          <div><dt>Height</dt><dd>{{ length(i.suggestion.inputs.height_cm) }}</dd></div>
          <div><dt>Weight</dt><dd>{{ weight(i.weight_kg) }}</dd></div>
          <div><dt>Activity</dt><dd>{{ activityLabels[i.suggestion.inputs.activity_level] }}</dd></div>
          @for (m of measurements(); track m.label) {
            <div><dt>{{ m.label }}</dt><dd>{{ m.value }}</dd></div>
          }
        </dl>

        <dl class="answers">
          @for (a of answers(); track a.label) {
            <div><dt>{{ a.label }}</dt><dd>{{ a.value }}</dd></div>
          }
        </dl>

        @if (!i.approved_at) {
          <div class="approve">
            <h3>Suggested starting targets</h3>
            <p class="muted">
              Maintenance ≈ {{ i.suggestion.maintenance }} kcal (BMR {{ i.suggestion.bmr }}). Change anything you like,
              then approve. The client only sees targets after you approve them.
            </p>
            <div class="macros">
              <label class="field"><span>Calories</span><input type="number" min="0" [(ngModel)]="form.calories" /></label>
              <label class="field"><span>Protein (g)</span><input type="number" min="0" [(ngModel)]="form.protein_g" /></label>
              <label class="field"><span>Carbs (g)</span><input type="number" min="0" [(ngModel)]="form.carbs_g" /></label>
              <label class="field"><span>Fat (g)</span><input type="number" min="0" [(ngModel)]="form.fat_g" /></label>
            </div>
            <p class="muted">Macros add up to {{ macroCalories() }} kcal.</p>
            <label class="field">
              <span>Note <em>(optional, for your records)</em></span>
              <input [(ngModel)]="form.note" />
            </label>
            <button class="btn btn--primary" type="button" (click)="approve(i)" [disabled]="busy()">
              Approve targets
            </button>
          </div>
        }
      }

      @if (target(); as t) {
        <div class="target">
          <h3>Current targets</h3>
          <p class="target__numbers">
            <strong>{{ t.calories }}</strong> kcal ·
            <strong>{{ t.protein_g }}</strong> g protein ·
            <strong>{{ t.carbs_g }}</strong> g carbs ·
            <strong>{{ t.fat_g }}</strong> g fat
          </p>
          <p class="muted">Approved {{ t.approved_at | date: 'd MMM y' }}@if (t.note) { · {{ t.note }} }</p>
        </div>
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
      flex-wrap: wrap;
      margin-bottom: 12px;
    }
    .section__header h2 {
      margin: 0;
    }
    h3 {
      font-size: 1rem;
      margin: 0 0 8px;
    }
    .waiting {
      background: var(--warn-soft);
      color: var(--warn-text);
      padding: 10px 14px;
      border-radius: 8px;
    }
    .link-box p {
      margin: 0 0 8px;
    }
    .copy {
      display: flex;
      gap: 8px;
      margin-bottom: 6px;
    }
    .facts,
    .answers {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
      gap: 12px 16px;
      margin: 0 0 20px;
    }
    .answers {
      grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
    }
    dt {
      color: var(--muted);
      font-size: 0.85rem;
    }
    dd {
      margin: 2px 0 0;
      white-space: pre-wrap;
      overflow-wrap: anywhere;
    }
    .cap {
      text-transform: capitalize;
    }
    .approve,
    .target {
      border-top: 1px solid var(--border);
      padding-top: 16px;
      margin-top: 8px;
    }
    .macros {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
      gap: 0 12px;
    }
    .target__numbers {
      font-size: 1.1rem;
      margin: 0 0 4px;
    }
  `,
})
export class IntakePanel implements OnInit {
  private readonly service = inject(CheckInsService);
  private readonly auth = inject(AuthService);

  readonly client = input.required<Client>();
  readonly activityLabels = ACTIVITY_LABELS;

  readonly intake = signal<Intake | null>(null);
  readonly target = signal<Target | null>(null);
  readonly sentUrl = signal<string | null>(null);
  /** When the coach asked for the intake, while the client hasn't filled it in yet. */
  readonly requestedAt = signal<string | null>(null);
  readonly copied = signal(false);
  readonly loading = signal(true);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);

  form = { calories: 0, protein_g: 0, carbs_g: 0, fat_g: 0, note: '' };

  private readonly units = computed(() => this.auth.coach()?.unit_system ?? 'metric');
  readonly firstName = computed(() => this.client().name.split(' ')[0]);

  readonly answers = computed(() => {
    const a = this.intake()?.answers ?? {};
    return Object.keys(INTAKE_ANSWER_LABELS)
      .filter((key) => a[key] !== undefined && a[key] !== '')
      .map((key) => ({
        label: INTAKE_ANSWER_LABELS[key],
        value: key === 'target_weight_kg' ? formatWeight(+a[key], this.units()) : String(a[key]),
      }));
  });

  readonly measurements = computed(() => {
    const labels: Record<string, string> = { waist_cm: 'Waist', hips_cm: 'Hips', chest_cm: 'Chest' };
    return Object.entries(this.intake()?.measurements ?? {}).map(([k, cm]) => ({
      label: labels[k] ?? k,
      value: formatLength(cm as number, this.units()),
    }));
  });

  macroCalories(): number {
    return this.form.protein_g * 4 + this.form.carbs_g * 4 + this.form.fat_g * 9;
  }

  ngOnInit(): void {
    this.service.intake(this.client().id).subscribe({
      next: ({ requested_at, intake, current_target }) => {
        this.requestedAt.set(requested_at);
        this.intake.set(intake);
        this.target.set(current_target);
        if (intake && !intake.approved_at) {
          const s = intake.suggestion;
          this.form = { calories: s.calories, protein_g: s.protein_g, carbs_g: s.carbs_g, fat_g: s.fat_g, note: '' };
        }
        this.loading.set(false);
      },
      error: () => {
        this.error.set('Could not load the intake.');
        this.loading.set(false);
      },
    });
  }

  weight(kg: number): string {
    return formatWeight(kg, this.units());
  }

  length(cm: number): string {
    return formatLength(cm, this.units());
  }

  sendLink(): void {
    if (this.intake() && !confirm(`Ask ${this.firstName()} to fill in the intake again? It goes back on their to-do list.`)) return;
    this.busy.set(true);
    this.error.set(null);
    this.service.sendIntakeLink(this.client().id).subscribe({
      next: ({ url, intake_requested_at }) => {
        this.sentUrl.set(url);
        this.requestedAt.set(intake_requested_at);
        this.copied.set(false);
        this.busy.set(false);
      },
      error: (err) => {
        this.error.set(toApiErrors(err).message);
        this.busy.set(false);
      },
    });
  }

  async copy(url: string): Promise<void> {
    await navigator.clipboard.writeText(url);
    this.copied.set(true);
  }

  approve(intake: Intake): void {
    this.busy.set(true);
    this.error.set(null);
    this.service
      .approveIntake(this.client().id, intake.id, {
        calories: Math.round(+this.form.calories),
        protein_g: Math.round(+this.form.protein_g),
        carbs_g: Math.round(+this.form.carbs_g),
        fat_g: Math.round(+this.form.fat_g),
        note: this.form.note.trim() || null,
      })
      .subscribe({
        next: (target) => {
          this.target.set(target);
          this.intake.set({ ...intake, approved_at: target.approved_at });
          this.busy.set(false);
        },
        error: (err) => {
          this.error.set(toApiErrors(err).message);
          this.busy.set(false);
        },
      });
  }
}
