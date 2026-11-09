import { DatePipe, DecimalPipe } from '@angular/common';
import { Component, input } from '@angular/core';
import { Plan } from '../core/link.service';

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
    .since {
      font-size: 0.85rem;
      margin: 10px 0 0;
    }
  `,
})
export class PlanCard {
  readonly plan = input.required<Plan>();
  readonly goals = GOALS;
}
