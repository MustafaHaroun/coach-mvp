import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AuthService } from '../core/auth.service';
import { CheckInsService } from '../core/check-ins.service';
import { AttentionFlag, AttentionReason, AttentionRow } from '../core/models';
import { formatWeight } from '../core/units';

const REASON_LABELS: Record<AttentionReason, string> = {
  missed_check_in: 'Missed check-in',
  weight_stalled: 'Weight stalled',
  low_adherence: 'Low adherence',
  target_suggestion: 'Target suggestion',
};

/** The coach's home screen: who needs attention today, and why. */
@Component({
  selector: 'app-attention',
  imports: [RouterLink],
  template: `
    <div class="page-header">
      <div>
        <h1>Needs attention</h1>
        <p class="muted">Active clients with a missed check-in, stalled weight, low adherence or a target suggestion.</p>
      </div>
      <a class="btn" routerLink="/inbox">
        Check-in inbox
        @if (toReview() !== null) { <span class="count">{{ toReview() }}</span> }
      </a>
    </div>

    @if (error()) {
      <p class="alert alert--error" role="alert">{{ error() }}</p>
    }
    @if (notice()) {
      <p class="alert alert--success" role="status">{{ notice() }}</p>
    }

    @if (rows() === null) {
      <p class="muted">Loading…</p>
    } @else if (rows()!.length === 0) {
      <div class="card empty">
        <p class="empty__title">Everyone's on track ✓</p>
        <p class="muted">Nobody has a missed check-in, stalled weight or low adherence right now.</p>
      </div>
    } @else {
      <ul class="rows">
        @for (row of rows(); track row.client.id) {
          <li class="card row">
            <div class="row__head">
              <a class="row__name" [routerLink]="['/clients', row.client.id]">{{ row.client.name }}</a>
              <span class="chips">
                @for (f of row.flags; track f.reason) {
                  <span class="chip chip--{{ f.reason }}">{{ labels[f.reason] }}</span>
                }
              </span>
            </div>
            <ul class="flags">
              @for (f of row.flags; track f.reason) {
                <li class="flag">
                  <span class="flag__text">{{ describe(f) }}</span>
                  <span class="flag__actions">
                    @switch (f.reason) {
                      @case ('missed_check_in') {
                        @if (f.can_resend) {
                          <button class="link-button" type="button" (click)="resend(row, f)" [disabled]="busy()">Resend link</button>
                        } @else {
                          <a [routerLink]="['/clients', row.client.id]">Open client</a>
                        }
                      }
                      @case ('weight_stalled') {
                        <a [routerLink]="['/clients', row.client.id]">Open client</a>
                      }
                      @case ('low_adherence') {
                        <a [routerLink]="['/check-ins', f.check_in_id]">Open check-in</a>
                      }
                      @case ('target_suggestion') {
                        <a [routerLink]="['/clients', row.client.id]">Review suggestion</a>
                      }
                    }
                    @if (f.reason !== 'target_suggestion') {
                      <button class="link-button muted-link" type="button" (click)="handled(row, f)" [disabled]="busy()">
                        Mark as handled
                      </button>
                    }
                  </span>
                </li>
              }
            </ul>
          </li>
        }
      </ul>
      <p class="muted small">
        "Mark as handled" hides a flag until something new happens, like the next check-in. Thresholds are in
        <a routerLink="/settings">Settings</a>.
      </p>
    }
  `,
  styles: `
    .count {
      margin-left: 8px;
      background: var(--accent);
      color: var(--accent-text);
      border-radius: 999px;
      padding: 0 8px;
      font-size: 0.8rem;
    }
    .empty {
      padding: 32px;
      text-align: center;
    }
    .empty__title {
      font-size: 1.2rem;
      font-weight: 700;
      margin: 0 0 4px;
    }
    .rows {
      list-style: none;
      margin: 0 0 16px;
      padding: 0;
      display: grid;
      gap: 12px;
    }
    .row {
      padding: 16px 20px;
    }
    .row__head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
      margin-bottom: 8px;
    }
    .row__name {
      font-weight: 700;
      font-size: 1.05rem;
    }
    .chips {
      display: flex;
      gap: 6px;
      flex-wrap: wrap;
    }
    .chip {
      font-size: 0.78rem;
      font-weight: 600;
      padding: 2px 10px;
      border-radius: 999px;
      background: var(--warn-soft);
      color: var(--warn-text);
    }
    .chip--target_suggestion {
      background: var(--accent-soft);
      color: var(--accent);
    }
    .chip--missed_check_in {
      background: var(--danger-soft);
      color: var(--danger);
    }
    .flags {
      list-style: none;
      margin: 0;
      padding: 0;
    }
    .flag {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
      flex-wrap: wrap;
      padding: 8px 0;
      border-top: 1px solid var(--border);
    }
    .flag__actions {
      display: flex;
      gap: 16px;
      align-items: center;
    }
    .flag__actions .link-button:not(.muted-link) {
      color: var(--accent);
      text-decoration: underline;
    }
    .small {
      font-size: 0.9rem;
    }
  `,
})
export class Attention implements OnInit {
  private readonly service = inject(CheckInsService);
  private readonly auth = inject(AuthService);

