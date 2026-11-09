import { DatePipe, DecimalPipe } from '@angular/common';
import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { toApiErrors } from '../core/api-errors';
import { AuthService } from '../core/auth.service';
import { CheckInDetailResponse, CheckInsService } from '../core/check-ins.service';
import { CheckIn, MessageTemplate, POSES, Photo, Pose, Suggestion } from '../core/models';
import { formatLength, formatWeight, formatWeightChange } from '../core/units';
import { WeightChart } from '../shared/weight-chart';

@Component({
  selector: 'app-check-in-detail',
  imports: [RouterLink, DatePipe, DecimalPipe, FormsModule, WeightChart],
  template: `
    <p><a routerLink="/inbox">&larr; Inbox</a></p>

    @if (error()) {
      <p class="alert alert--error" role="alert">{{ error() }}</p>
    }

    @if (detail(); as d) {
      @let c = d.data;
      <div class="page-header">
        <div>
          <h1>
            <a [routerLink]="['/clients', c.client?.id]">{{ c.client?.name }}</a>
          </h1>
          <p class="muted">
            Check-in for {{ c.due_date | date: 'EEEE d MMMM' }}
            @if (c.submitted_at) { · sent {{ c.submitted_at | date: 'EEE d MMM, HH:mm' }} }
          </p>
        </div>
        <span class="badge badge--{{ c.status === 'reviewed' ? 'active' : 'onboarding' }}">
          {{ c.status === 'reviewed' ? 'Reviewed' : 'To review' }}
        </span>
      </div>

      <div class="stats">
        <div class="card stat">
          <span class="stat__label">Weight</span>
          <span class="stat__value">{{ weight(c.weight_kg) }}</span>
          @if (change() !== null) {
            <span class="muted">{{ weightChange(change()!) }} vs last check-in</span>
          }
        </div>
        @if (hasField(c, 'adherence')) {
          <div class="card stat">
            <span class="stat__label">Adherence</span>
            <span class="stat__value">{{ c.adherence ?? '—' }}<small>/10</small></span>
          </div>
        }
        @for (m of measurementList(c); track m.label) {
          <div class="card stat">
            <span class="stat__label">{{ m.label }}</span>
            <span class="stat__value">{{ m.value }}</span>
          </div>
        }
      </div>

      @if (suggestion(); as s) {
        <p class="alert suggestion-note" role="status">
          A rule suggests changing targets: {{ s.current.calories | number }} → <strong>{{ s.proposed.calories | number }} kcal</strong>.
          <a [routerLink]="['/clients', c.client?.id]">Review on the client page</a>
        </p>
      }

      @if (answerList(c); as answers) {
        @if (answers.length) {
          <section class="card section">
            <h2>Answers</h2>
            <dl class="answers">
              @for (a of answers; track a.label) {
                <div>
                  <dt>{{ a.label }}</dt>
                  <dd [class.muted]="a.empty">{{ a.value }}</dd>
                </div>
              }
            </dl>
          </section>
        }
      }

      @if (hasField(c, 'notes')) {
        <section class="card section">
          <h2>{{ fieldLabel(c, 'notes', 'Client notes') }}</h2>
          <p class="notes">{{ c.notes || 'No notes.' }}</p>
        </section>
      }

      <section class="card section">
        <h2>Nutrition the week before</h2>
        @if (d.nutrition; as n) {
          <p class="nutrition">
            <strong>{{ n.calories | number }} kcal</strong> average
            @if (d.target) { <span class="muted">(target {{ d.target.calories | number }})</span> }
            @if (n.protein_g) { · {{ n.protein_g }} g protein }
            @if (n.carbs_g) { · {{ n.carbs_g }} g carbs }
            @if (n.fat_g) { · {{ n.fat_g }} g fat }
          </p>
          <p class="muted small-note">
            {{ n.source === 'days' ? n.days_logged + ' of 7 days logged' : 'From a weekly average' }}, the 7 days up to the check-in.
          </p>
        } @else {
          <p class="muted">Nothing logged in the 7 days up to this check-in.</p>
        }
      </section>

      <section class="card section">
        <h2>Weight trend</h2>
        <app-weight-chart [points]="d.weight_history" [units]="units()" [highlightDate]="c.due_date" />
      </section>

      <section class="card section">
        <div class="section__header">
          <h2>Photos</h2>
          @if (d.compare_with.length && c.photos?.length) {
            <label class="compare">
              Compare with
              <select [ngModel]="compareId()" (ngModelChange)="compareId.set(+$event)">
                @for (o of d.compare_with; track o.id) {
                  <option [value]="o.id">{{ o.due_date | date: 'd MMM y' }}</option>
                }
              </select>
            </label>
          }
        </div>

        <!-- Photo links expire after 10 minutes, so images load straight away (not lazily). -->
        @if (!c.photos?.length) {
          <p class="muted">No photos this week.</p>
        } @else {
          <div class="poses">
            @for (pose of poses; track pose) {
              @if (photoFor(c, pose); as current) {
                <figure class="pose">
                  <figcaption>{{ pose }}</figcaption>
                  <div class="pair" [class.pair--single]="!compareTo()">
                    @if (compareTo(); as earlier) {
                      <div>
                        @if (photoFor(earlier, pose); as old) {
                          <img [src]="old.url" [alt]="pose + ' photo from ' + earlier.due_date" />
                        } @else {
                          <div class="missing">No {{ pose }} photo</div>
                        }
                        <span class="muted">{{ earlier.due_date | date: 'd MMM' }}</span>
                      </div>
                    }
                    <div>
                      <img [src]="current.url" [alt]="pose + ' photo from ' + c.due_date" />
                      <span class="muted">{{ c.due_date | date: 'd MMM' }} (this week)</span>
                    </div>
                  </div>
                </figure>
              }
            }
          </div>
        }
      </section>

      <section class="card section">
        <h2>Your reply</h2>
        @if (c.coach_reply) {
          <p class="notes reply">{{ c.coach_reply }}</p>
          <p class="muted">
            @if (c.reply_sent_at) { Emailed {{ c.reply_sent_at | date: 'EEE d MMM, HH:mm' }}. }
          </p>
        }
        @if (reviewError()) {
          <p class="alert alert--error" role="alert">{{ reviewError() }}</p>
        }
        @if (templates().length) {
          <label class="field saved-replies">
            <span>Insert saved reply</span>
            <select [ngModel]="''" (ngModelChange)="insertTemplate($event)">
              <option value="">—</option>
              @for (t of templates(); track t.id) { <option [value]="t.id">{{ t.name }}</option> }
            </select>
          </label>
        }
        <label class="field">
          <span>{{ c.coach_reply ? 'Send another reply' : 'Reply to the client' }} <em>(optional, sent by email)</em></span>
          <textarea rows="5" [(ngModel)]="reply" placeholder="Great week! Let's keep calories the same and…"></textarea>
        </label>
        <div class="form-actions">
          <button class="btn btn--primary" type="button" (click)="review()" [disabled]="busy()">
            {{ reply.trim() ? 'Send reply and mark reviewed' : c.status === 'reviewed' ? 'Reviewed' : 'Mark reviewed' }}
          </button>
        </div>
      </section>
    } @else if (!error()) {
      <p class="muted">Loading…</p>
    }
  `,
  styles: `
    .stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
      gap: 12px;
      margin-bottom: 16px;
    }
    .stat {
      padding: 16px;
      display: flex;
      flex-direction: column;
      gap: 2px;
    }
    .stat__label {
      color: var(--muted);
      font-size: 0.85rem;
    }
    .stat__value {
      font-size: 1.5rem;
      font-weight: 700;
    }
    .stat__value small {
      font-size: 0.9rem;
      color: var(--muted);
    }
    .section {
      padding: 20px;
      margin-bottom: 16px;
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
    .compare {
      display: flex;
      align-items: center;
      gap: 8px;
      font-weight: 500;
    }
    .compare select {
      width: auto;
    }
    .nutrition {
      margin: 0 0 4px;
    }
    .suggestion-note {
      background: var(--accent-soft);
      color: var(--text);
    }
    .saved-replies select {
      max-width: 320px;
    }
    .small-note {
      margin: 0;
      font-size: 0.88rem;
    }
    .answers {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
      gap: 12px 16px;
      margin: 0;
    }
    .answers dt {
      color: var(--muted);
      font-size: 0.85rem;
    }
    .answers dd {
      margin: 2px 0 0;
      font-weight: 600;
      white-space: pre-wrap;
      overflow-wrap: anywhere;
    }
    .notes {
      white-space: pre-wrap;
      margin: 0;
    }
    .reply {
      background: var(--accent-soft);
      padding: 12px;
      border-radius: 8px;
      margin-bottom: 8px;
    }
    .poses {
      display: grid;
      gap: 20px;
    }
    .pose {
      margin: 0;
    }
    .pose figcaption {
      font-weight: 600;
      text-transform: capitalize;
      margin-bottom: 8px;
    }
    .pair {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 12px;
      max-width: 720px;
    }
    .pair--single {
      grid-template-columns: 1fr;
      max-width: 360px;
    }
    .pair img,
    .missing {
      width: 100%;
      aspect-ratio: 3 / 4;
      object-fit: cover;
      border-radius: 8px;
      background: var(--border);
      display: block;
    }
    .missing {
      display: grid;
      place-items: center;
      color: var(--muted);
    }
  `,
})
export class CheckInDetail implements OnInit {
  private readonly service = inject(CheckInsService);
  private readonly auth = inject(AuthService);

