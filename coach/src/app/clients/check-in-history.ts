import { DatePipe } from '@angular/common';
import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { toApiErrors } from '../core/api-errors';
import { AuthService } from '../core/auth.service';
import { CheckInsService } from '../core/check-ins.service';
import { CheckIn, CheckInSchedule, Client, WEEKDAYS, WeightPoint } from '../core/models';
import { formatWeight } from '../core/units';
import { WeightChart } from '../shared/weight-chart';

const STATUS: Record<CheckIn['status'], string> = {
  pending: 'Waiting for client',
  submitted: 'To review',
  reviewed: 'Reviewed',
  missed: 'Missed',
};

/**
 * The client's check-ins: the weekly schedule, "Send check-in now", the
 * weight chart and the history. Sending now asks for confirmation first and
 * explains what happens to the scheduled email.
 */
@Component({
  selector: 'app-check-in-history',
  imports: [DatePipe, RouterLink, WeightChart],
  template: `
    <section class="card section">
      <div class="section__header">
        <h2>Check-ins</h2>
        @if (schedule(); as s) {
          @if (!confirming()) {
            <button class="btn" type="button" (click)="startSend()" [disabled]="!s.can_send_now || busy()">
              Send check-in now
            </button>
          }
        }
      </div>

      @if (schedule(); as s) {
        <div class="schedule" [class.schedule--off]="s.check_in_day === null">
          @if (s.check_in_day !== null) {
            <p class="schedule__main">
              <strong>Weekly schedule:</strong> every {{ weekdays[s.check_in_day] }} at
              {{ pad(s.send_hour) }}:00 ({{ s.timezone }})
            </p>
            @if (s.next_at) {
              <p class="schedule__next">
                Next check-in email:
                <strong>
                  @if (s.next_is_today) {
                    today at {{ s.next_at | date: 'HH:mm' : offset(s.next_at) }}
                    @if (nextIsPast()) { (going out within 15 minutes) }
                  } @else {
                    {{ s.next_at | date: 'EEEE d MMM, HH:mm' : offset(s.next_at) }}
                  }
                </strong>
              </p>
            } @else {
              <p class="schedule__next muted">
                No emails are scheduled while {{ firstName() }} is
                {{ client().archived_at ? 'archived' : client().status }}. Only active clients get check-ins.
              </p>
            }
          } @else {
            <p class="schedule__main"><strong>No weekly schedule.</strong></p>
            <p class="schedule__next muted">
              <a [routerLink]="['/clients', client().id, 'edit']">Set a check-in day</a> to send check-ins
              automatically, or send a one-off check-in now.
            </p>
          }
        </div>

        @if (!s.can_send_now && s.cannot_send_reason && !confirming()) {
          <p class="muted reason">{{ s.cannot_send_reason }}</p>
        }

        @if (confirming()) {
          <div class="confirm" role="region" aria-labelledby="send-now-title">
            <h3 id="send-now-title">Send a check-in now?</h3>
            <p>
              {{ firstName() }} will get an email with a check-in link <strong>straight away</strong>,
              at {{ client().email }}.
            </p>
            <ul>
              @if (s.check_in_day === null) {
                <li>This is a one-off check-in. {{ firstName() }} has no weekly check-in day.</li>
              } @else if (s.next_is_today) {
                <li>
                  This <strong>replaces today's scheduled email</strong> at
                  {{ s.next_at | date: 'HH:mm' : offset(s.next_at!) }}, so {{ firstName() }} won't get two.
                </li>
                <li>The weekly schedule doesn't change. Next week's check-in goes out as usual.</li>
              } @else if (s.next_at) {
                <li>
                  This is <strong>before the schedule</strong>. The weekly schedule doesn't change: the next scheduled
                  check-in still goes out on <strong>{{ s.next_at | date: 'EEEE d MMM' : offset(s.next_at) }}</strong>.
                </li>
                <li>If {{ firstName() }} hasn't answered this one by then, it will be marked as missed.</li>
              }
              <li>If {{ firstName() }} doesn't answer, reminders follow your reminder settings.</li>
            </ul>
            @if (error()) {
              <p class="alert alert--error" role="alert">{{ error() }}</p>
            }
            <div class="form-actions">
              <button class="btn btn--primary" type="button" (click)="sendNow()" [disabled]="busy()">
                {{ busy() ? 'Sending…' : 'Send now' }}
              </button>
              <button class="btn" type="button" (click)="confirming.set(false)" [disabled]="busy()">Cancel</button>
            </div>
          </div>
        }
      }

      @if (notice()) {
        <p class="alert alert--success" role="status">{{ notice() }}</p>
      }

      <app-weight-chart [points]="history()" [units]="units()" />

      @if (checkIns().length) {
        <div class="table-wrap">
          <table class="table">
            <thead>
              <tr><th>Week of</th><th>Status</th><th>Weight</th><th class="hide-sm">Adherence</th><th></th></tr>
            </thead>
            <tbody>
              @for (c of checkIns(); track c.id) {
                <tr>
                  <td>{{ c.due_date | date: 'd MMM y' }}</td>
                  <td><span class="badge badge--{{ badge(c) }}">{{ status[c.status] }}</span></td>
                  <td>{{ weight(c.weight_kg) }}</td>
                  <td class="hide-sm">{{ c.adherence ? c.adherence + '/10' : '—' }}</td>
                  <td class="actions">
                    @if (c.status === 'submitted' || c.status === 'reviewed') {
                      <a [routerLink]="['/check-ins', c.id]">Open</a>
                    } @else if (c.status === 'pending') {
                      <button class="link-button" type="button" (click)="resend(c)">Resend link</button>
                    }
                  </td>
                </tr>
              }
            </tbody>
          </table>
        </div>
      } @else {
        <p class="muted">No check-ins yet.</p>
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
    .schedule {
      background: var(--accent-soft);
      border-radius: 8px;
      padding: 12px 16px;
      margin-bottom: 12px;
    }
    .schedule--off {
      background: var(--bg);
      border: 1px dashed var(--border);
    }
    .schedule p {
      margin: 0;
    }
    .schedule__next {
      margin-top: 4px !important;
    }
    .reason {
      margin: 0 0 12px;
      font-size: 0.95rem;
    }
    .confirm {
      border: 1px solid var(--accent);
      border-radius: 8px;
      padding: 16px;
      margin-bottom: 16px;
    }
    .confirm h3 {
      margin: 0 0 8px;
      font-size: 1.05rem;
    }
    .confirm p {
      margin: 0 0 8px;
    }
    .confirm ul {
      margin: 0 0 16px;
      padding-left: 20px;
      color: var(--muted);
    }
    .confirm li + li {
      margin-top: 4px;
    }
    .table-wrap {
      margin-top: 16px;
    }
    .actions {
      text-align: right;
    }
    .actions .link-button {
      color: var(--accent);
      text-decoration: underline;
    }
  `,
})
export class CheckInHistory implements OnInit {
  private readonly service = inject(CheckInsService);
  private readonly auth = inject(AuthService);