  readonly labels = REASON_LABELS;
  readonly rows = signal<AttentionRow[] | null>(null);
  readonly toReview = signal<number | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  private readonly units = computed(() => this.auth.coach()?.unit_system ?? 'metric');

  ngOnInit(): void {
    this.load();
    this.service.inbox('submitted').subscribe((res) => this.toReview.set(res.meta.total));
  }

  describe(f: AttentionFlag): string {
    const d = f.detail;
    const day = (iso?: string) =>
      iso ? new Date(iso + 'T00:00:00').toLocaleDateString(undefined, { weekday: 'short', day: 'numeric', month: 'short' }) : '';
    switch (f.reason) {
      case 'missed_check_in':
        return d.status === 'missed'
          ? `Didn't answer the check-in from ${day(d.due_date)}.`
          : `Check-in from ${day(d.due_date)} unanswered for ${this.duration(d.hours ?? 0)}.`;
      case 'weight_stalled':
        return `${formatWeight(d.from_kg!, this.units())} → ${formatWeight(d.to_kg!, this.units())} from ${day(d.from_date)} to ${day(d.to_date)}.`;
      case 'low_adherence':
        return `Rated adherence ${d.adherence}/10 on the check-in from ${day(d.due_date)}.`;
      case 'target_suggestion':
        return `Suggests ${d.from_calories?.toLocaleString()} → ${d.to_calories?.toLocaleString()} kcal. Waiting for your approval.`;
    }
  }

  resend(row: AttentionRow, f: AttentionFlag): void {
    this.busy.set(true);
    this.error.set(null);
    this.service.resend(f.check_in_id).subscribe({
      next: () => {
        this.notice.set(`A fresh link was emailed to ${row.client.name}.`);
        this.busy.set(false);
      },
      error: () => {
        this.error.set('Could not resend the link. Please try again.');
        this.busy.set(false);
      },
    });
  }

  handled(row: AttentionRow, f: AttentionFlag): void {
    this.busy.set(true);
    this.error.set(null);
    this.service.markHandled(row.client.id, f.reason).subscribe({
      next: () => {
        this.notice.set(null);
        this.busy.set(false);
        this.load();
      },
      error: () => {
        this.error.set('Something went wrong. Please try again.');
        this.busy.set(false);
      },
    });
  }

  private load(): void {
    this.service.attention().subscribe({
      next: (rows) => this.rows.set(rows),
      error: () => {
        this.error.set('Could not load the list. Please try again.');
        this.rows.set([]);
      },
    });
  }

  private duration(hours: number): string {
    return hours < 48 ? `${hours} hours` : `${Math.floor(hours / 24)} days`;
  }
}
