import { Component, OnInit, computed, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { clearDraft, draftKey, loadDraft, saveDraft } from '../core/draft';
import { LinkInfo, LinkService, errorMessage, fieldErrors } from '../core/link.service';
import { CM_PER_IN, lengthUnit, toCm, toKg, weightUnit } from '../core/units';

interface IntakeModel {
  birth_date: string;
  sex: string;
  height: number | null; // cm (metric)
  height_ft: number | null; // imperial
  height_in: number | null;
  weight: number | null;
  activity_level: string;
  goal: string;
  goal_details: string;
  target_weight: number | null;
  medical_conditions: string;
  medications: string;
  injuries: string;
  diet_history: string;
  diet_style: string;
  allergies: string;
  dislikes: string;
  meals_per_day: number | null;
  waist: number | null;
  hips: number | null;
  chest: number | null;
  consent: boolean;
}

const STEPS = ['About you', 'Your goal', 'Health', 'Food', 'Measurements'];

const EMPTY: IntakeModel = {
  birth_date: '', sex: '', height: null, height_ft: null, height_in: null, weight: null, activity_level: '',
  goal: '', goal_details: '', target_weight: null, medical_conditions: '', medications: '', injuries: '',
  diet_history: '', diet_style: '', allergies: '', dislikes: '', meals_per_day: null,
  waist: null, hips: null, chest: null, consent: false,
};

@Component({
  selector: 'app-intake-form',
  imports: [FormsModule],
  template: `
    <header class="intro">
      <p class="eyebrow">{{ info().coach_name }}</p>
      <h1>Hi {{ info().client_first_name }}, welcome!</h1>
      <p class="muted">A few questions so your coach can set up your plan. About 5 minutes. Your answers are saved on this phone as you go.</p>
    </header>

    <div class="progress" role="progressbar" [attr.aria-valuenow]="step() + 1" aria-valuemin="1" [attr.aria-valuemax]="steps.length">
      <div class="progress__bar" [style.width.%]="((step() + 1) / steps.length) * 100"></div>
    </div>
    <p class="step-label">Step {{ step() + 1 }} of {{ steps.length }} · {{ steps[step()] }}</p>

    <form class="card" (input)="persist()" (change)="persist()" (ngSubmit)="next()" novalidate>
      @switch (step()) {
        @case (0) {
          <label class="field">
            <span>Date of birth</span>
            <input type="date" name="birth_date" [(ngModel)]="m.birth_date" required [max]="maxBirthDate" />
          </label>

          <fieldset class="field">
            <legend>Sex <em>(used for the energy formula)</em></legend>
            <div class="choices choices--3">
              @for (o of sexOptions; track o.value) {
                <label class="choice" [class.is-selected]="m.sex === o.value">
                  <input type="radio" name="sex" [value]="o.value" [(ngModel)]="m.sex" /> {{ o.label }}
                </label>
              }
            </div>
          </fieldset>

          @if (units() === 'imperial') {
            <div class="field">
              <span>Height</span>
              <div class="pair">
                <label class="unit-input"><input type="number" inputmode="numeric" name="height_ft" [(ngModel)]="m.height_ft" aria-label="Feet" /><span>ft</span></label>
                <label class="unit-input"><input type="number" inputmode="numeric" name="height_in" [(ngModel)]="m.height_in" aria-label="Inches" /><span>in</span></label>
              </div>
            </div>
          } @else {
            <label class="field">
              <span>Height</span>
              <span class="unit-input"><input type="number" inputmode="decimal" name="height" [(ngModel)]="m.height" /><span>cm</span></span>
            </label>
          }

          <label class="field">
            <span>Current weight</span>
            <span class="unit-input"><input type="number" inputmode="decimal" step="0.1" name="weight" [(ngModel)]="m.weight" /><span>{{ wUnit() }}</span></span>
          </label>

          <fieldset class="field">
            <legend>How active are you?</legend>
            <div class="choices">
              @for (o of activityOptions; track o.value) {
                <label class="choice choice--wide" [class.is-selected]="m.activity_level === o.value">
                  <input type="radio" name="activity_level" [value]="o.value" [(ngModel)]="m.activity_level" />
                  <span><strong>{{ o.label }}</strong><small>{{ o.hint }}</small></span>
                </label>
              }
            </div>
          </fieldset>
        }
        @case (1) {
          <fieldset class="field">
            <legend>Main goal</legend>
            <div class="choices">
              @for (o of goalOptions; track o.value) {
                <label class="choice choice--wide" [class.is-selected]="m.goal === o.value">
                  <input type="radio" name="goal" [value]="o.value" [(ngModel)]="m.goal" /> {{ o.label }}
                </label>
              }
            </div>
          </fieldset>
          <label class="field">
            <span>What would you like to achieve? <em>(optional)</em></span>
            <textarea name="goal_details" rows="3" [(ngModel)]="m.goal_details" placeholder="e.g. Feel fitter and lose 5 kg by summer"></textarea>
          </label>
          <label class="field">
            <span>Target weight <em>(optional)</em></span>
            <span class="unit-input"><input type="number" inputmode="decimal" step="0.1" name="target_weight" [(ngModel)]="m.target_weight" /><span>{{ wUnit() }}</span></span>
          </label>
        }
        @case (2) {
          <p class="muted">All optional. Only your coach can see this.</p>
          <label class="field"><span>Medical conditions</span><textarea name="medical_conditions" rows="2" [(ngModel)]="m.medical_conditions"></textarea></label>
          <label class="field"><span>Medications</span><textarea name="medications" rows="2" [(ngModel)]="m.medications"></textarea></label>
          <label class="field"><span>Injuries</span><textarea name="injuries" rows="2" [(ngModel)]="m.injuries"></textarea></label>
          <label class="field"><span>Diets you've tried before</span><textarea name="diet_history" rows="2" [(ngModel)]="m.diet_history"></textarea></label>
        }
        @case (3) {
          <label class="field">
            <span>How do you eat? <em>(optional)</em></span>
            <input name="diet_style" [(ngModel)]="m.diet_style" placeholder="e.g. no restrictions, vegetarian, halal" />
          </label>
          <label class="field"><span>Allergies or intolerances <em>(optional)</em></span><textarea name="allergies" rows="2" [(ngModel)]="m.allergies"></textarea></label>
          <label class="field"><span>Foods you don't like <em>(optional)</em></span><textarea name="dislikes" rows="2" [(ngModel)]="m.dislikes"></textarea></label>
          <fieldset class="field">
            <legend>Meals per day <em>(optional)</em></legend>
            <div class="choices choices--6">
              @for (n of [1, 2, 3, 4, 5, 6]; track n) {
                <label class="choice" [class.is-selected]="m.meals_per_day === n">
                  <input type="radio" name="meals_per_day" [value]="n" [(ngModel)]="m.meals_per_day" /> {{ n }}
                </label>
              }
            </div>
          </fieldset>
        }
        @case (4) {
          <p class="muted">Measurements are optional. Measure around the widest point.</p>
          @for (f of measureFields; track f.key) {
            <label class="field">
              <span>{{ f.label }}</span>
              <span class="unit-input"><input type="number" inputmode="decimal" step="0.1" [name]="f.key" [(ngModel)]="m[f.key]" /><span>{{ lUnit() }}</span></span>
            </label>
          }

          <section class="consent">
            <h2>Your data</h2>
            @for (p of info().intake!.consent.paragraphs; track $index) {
              <p>{{ p }}</p>
            }
            <label class="checkbox">
              <input type="checkbox" name="consent" [(ngModel)]="m.consent" />
              <span>I agree that my information, including health details and photos, is stored so my coach can coach me.</span>
            </label>
          </section>
        }
      }

      @if (error()) {
        <p class="alert" role="alert">{{ error() }}</p>
      }

      <div class="nav">
        @if (step() > 0) {
          <button class="btn btn--secondary" type="button" (click)="back()">Back</button>
        }
        <button class="btn" type="submit" [disabled]="busy()">
          {{ isLast() ? (busy() ? 'Sending…' : 'Send to my coach') : 'Next' }}
        </button>
      </div>
    </form>
  `,
})
export class IntakeForm implements OnInit {
  private readonly api = inject(LinkService);

  readonly token = input.required<string>();
  readonly info = input.required<LinkInfo>();
  readonly done = output<void>();

  readonly steps = STEPS;
  readonly step = signal(0);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly isLast = computed(() => this.step() === STEPS.length - 1);
  readonly units = computed(() => this.info().unit_system);
  readonly wUnit = computed(() => weightUnit(this.units()));
  readonly lUnit = computed(() => lengthUnit(this.units()));

  readonly maxBirthDate = new Date(new Date().getFullYear() - 14, 0, 1).toISOString().slice(0, 10);

  readonly sexOptions = [
    { value: 'female', label: 'Female' },
    { value: 'male', label: 'Male' },
    { value: 'other', label: 'Other' },
  ];
  readonly activityOptions = [
    { value: 'sedentary', label: 'Mostly sitting', hint: 'Desk job, little exercise' },
    { value: 'light', label: 'Lightly active', hint: 'Exercise 1–3 days a week' },
    { value: 'moderate', label: 'Moderately active', hint: 'Exercise 3–5 days a week' },
    { value: 'active', label: 'Very active', hint: 'Hard exercise 6–7 days a week' },
    { value: 'very_active', label: 'Extremely active', hint: 'Physical job plus hard training' },
  ];
  readonly goalOptions = [
    { value: 'lose_fat', label: 'Lose fat' },
    { value: 'maintain', label: 'Maintain my weight' },
    { value: 'build_muscle', label: 'Build muscle' },
  ];
  readonly measureFields: { key: 'waist' | 'hips' | 'chest'; label: string }[] = [
    { key: 'waist', label: 'Waist' },
    { key: 'hips', label: 'Hips' },
    { key: 'chest', label: 'Chest' },
  ];

  m: IntakeModel = { ...EMPTY };

  private get key(): string {
    return draftKey('intake', this.info().client_key ?? this.token());
  }

  ngOnInit(): void {
    const draft = loadDraft<IntakeModel & { step: number }>(this.key);
    this.m = { ...EMPTY, goal: this.info().intake?.goal ?? '', ...draft, consent: false };
    if (draft?.step) this.step.set(Math.min(draft.step, STEPS.length - 1));
  }

  persist(): void {
    saveDraft(this.key, { ...this.m, consent: false, step: this.step() });
  }

  back(): void {
    this.error.set(null);
    this.step.update((s) => s - 1);
    this.persist();
    window.scrollTo({ top: 0 });
  }

  async next(): Promise<void> {
    const problem = this.checkStep();
    if (problem) {
      this.error.set(problem);
      return;
    }
    this.error.set(null);

    if (!this.isLast()) {
      this.step.update((s) => s + 1);
      this.persist();
      window.scrollTo({ top: 0 });
      return;
    }

    this.busy.set(true);
    try {
      await this.api.submitIntake(this.token(), this.payload());
      clearDraft(this.key);
      this.done.emit();
    } catch (err) {
      const fields = fieldErrors(err);
      this.error.set(Object.values(fields)[0] ?? errorMessage(err));
    } finally {
      this.busy.set(false);
    }
  }

  private heightCm(): number | null {
    if (this.units() === 'imperial') {
      if (!this.m.height_ft) return null;
      return Math.round(((this.m.height_ft ?? 0) * 12 + (this.m.height_in ?? 0)) * CM_PER_IN * 10) / 10;
    }
    return this.m.height;
  }

  private checkStep(): string | null {
    const m = this.m;
    switch (this.step()) {
      case 0:
        if (!m.birth_date) return 'Please enter your date of birth.';
        if (!m.sex) return 'Please choose an option for sex.';
        if (!this.heightCm()) return 'Please enter your height.';
        if (!m.weight) return 'Please enter your current weight.';
        if (!m.activity_level) return 'Please choose how active you are.';
        return null;
      case 1:
        return m.goal ? null : 'Please choose your main goal.';
      case 4:
        return m.consent ? null : 'Please tick the box to agree, so your coach can store your answers.';
      default:
        return null;
    }
  }

  private payload(): unknown {
    const u = this.units();
    const m = this.m;
    const len = (v: number | null) => (v ? toCm(+v, u) : null);
    return {
      birth_date: m.birth_date,
      sex: m.sex,
      height_cm: this.heightCm(),
      weight_kg: toKg(+m.weight!, u),
      activity_level: m.activity_level,
      goal: m.goal,
      measurements: { waist_cm: len(m.waist), hips_cm: len(m.hips), chest_cm: len(m.chest) },
      answers: {
        goal_details: m.goal_details || null,
        target_weight_kg: m.target_weight ? toKg(+m.target_weight, u) : null,
        medical_conditions: m.medical_conditions || null,
        medications: m.medications || null,
        injuries: m.injuries || null,
        diet_history: m.diet_history || null,
        diet_style: m.diet_style || null,
        allergies: m.allergies || null,
        dislikes: m.dislikes || null,
        meals_per_day: m.meals_per_day,
      },
      consent: m.consent,
      consent_version: this.info().intake!.consent.version,
    };
  }
}
