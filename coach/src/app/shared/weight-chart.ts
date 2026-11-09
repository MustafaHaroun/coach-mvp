import {
  Component,
  ElementRef,
  OnDestroy,
  afterRenderEffect,
  computed,
  input,
  viewChild,
} from '@angular/core';
import {
  CategoryScale,
  Chart,
  LineController,
  LineElement,
  LinearScale,
  PointElement,
  Tooltip,
} from 'chart.js';
import { UnitSystem, WeightPoint } from '../core/models';
import { weightValue } from '../core/units';

Chart.register(LineController, LineElement, PointElement, LinearScale, CategoryScale, Tooltip);

/** Weight trend line. Highlights one date (e.g. the check-in being reviewed). */
@Component({
  selector: 'app-weight-chart',
  template: `
    @if (points().length < 2) {
      <p class="muted">The weight trend appears after two weigh-ins.</p>
    } @else {
      <div class="chart" role="img" [attr.aria-label]="summary()">
        <canvas #canvas></canvas>
      </div>
    }
  `,
  styles: `
    .chart {
      position: relative;
      height: 220px;
    }
  `,
})
export class WeightChart implements OnDestroy {
  readonly points = input.required<WeightPoint[]>();
  readonly units = input<UnitSystem>('metric');
  readonly highlightDate = input<string | null>(null);

  private readonly canvas = viewChild<ElementRef<HTMLCanvasElement>>('canvas');
  private chart?: Chart;

  readonly summary = computed(() => {
    const p = this.points();
    if (p.length < 2) return '';
    const unit = this.units() === 'imperial' ? 'lb' : 'kg';
    return `Weight trend from ${weightValue(p[0].weight_kg, this.units())} ${unit} on ${p[0].date} to ${weightValue(p[p.length - 1].weight_kg, this.units())} ${unit} on ${p[p.length - 1].date}`;
  });

  constructor() {
    afterRenderEffect(() => {
      const canvas = this.canvas()?.nativeElement;
      const points = this.points();
      const units = this.units();
      const highlight = this.highlightDate();
      this.chart?.destroy();
      this.chart = undefined;
      if (!canvas || points.length < 2) return;

      const css = getComputedStyle(document.documentElement);
      const accent = css.getPropertyValue('--accent').trim();
      const muted = css.getPropertyValue('--muted').trim();
      const border = css.getPropertyValue('--border').trim();
      const unit = units === 'imperial' ? 'lb' : 'kg';

      this.chart = new Chart(canvas, {
        type: 'line',
        data: {
          labels: points.map((p) =>
            new Date(p.date + 'T00:00:00').toLocaleDateString(undefined, { day: 'numeric', month: 'short' }),
          ),
          datasets: [
            {
              data: points.map((p) => weightValue(p.weight_kg, units)),
              borderColor: accent,
              backgroundColor: accent,
              tension: 0.25,
              pointRadius: points.map((p) => (p.date === highlight ? 6 : 3)),
              pointHoverRadius: 7,
            },
          ],
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          animation: false,
          plugins: {
            tooltip: { callbacks: { label: (ctx) => `${ctx.parsed.y} ${unit}` } },
          },
          scales: {
            x: { ticks: { color: muted }, grid: { display: false } },
            // At least ±1 kg (or lb) around the data, so a 0.1 change doesn't look dramatic.
            y: {
              suggestedMin: Math.floor(Math.min(...points.map((p) => weightValue(p.weight_kg, units)))) - 1,
              suggestedMax: Math.ceil(Math.max(...points.map((p) => weightValue(p.weight_kg, units)))) + 1,
              ticks: { color: muted, maxTicksLimit: 6, callback: (v) => `${v} ${unit}` },
              grid: { color: border },
            },
          },
        },
      });
    });
  }

  ngOnDestroy(): void {
    this.chart?.destroy();
  }
}
