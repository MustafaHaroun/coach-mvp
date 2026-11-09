import { DecimalPipe } from '@angular/common';
import { Component, computed, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { LinkService, Macros, NutritionDay, NutritionWeek, errorMessage, fieldErrors } from '../core/link.service';

interface Form {
  calories: number | null;
  protein_g: number | null;
  carbs_g: number | null;
  fat_g: number | null;
}

const EMPTY: Form = { calories: null, protein_g: null, carbs_g: null, fat_g: null };

/**
 * "This week's nutrition": the client copies daily totals (or a weekly average)
 * from their tracking app. Tap a day to log or correct it.
 */
@Component({
  selector: 'app-nutrition-card',
  imports: [FormsModule, DecimalPipe],
  template: `
    @if (week(); as w) {
      <section class="card nutrition">
        <div class="head">
          <button type="button" class="nav" (click)="goWeek(1)" [disabled]="weeksBack() >= 2 || busy()" aria-label="Previous week">‹</button>
          <div class="title">
            <h2>{{ weeksBack() === 0 ? "This week's nutrition" : weeksBack() === 1 ? 'Last week' : weekLabel(w) }}</h2>
            @if (target()) { <span class="muted">Target {{ target()!.calories | number }} kcal</span> }
          </div>
          <button type="button" class="nav" (click)="goWeek(-1)" [disabled]="weeksBack() === 0 || busy()" aria-label="Next week">›</button>
        </div>

        @if (w.mode === 'day') {
          <div class="days" role="group" aria-label="Days of the week">
            @for (d of w.days; track d.date) {
              <button
                type="button"
                class="day"
                [class.is-logged]="d.logged"
                [class.is-selected]="selected() === d.date"
                [class.is-today]="d.date === today()"
                [disabled]="!d.editable && !d.logged"
                (click)="open(d)"
                [attr.aria-label]="dayLabel(d.date, 'long') + (d.logged ? ', logged ' + d.calories + ' kcal' : ', not logged')"
              >
                <span class="day__name">{{ dayLabel(d.date, 'short') }}</span>
                <span class="day__mark">{{ d.logged ? '✓' : '·' }}</span>
              </button>
            }
          </div>
          <p class="summary">
            @if (w.average?.calories) {
              Average: <strong>{{ w.average!.calories | number }} kcal</strong> · {{ w.days_logged }} of 7 days
            } @else {
              Nothing logged yet.
            }
          </p>
        } @else {
          <p class="summary">
            Weekly average: <strong>{{ w.weekly!.calories | number }} kcal</strong>
            @if (w.weekly!.protein_g) { · {{ w.weekly!.protein_g }} g protein }
          </p>
        }

        @if (selected(); as sel) {
          <form class="editor" (ngSubmit)="save()" novalidate>
            <h3>{{ sel === 'week' ? 'Weekly average' : dayLabel(sel, 'long') }}</h3>
            <div class="grid">
              <label class="field full">
                <span>Calories</span>
                <span class="unit-input">
                  <input type="number" inputmode="numeric" name="calories" [(ngModel)]="form.calories" />
                  <span>kcal</span>
                </span>
              </label>
              <label class="field">
                <span>Protein <em>(optional)</em></span>
                <span class="unit-input"><input type="number" inputmode="numeric" name="protein_g" [(ngModel)]="form.protein_g" /><span>g</span></span>
              </label>
              <label class="field">
                <span>Carbs <em>(optional)</em></span>
                <span class="unit-input"><input type="number" inputmode="numeric" name="carbs_g" [(ngModel)]="form.carbs_g" /><span>g</span></span>
              </label>
              <label class="field">
                <span>Fat <em>(optional)</em></span>
                <span class="unit-input"><input type="number" inputmode="numeric" name="fat_g" [(ngModel)]="form.fat_g" /><span>g</span></span>
              </label>
            </div>

            @if (macroHint(); as hint) {
              <p class="hint" role="status">{{ hint }}</p>
            }
            @if (error()) {
              <p class="alert" role="alert">{{ error() }}</p>
            }

            <button class="btn" type="submit" [disabled]="busy()">{{ busy() ? 'Saving…' : 'Save' }}</button>
            <div class="links">
              @if (isLogged(sel)) {
                <button type="button" class="link" (click)="remove()" [disabled]="busy()">
                  {{ sel === 'week' ? 'Log day by day instead' : 'Remove this day' }}
                </button>
              }
              <button type="button" class="link" (click)="close()" [disabled]="busy()">Cancel</button>
            </div>
          </form>
        } @else {
          @if (w.mode === 'day') {
            @if (canLogToday()) {
              <button class="btn" type="button" (click)="openToday()">{{ todayLogged() ? "Edit today" : 'Log today' }}</button>
            }
            @if (w.weekly_editable) {
              <button type="button" class="link center" (click)="openWeek()">Log a weekly average instead</button>
            }
          } @else if (w.weekly_editable) {
            <button class="btn btn--secondary" type="button" (click)="openWeek()">Edit weekly average</button>
          }
        }
        @if (saved()) {
          <p class="saved" role="status">✓ {{ saved() }}</p>
        }
      </section>
    }
  `,
  styles: `
    .head {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 12px;
    }
    .title {
      flex: 1;
      text-align: center;
    }
    .title h2 {
      font-size: 1.1rem;
      margin: 0;
    }
    .title .muted {
      font-size: 0.9rem;
    }
    .nav {
      width: 44px;
      height: 44px;
      border-radius: 50%;
      border: 1px solid var(--border);
      background: var(--surface);
      color: var(--text);
      font-size: 1.4rem;
      line-height: 1;
    }
    .nav:disabled {
      opacity: 0.3;
    }
    .days {
      display: grid;
      grid-template-columns: repeat(7, 1fr);
      gap: 6px;
    }
    .day {
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 2px;
      min-height: 56px;
      padding: 6px 0;
      border-radius: 10px;
      border: 1px solid var(--border);
      background: var(--surface);
      color: var(--text);
      font: inherit;
    }
    .day:disabled {
      opacity: 0.35;
    }
    .day.is-today {
      border-color: var(--accent);
    }
    .day.is-logged {
      background: color-mix(in srgb, var(--accent) 15%, var(--surface));
    }
    .day.is-selected {
      outline: 2px solid var(--accent);
      outline-offset: 1px;
    }
    .day__name {
      font-size: 0.8rem;
      color: var(--muted);
    }
    .day__mark {
      font-weight: 700;
      color: var(--accent);
    }
    .summary {
      margin: 12px 0;
      text-align: center;
    }
    .editor {
      border-top: 1px solid var(--border);
      padding-top: 12px;
      margin-top: 4px;
    }
    .editor h3 {
      margin: 0 0 10px;
      font-size: 1rem;
    }
    .grid {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 0 8px;
    }
    .grid .full {
      grid-column: 1 / -1;
    }
    .grid .field span em {
      display: block;
    }
    .hint {
      background: color-mix(in srgb, #e0a800 15%, var(--surface));
      padding: 10px 12px;
      border-radius: 10px;
      font-size: 0.92rem;
    }
    .links {
      display: flex;
      justify-content: space-between;
      margin-top: 6px;
    }
    .link {
      background: none;
      border: none;
      color: var(--muted);
      text-decoration: underline;
      font: inherit;
      min-height: 44px;
      padding: 0;
    }
    .link.center {
      display: block;
      margin: 8px auto 0;
    }
    .saved {
      text-align: center;
      font-weight: 600;
      color: var(--accent);
      margin: 10px 0 0;
    }
  `,
})
export class NutritionCard {
  private readonly api = inject(LinkService);

  readonly token = input.required<string>();
  readonly initialWeek = input.required<NutritionWeek>({ alias: 'week' });
  readonly target = input<Macros | null>(null);

  /** The week on screen (null until the first input arrives). */
  private readonly shownWeek = signal<NutritionWeek | null>(null);
  readonly week = computed(() => this.shownWeek() ?? this.initialWeek());
  readonly weeksBack = signal(0);
  readonly selected = signal<string | 'week' | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly saved = signal<string | null>(null);
  form: Form = { ...EMPTY };

  /** Today in the client's own calendar (from the API: the last editable day of the current week). */
  readonly today = computed(() => {
    const days = this.initialWeek().days.filter((d) => d.editable);
    return days[days.length - 1]?.date ?? null;
  });
  readonly canLogToday = computed(() => this.weeksBack() === 0 && this.today() !== null);
  readonly todayLogged = computed(() => !!this.week().days.find((d) => d.date === this.today())?.logged);

  dayLabel(date: string, style: 'short' | 'long'): string {
    const d = new Date(date + 'T00:00:00');
    return style === 'short'
      ? d.toLocaleDateString(undefined, { weekday: 'short' })
      : d.toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'short' });
  }

  weekLabel(w: NutritionWeek): string {
    return 'Week of ' + new Date(w.week_start + 'T00:00:00').toLocaleDateString(undefined, { day: 'numeric', month: 'short' });
  }

  isLogged(sel: string): boolean {
    return sel === 'week' ? !!this.week().weekly : !!this.week().days.find((d) => d.date === sel)?.logged;
  }

  /** A gentle check, never blocking: do the macros roughly match the calories? */
  macroHint(): string | null {
    const { calories, protein_g, carbs_g, fat_g } = this.form;
    if (!calories || protein_g == null || carbs_g == null || fat_g == null) return null;
    const fromMacros = Math.round(protein_g * 4 + carbs_g * 4 + fat_g * 9);
    return Math.abs(fromMacros - calories) / calories > 0.15
      ? `Your macros add up to about ${fromMacros.toLocaleString()} kcal. Double-check the numbers? You can still save.`
      : null;
  }

  open(day: NutritionDay): void {
    this.reset();
    this.selected.set(day.date);
    this.form = day.logged
      ? { calories: day.calories ?? null, protein_g: day.protein_g ?? null, carbs_g: day.carbs_g ?? null, fat_g: day.fat_g ?? null }
      : { ...EMPTY };
  }

  openToday(): void {
    const day = this.week().days.find((d) => d.date === this.today());
    if (day) this.open(day);
  }

  openWeek(): void {
    this.reset();
    this.selected.set('week');
    const w = this.week().weekly;
    this.form = w ? { ...w } : { ...EMPTY };
  }

  close(): void {
    this.selected.set(null);
    this.error.set(null);
  }

  async goWeek(by: 1 | -1): Promise<void> {
    const next = this.weeksBack() + by;
    const start = new Date(this.week().week_start + 'T00:00:00');
    start.setDate(start.getDate() - 7 * by);
    this.busy.set(true);
    this.reset();
    this.selected.set(null);
    try {
      this.shownWeek.set(await this.api.nutritionWeek(this.token(), this.isoDate(start)));
      this.weeksBack.set(next);
    } catch (err) {
      this.error.set(errorMessage(err));
    } finally {
      this.busy.set(false);
    }
  }

  async save(): Promise<void> {
    const sel = this.selected();
    if (!sel) return;
    if (!this.form.calories) {
      this.error.set('Please enter your calories.');
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    try {
      const num = (v: number | null) => (v === null || `${v}` === '' ? null : Math.round(Number(v)));
      this.shownWeek.set(
        await this.api.saveNutrition(this.token(), {
          kind: sel === 'week' ? 'week' : 'day',
          date: sel === 'week' ? this.week().week_start : sel,
          calories: num(this.form.calories)!,
          protein_g: num(this.form.protein_g),
          carbs_g: num(this.form.carbs_g),
          fat_g: num(this.form.fat_g),
        }),
      );
      this.selected.set(null);
      this.saved.set(sel === 'week' ? 'Weekly average saved.' : `${this.dayLabel(sel, 'long')} saved.`);
    } catch (err) {
      this.error.set(Object.values(fieldErrors(err))[0] ?? errorMessage(err));
    } finally {
      this.busy.set(false);
    }
  }

  async remove(): Promise<void> {
    const sel = this.selected();
    if (!sel) return;
    this.busy.set(true);
    try {
      this.shownWeek.set(
        await this.api.deleteNutrition(this.token(), sel === 'week' ? 'week' : 'day', sel === 'week' ? this.week().week_start : sel),
      );
      this.selected.set(null);
    } catch (err) {
      this.error.set(errorMessage(err));
    } finally {
      this.busy.set(false);
    }
  }

  private reset(): void {
    this.error.set(null);
    this.saved.set(null);
  }

  private isoDate(d: Date): string {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
  }
}
