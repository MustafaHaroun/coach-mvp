import { DatePipe, DecimalPipe } from '@angular/common';
import {
  Component,
  ElementRef,
  OnDestroy,
  OnInit,
  afterRenderEffect,
  inject,
  input,
  signal,
  viewChild,
} from '@angular/core';
import { BarController, BarElement, CategoryScale, Chart, LineController, LineElement, LinearScale, PointElement, Tooltip } from 'chart.js';
import { CheckInsService } from '../core/check-ins.service';
import { Client, MacroValues, NutritionSummary } from '../core/models';

Chart.register(BarController, BarElement, LineController, LineElement, PointElement, LinearScale, CategoryScale, Tooltip);

/** What the client logged in the last 4 weeks, against their approved targets. */
@Component({
  selector: 'app-nutrition-panel',
  imports: [DatePipe, DecimalPipe],
  template: `
    <section class="card section">
      <h2>Nutrition</h2>
      @if (data(); as d) {
        @if (!d.daily.length && !hasAnyWeek(d)) {
          <p class="muted">Nothing logged yet. Clients log calories and macros on their personal page.</p>
        } @else {
          @if (d.daily.length >= 2) {
            <div class="chart" role="img" aria-label="Daily calories over the last 4 weeks">
              <canvas #canvas></canvas>
            </div>
          }
          <div class="table-wrap">
            <table class="table">
              <thead>
                <tr>
                  <th>Week of</th>
                  <th>Logged</th>
                  <th>Calories</th>
                  <th class="hide-sm">Protein</th>
                  <th class="hide-sm">Carbs</th>
                  <th class="hide-sm">Fat</th>
                </tr>
              </thead>
              <tbody>
                @for (w of d.weeks; track w.week_start) {
                  <tr>
                    <td>{{ w.week_start | date: 'd MMM' }}</td>
                    <td>{{ w.mode === 'week' ? 'Weekly average' : w.days_logged + '/7 days' }}</td>
                    <td>
                      @if (w.average?.calories) {
                        {{ w.average!.calories | number }}
                        @if (diff(w.average!, 'calories'); as delta) { <span class="delta">{{ delta }}</span> }
                      } @else { — }
                    </td>
                    <td class="hide-sm">{{ grams(w.average?.protein_g) }}</td>
                    <td class="hide-sm">{{ grams(w.average?.carbs_g) }}</td>
                    <td class="hide-sm">{{ grams(w.average?.fat_g) }}</td>
                  </tr>
                }
              </tbody>
            </table>
          </div>
          @if (d.target) {
            <p class="muted small">
              Target: {{ d.target.calories | number }} kcal · {{ d.target.protein_g }} g protein · {{ d.target.carbs_g }} g carbs ·
              {{ d.target.fat_g }} g fat. Weekly numbers are averages of the days logged.
            </p>
          }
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
    .chart {
      position: relative;
      height: 200px;
      margin-bottom: 12px;
    }
    .delta {
      color: var(--muted);
      font-size: 0.85rem;
      margin-left: 4px;
    }
    .small {
      font-size: 0.88rem;
      margin: 8px 0 0;
    }
  `,
})
export class NutritionPanel implements OnInit, OnDestroy {
  private readonly service = inject(CheckInsService);

  readonly client = input.required<Client>();
  readonly data = signal<NutritionSummary | null>(null);
  private readonly canvas = viewChild<ElementRef<HTMLCanvasElement>>('canvas');
  private chart?: Chart;

  constructor() {
    afterRenderEffect(() => {
      const canvas = this.canvas()?.nativeElement;
      const d = this.data();
      this.chart?.destroy();
      this.chart = undefined;
      if (!canvas || !d || d.daily.length < 2) return;

      const css = getComputedStyle(document.documentElement);
      const accent = css.getPropertyValue('--accent').trim();
      const muted = css.getPropertyValue('--muted').trim();
      const border = css.getPropertyValue('--border').trim();
      const labels = d.daily.map((x) =>
        new Date(x.date + 'T00:00:00').toLocaleDateString(undefined, { day: 'numeric', month: 'short' }),
      );

      this.chart = new Chart(canvas, {
        type: 'bar',
        data: {
          labels,
          datasets: [
            { type: 'bar', data: d.daily.map((x) => x.calories), backgroundColor: accent, borderRadius: 4, label: 'Calories' },
            ...(d.target
              ? [{
                  type: 'line' as const,
                  data: d.daily.map(() => d.target!.calories),
                  borderColor: muted,
                  borderDash: [6, 4],
                  pointRadius: 0,
                  label: 'Target',
                }]
              : []),
          ],
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          animation: false,
          plugins: { tooltip: { callbacks: { label: (ctx) => `${ctx.dataset.label}: ${ctx.parsed.y} kcal` } } },
          scales: {
            x: { ticks: { color: muted }, grid: { display: false } },
            y: { beginAtZero: true, ticks: { color: muted }, grid: { color: border } },
          },
        },
      });
    });
  }

  ngOnInit(): void {
    this.service.nutrition(this.client().id).subscribe((d) => this.data.set(d));
  }

  ngOnDestroy(): void {
    this.chart?.destroy();
  }

  hasAnyWeek(d: NutritionSummary): boolean {
    return d.weeks.some((w) => w.average);
  }

  grams(v: number | null | undefined): string {
    return v == null ? '—' : `${v} g`;
  }

  /** "−40 (−2%)" against the target, or nothing when there is no target. */
  diff(avg: MacroValues, key: 'calories'): string | null {
    const target = this.data()?.target?.[key];
    const value = avg[key];
    if (!target || value == null) return null;
    const delta = value - target;
    const pct = Math.abs(Math.round((delta / target) * 100));
    const sign = delta > 0 ? '+' : delta < 0 ? '−' : '±';
    return `${sign}${Math.abs(delta)} (${pct === 0 ? '<1' : sign + pct}%)`;
  }
}