  readonly id = input.required<string>();
  readonly poses = POSES;

  readonly detail = signal<CheckInDetailResponse | null>(null);
  readonly compareId = signal<number | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly reviewError = signal<string | null>(null);
  reply = '';

  readonly units = computed(() => this.auth.coach()?.unit_system ?? 'metric');
  readonly templates = signal<MessageTemplate[]>([]);
  readonly suggestion = signal<Suggestion | null>(null);

  /** Adds a saved reply to the reply box, with the client's first name filled in. */
  insertTemplate(id: string): void {
    const t = this.templates().find((x) => x.id === +id);
    if (!t) return;
    const first = this.detail()?.data.client?.name.split(' ')[0] ?? '';
    const text = t.body.replaceAll('{first_name}', first).replaceAll('{coach_name}', this.auth.coach()?.business_name || this.auth.coach()?.name || '');
    this.reply = this.reply ? `${this.reply}\n\n${text}` : text;
  }

  readonly compareTo = computed(() => {
    const d = this.detail();
    return d?.compare_with.find((c) => c.id === this.compareId()) ?? null;
  });

  /** Weight change since the previous weigh-in. */
  readonly change = computed(() => {
    const d = this.detail();
    if (!d || d.data.weight_kg === null) return null;
    const history = d.weight_history.filter((p) => p.date < d.data.due_date);
    const previous = history[history.length - 1];
    return previous ? d.data.weight_kg - previous.weight_kg : null;
  });

