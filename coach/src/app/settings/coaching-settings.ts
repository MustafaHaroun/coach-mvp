import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ApiErrors, toApiErrors } from '../core/api-errors';
import { CheckInsService } from '../core/check-ins.service';
import { ACTIVITY_LABELS, CoachingSettings, GOAL_LABELS } from '../core/models';

/** Reminder timing and the starting-targets formula. */
@Component({
  selector: 'app-coaching-settings',
  imports: [FormsModule],
  template: `
    @if (settings(); as s) {
      <form class="card section" (ngSubmit)="save(s)">
        <h2>Check-in reminders</h2>
        <p class="muted">
          If a client hasn't filled in their check-in, remind them this many hours after the request.
          Up to three reminders; leave a box empty to skip it.
        </p>
        @if (errors()?.message; as message) {
          <p class="alert alert--error" role="alert">{{ message }}</p>
        }
        @if (saved()) {
          <p class="alert alert--success" role="status">Settings saved.</p>
        }
        <div class="row">
          @for (i of [0, 1, 2]; track i) {
            <label class="field">
              <span>Reminder {{ i + 1 }} (hours)</span>
              <input type="number" min="1" max="144" [(ngModel)]="reminders[i]" [name]="'reminder' + i" />
            </label>
          }
        </div>

        <h2>Needs attention</h2>
        <p class="muted">When to flag a client on your home screen.</p>
        <div class="row">
          <label class="field">
            <span>Missed check-in after (hours)</span>
            <input type="number" min="1" max="336" [(ngModel)]="s.attention.missed_check_in_hours" name="att_missed" />
          </label>
          <label class="field">
            <span>Weight stalled: less than (kg in 2 weeks)</span>
            <input type="number" min="0" max="5" step="0.1" [(ngModel)]="s.attention.weight_stall_kg" name="att_stall" />
          </label>
          <label class="field">
            <span>Low adherence: below (out of 10)</span>
            <input type="number" min="1" max="10" [(ngModel)]="s.attention.low_adherence_below" name="att_adh" />
          </label>
        </div>
        <p class="muted small-print">Weight is only checked for clients whose goal is to lose fat or build muscle.</p>

        <h2>Target suggestions</h2>
        <p class="muted">
          After each check-in, simple rules can suggest a calorie change for you to approve. Nothing changes for the client
          until you approve. Suggestions are off until you set both minimums: they never go below them. (You can still set
          any numbers yourself.)
        </p>
        <div class="row">
          <label class="field">
            <span>Minimum calories</span>
            <input type="number" min="0" max="10000" [(ngModel)]="s.min_calories" name="min_calories" placeholder="Not set" />
          </label>
          <label class="field">
            <span>Minimum fat (g)</span>
            <input type="number" min="0" max="1000" [(ngModel)]="s.min_fat_g" name="min_fat_g" placeholder="Not set" />
          </label>
        </div>
        @for (rule of ruleRows; track rule.key) {
          <div class="rule">
            <label class="checkbox">
              <input type="checkbox" [(ngModel)]="s.suggestion_rules[rule.key].enabled" [name]="rule.key + '_on'" />
              <strong>{{ rule.title }}</strong>
            </label>
            <div class="row">
              @if (rule.key === 'fat_loss_stall') {
                <label class="field"><span>Lost less than (kg in 2 weeks)</span>
                  <input type="number" step="0.05" [(ngModel)]="s.suggestion_rules.fat_loss_stall.max_loss_kg" name="fls_kg" /></label>
              }
              @if (rule.key === 'gain_stall') {
                <label class="field"><span>Gained less than (kg in 2 weeks)</span>
                  <input type="number" step="0.05" [(ngModel)]="s.suggestion_rules.gain_stall.min_gain_kg" name="gs_kg" /></label>
              }
              @if (rule.key === 'fat_loss_stall' || rule.key === 'gain_stall') {
                <label class="field"><span>Only if adherence averaged at least</span>
                  <input type="number" min="1" max="10" [(ngModel)]="s.suggestion_rules[rule.key].min_adherence" [name]="rule.key + '_adh'" /></label>
              }
              @if (rule.key === 'fat_loss_fast' || rule.key === 'gain_fast') {
                <label class="field"><span>Faster than (% of body weight per week)</span>
                  <input type="number" step="0.1" [(ngModel)]="s.suggestion_rules[rule.key].max_pct_per_week" [name]="rule.key + '_pct'" /></label>
              }
              <label class="field"><span>Suggest a change of (kcal)</span>
                <input type="number" step="10" [(ngModel)]="s.suggestion_rules[rule.key].calories" [name]="rule.key + '_kcal'" /></label>
            </div>
          </div>
        }
        <p class="muted small-print">Calorie changes come from carbs first, then fat (never below your fat minimum). Protein stays the same.</p>

        <h2>Client privacy</h2>
        <label class="checkbox">
          <input type="checkbox" [(ngModel)]="s.require_device_code" name="require_device_code" />
          <span>
            Ask clients for an email code the first time they open their page on a new phone or computer.
            <small class="muted d-block">
              Extra protection if a client forwards an email. They confirm each device once (valid for 90 days).
            </small>
          </span>
        </label>

        <h2>Starting targets formula</h2>
        <p class="muted">
          Used to suggest calories and macros when a client submits their intake (Mifflin-St Jeor × activity factor,
          then the goal adjustment). You always approve the numbers before the client sees them.
        </p>

        <h3>Activity factors</h3>
        <div class="row">
          @for (level of activityKeys; track level) {
            <label class="field">
              <span>{{ activityLabels[level] }}</span>
              <input type="number" step="0.025" min="1" max="3" [(ngModel)]="s.formula.activity_factors[level]" [name]="'af-' + level" />
            </label>
          }
        </div>

        <h3>Goal adjustment (% of maintenance)</h3>
        <div class="row">
          @for (goal of goalKeys; track goal) {
            <label class="field">
              <span>{{ goalLabels[goal] }}</span>
              <input type="number" step="1" min="-50" max="50" [(ngModel)]="s.formula.goal_adjustment_percent[goal]" [name]="'goal-' + goal" />
            </label>
          }
        </div>

        <h3>Macros</h3>
        <div class="row">
          <label class="field">
            <span>Protein (g per kg body weight)</span>
            <input type="number" step="0.1" min="0.5" max="4" [(ngModel)]="s.formula.protein_g_per_kg" name="protein" />
          </label>
          <label class="field">
            <span>Fat (% of calories)</span>
            <input type="number" step="1" min="10" max="60" [(ngModel)]="s.formula.fat_percent" name="fat" />
          </label>
        </div>
        <p class="muted">Carbs fill the remaining calories.</p>

        <button class="btn btn--primary" type="submit" [disabled]="busy()">Save coaching settings</button>
      </form>
    }
  `,
  styles: `
    .section {
      padding: 24px;
      margin-bottom: 24px;
      max-width: 760px;
    }
    h2:not(:first-child) {
      margin-top: 24px;
    }
    .small-print {
      font-size: 0.88rem;
      margin-top: -8px;
    }
    .rule {
      border-top: 1px solid var(--border);
      padding-top: 10px;
      margin-top: 6px;
    }
    .rule .checkbox {
      margin-bottom: 8px;
    }
    .d-block {
      display: block;
      font-weight: 400;
    }
    h3 {
      font-size: 0.95rem;
      margin: 8px 0;
    }
    .row {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
      gap: 0 12px;
    }
  `,
})
export class CoachingSettingsForm implements OnInit {
  private readonly service = inject(CheckInsService);

