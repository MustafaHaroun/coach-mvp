import { DatePipe, DecimalPipe } from '@angular/common';
import { Component, inject, input, signal } from '@angular/core';
import { LinkService, Plan, errorMessage } from '../core/link.service';

const GOALS: Record<Plan['goal'], string> = {
  lose_fat: 'Lose fat',
  maintain: 'Maintain my weight',
  build_muscle: 'Build muscle',
};

/** "My plan": the client's goal and the daily targets their coach approved. */
@Component({
  selector: 'app-plan-card',
  imports: [DatePipe, DecimalPipe],
  template: `
    <section class="card plan">
      <h2>My plan</h2>
      <p class="goal">Goal: <strong>{{ goals[plan().goal] }}</strong></p>

      @if (plan().target; as t) {
        <div class="numbers">
          <div class="big"><strong>{{ t.calories | number }}</strong><span>kcal a day</span></div>
          <div><strong>{{ t.protein_g }} g</strong><span>protein</span></div>
          <div><strong>{{ t.carbs_g }} g</strong><span>carbs</span></div>
          <div><strong>{{ t.fat_g }} g</strong><span>fat</span></div>
        </div>
        <p class="muted since">Set by your coach on {{ t.since | date: 'd MMMM' }}.</p>
      } @else {
        <p class="muted">Your coach will set your daily targets soon.</p>
      }

      @if (plan().report; as r) {
        <div class="report">
          <div>
            <strong>Progress report</strong>
            <span class="muted">{{ r.period_from | date: 'd MMM' }} – {{ r.period_to | date: 'd MMM y' }}</span>
          </div>
          <button class="btn btn--secondary" type="button" (click)="download()" [disabled]="busy()">
            {{ busy() ? 'Opening…' : 'Download PDF' }}
          </button>
          @if (error()) { <p class="alert" role="alert">{{ error() }}</p> }
        </div>
      }
    </section>
  `,
  styles: `
    .plan h2 {
      font-size: 1.1rem;
      margin: 0 0 4px;
    }
    .goal {
      margin: 0 0 12px;
    }
    .numbers {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 8px;
    }
    .numbers > div {
      background: color-mix(in srgb, var(--accent) 10%, var(--surface));
      border-radius: 10px;
      padding: 10px;
      display: flex;
      flex-direction: column;
      align-items: center;
      text-align: center;
    }
    .numbers .big {
      grid-column: 1 / -1;
    }
    .numbers strong {
      font-size: 1.15rem;
    }
    .numbers .big strong {
      font-size: 1.8rem;
    }
    .numbers span {
      font-size: 0.85rem;
      color: var(--muted);
    }
    .report {
      border-top: 1px solid var(--border);
      margin-top: 14px;
      padding-top: 14px;
      display: grid;
      gap: 10px;
    }
    .report div {
      display: flex;
      flex-direction: column;
    }
    .since {
      font-size: 0.85rem;
      margin: 10px 0 0;
    }
  `,
})
export class PlanCard {
  private readonly api = inject(LinkService);

  readonly plan = input.required<Plan>();
  readonly token = input.required<string>();
  readonly goals = GOALS;
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);

  async download(): Promise<void> {
    this.busy.set(true);
    this.error.set(null);
    try {
      window.location.href = await this.api.reportUrl(this.token());
    } catch (err) {
      this.error.set(errorMessage(err));
    } finally {
      this.busy.set(false);
    }
  }
}