  readonly client = input.required<Client>();
  readonly weekdays = WEEKDAYS;
  readonly status = STATUS;

  readonly checkIns = signal<CheckIn[]>([]);
  readonly history = signal<WeightPoint[]>([]);
  readonly schedule = signal<CheckInSchedule | null>(null);
  readonly confirming = signal(false);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly units = computed(() => this.auth.coach()?.unit_system ?? 'metric');
  readonly firstName = computed(() => this.client().name.split(' ')[0]);

  /** Today's scheduled time has passed but the 15-minute job hasn't run yet. */
  readonly nextIsPast = computed(() => {
    const next = this.schedule()?.next_at;
    return !!next && new Date(next).getTime() <= Date.now();
  });

  ngOnInit(): void {
    this.load();
  }

  startSend(): void {
    this.error.set(null);
    this.notice.set(null);
    this.confirming.set(true);
  }

  sendNow(): void {
    this.busy.set(true);
    this.error.set(null);
    this.service.sendNow(this.client().id).subscribe({
      next: ({ data, schedule }) => {
        this.checkIns.update((list) => [data, ...list]);
        this.schedule.set(schedule);
        this.confirming.set(false);
        this.busy.set(false);
        this.notice.set(`Check-in sent to ${this.client().email}.`);
      },
      error: (err) => {
        this.error.set(toApiErrors(err).message);
        this.busy.set(false);
        this.load(); // the situation changed (e.g. one was created meanwhile): refresh the schedule
      },
    });
  }

  resend(c: CheckIn): void {
    this.notice.set(null);
    this.service.resend(c.id).subscribe({
      next: () => this.notice.set(`A fresh check-in link was emailed to ${this.client().email}.`),
      error: () => this.notice.set('Could not resend the link. Please try again.'),
    });
  }

  weight(kg: number | null): string {
    return formatWeight(kg, this.units());
  }

  badge(c: CheckIn): string {
    return c.status === 'reviewed' ? 'active' : c.status === 'submitted' ? 'onboarding' : 'neutral';
  }

  pad(hour: number): string {
    return String(hour).padStart(2, '0');
  }

  /** Show schedule times in the client's own time zone, using the offset in the API's timestamp. */
  offset(iso: string): string {
    const match = iso.match(/([+-])(\d{2}):(\d{2})$/);
    return match ? `${match[1]}${match[2]}${match[3]}` : 'UTC';
  }

  private load(): void {
    this.service.forClient(this.client().id).subscribe((res) => {
      this.checkIns.set(res.data);
      this.history.set(res.weight_history);
      this.schedule.set(res.schedule);
    });
  }
}