  ngOnInit(): void {
    this.service.templates().subscribe((t) => this.templates.set(t));
    this.service.get(+this.id()).subscribe({
      next: (d) => {
        this.detail.set(d);
        if (d.data.client) {
          this.service.targets(d.data.client.id).subscribe((t) => this.suggestion.set(t.suggestion));
        }
        // Default: compare with the earliest photos, i.e. progress since the start.
        const earliest = d.compare_with[d.compare_with.length - 1];
        this.compareId.set(earliest?.id ?? null);
      },
      error: () => this.error.set('This check-in could not be found.'),
    });
  }

  photoFor(checkIn: CheckIn, pose: Pose): Photo | undefined {
    return checkIn.photos?.find((p) => p.pose === pose);
  }

  weight(kg: number | null): string {
    return formatWeight(kg, this.units());
  }

  weightChange(kg: number): string {
    return formatWeightChange(kg, this.units());
  }

  measurementList(c: CheckIn): { label: string; value: string }[] {
    return Object.entries(c.measurements ?? {}).map(([key, cm]) => {
      const id = key.replace(/_cm$/, '');
      return {
        label: this.fieldLabel(c, id, id.charAt(0).toUpperCase() + id.slice(1)),
        value: formatLength(cm as number, this.units()),
      };
    });
  }

  /** Whether the form this check-in was sent with had this field switched on. */
  hasField(c: CheckIn, id: string): boolean {
    return !c.form || c.form.some((f) => f.id === id);
  }

  /** The label the client saw for a field. */
  fieldLabel(c: CheckIn, id: string, fallback: string): string {
    return c.form?.find((f) => f.id === id)?.label ?? fallback;
  }

  /** Answers to the coach's own questions, in form order, with the labels the client saw. */
  answerList(c: CheckIn): { label: string; value: string; empty: boolean }[] {
    const custom = (c.form ?? []).filter((f) => f.id.startsWith('c_'));
    return custom.map((f) => {
      const answer = c.answers?.[f.id];
      if (answer === undefined || answer === null || answer === '') {
        return { label: f.label, value: 'No answer', empty: true };
      }
      let value = String(answer);
      if (f.type === 'yes_no') value = answer ? 'Yes' : 'No';
      if (f.type === 'scale') value = `${answer}/10`;
      if (f.type === 'number' && f.unit) value = `${Number(answer).toLocaleString()} ${f.unit}`;
      return { label: f.label, value, empty: false };
    });
  }

  review(): void {
    const d = this.detail();
    if (!d) return;
    this.busy.set(true);
    this.reviewError.set(null);
    this.service.review(d.data.id, this.reply.trim()).subscribe({
      next: (updated) => {
        this.detail.set({ ...d, data: { ...d.data, ...updated, client: d.data.client } });
        this.reply = '';
        this.busy.set(false);
      },
      error: (err) => {
        this.reviewError.set(toApiErrors(err).message);
        this.busy.set(false);
      },
    });
  }
}