  readonly activityLabels = ACTIVITY_LABELS;
  readonly activityKeys = Object.keys(ACTIVITY_LABELS);
  readonly goalLabels = GOAL_LABELS;
  readonly goalKeys = Object.keys(GOAL_LABELS) as (keyof typeof GOAL_LABELS)[];

  readonly ruleRows = [
    { key: 'fat_loss_stall' as const, title: 'Fat loss: weight not moving' },
    { key: 'fat_loss_fast' as const, title: 'Fat loss: losing too fast' },
    { key: 'gain_stall' as const, title: 'Muscle gain: weight not moving' },
    { key: 'gain_fast' as const, title: 'Muscle gain: gaining too fast' },
  ];

  readonly settings = signal<CoachingSettings | null>(null);
  readonly busy = signal(false);
  readonly saved = signal(false);
  readonly errors = signal<ApiErrors | null>(null);
  reminders: (number | null)[] = [null, null, null];

  ngOnInit(): void {
    this.service.coachingSettings().subscribe((s) => this.load(s));
  }

  save(s: CoachingSettings): void {
    this.busy.set(true);
    this.saved.set(false);
    this.errors.set(null);
    const offsets = this.reminders.filter((h): h is number => h !== null && `${h}` !== '').map(Number);
    this.service.saveCoachingSettings({ ...s, reminder_offsets_hours: offsets }).subscribe({
      next: (updated) => {
        this.load(updated);
        this.saved.set(true);
        this.busy.set(false);
      },
      error: (err) => {
        const e = toApiErrors(err);
        const first = Object.values(e.fields)[0];
        this.errors.set({ ...e, message: first ?? e.message });
        this.busy.set(false);
      },
    });
  }

  private load(s: CoachingSettings): void {
    this.settings.set(structuredClone(s));
    this.reminders = [0, 1, 2].map((i) => s.reminder_offsets_hours[i] ?? null);
  }
}
