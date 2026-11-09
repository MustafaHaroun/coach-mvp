import { DatePipe } from '@angular/common';
import { Component, OnDestroy, OnInit, inject, input, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { toApiErrors } from '../core/api-errors';
import { CheckInsService } from '../core/check-ins.service';
import { Client, Report } from '../core/models';

/** One-click PDF progress reports: create, download, share with the client. */
@Component({
  selector: 'app-reports-panel',
  imports: [FormsModule, DatePipe],
  template: `
    <section class="card section">
      <div class="section__header">
        <h2>Progress reports</h2>
        @if (!creating()) {
          <button class="btn" type="button" (click)="creating.set(true)">Create report</button>
        }
      </div>

      @if (error()) {
        <p class="alert alert--error" role="alert">{{ error() }}</p>
      }

      @if (creating()) {
        <form class="create" (ngSubmit)="create()" novalidate>
          <div class="periods" role="radiogroup" aria-label="Period">
            @for (p of periods; track p.value) {
              <label class="period" [class.is-selected]="period === p.value">
                <input type="radio" name="period" [value]="p.value" [(ngModel)]="period" /> {{ p.label }}
              </label>
            }
          </div>
          @if (period === 'custom') {
            <div class="dates">
              <label class="field"><span>From</span><input type="date" name="from" [(ngModel)]="from" /></label>
              <label class="field"><span>To</span><input type="date" name="to" [(ngModel)]="to" /></label>
            </div>
          }
          <label class="field">
            <span>Summary note <em>(optional, shown at the top of the report)</em></span>
            <textarea name="summary" rows="3" [(ngModel)]="summary" maxlength="5000"
              placeholder="e.g. Great consistency this month. Next we'll focus on…"></textarea>
          </label>
          <p class="muted small">
            Includes weight trend, check-ins, adherence, nutrition, first and last photos and your check-in replies.
            Your private notes are never included.
          </p>
          <div class="actions">
            <button class="btn btn--primary" type="submit" [disabled]="busy()">Create PDF</button>
            <button class="btn" type="button" (click)="creating.set(false)">Cancel</button>
          </div>
        </form>
      }

      @if (reports().length) {
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Period</th><th>Status</th><th class="hide-sm">Created</th><th></th></tr></thead>
            <tbody>
              @for (r of reports(); track r.id) {
                <tr>
                  <td>{{ r.period_from | date: 'd MMM' }} – {{ r.period_to | date: 'd MMM y' }}</td>
                  <td>
                    @switch (r.status) {
                      @case ('queued') { <span class="badge badge--onboarding">Creating…</span> }
                      @case ('failed') { <span class="badge">Failed</span> }
                      @default {
                        @if (r.shared_at) { <span class="badge badge--active">Shared with client</span> }
                        @else { <span class="badge badge--neutral">Private</span> }
                      }
                    }
                  </td>
                  <td class="hide-sm">{{ r.created_at | date: 'd MMM, HH:mm' }}</td>
                  <td class="row-actions">
                    @if (r.status === 'ready') {
                      <button class="link-button accent" type="button" (click)="download(r)">Download</button>
                      <button class="link-button accent" type="button" (click)="share(r, !r.shared_at)">
                        {{ r.shared_at ? 'Stop sharing' : 'Share with client' }}
                      </button>
                    }
                    <button class="link-button danger" type="button" (click)="remove(r)">Delete</button>
                  </td>
                </tr>
              }
            </tbody>
          </table>
        </div>
        <p class="muted small">Shared reports appear under "My plan" on the client's page (the latest one only).</p>
      } @else if (!creating()) {
        <p class="muted">No reports yet.</p>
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
      margin-bottom: 12px;
    }
    .section__header h2 {
      margin: 0;
    }
    .create {
      border-bottom: 1px solid var(--border);
      padding-bottom: 12px;
      margin-bottom: 16px;
    }
    .periods {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 12px;
    }
    .period {
      border: 1px solid var(--border);
      border-radius: 999px;
      padding: 6px 14px;
      cursor: pointer;
      font-weight: 600;
    }
    .period input {
      position: absolute;
      opacity: 0;
    }
    .period.is-selected {
      border-color: var(--accent);
      background: var(--accent-soft);
      color: var(--accent);
    }
    .dates {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 12px;
      max-width: 420px;
    }
    .actions {
      display: flex;
      gap: 8px;
    }
    .row-actions {
      text-align: right;
      white-space: nowrap;
    }
    .row-actions button {
      margin-left: 12px;
    }
    .accent {
      color: var(--accent);
      text-decoration: underline;
    }
    .danger {
      color: var(--danger);
    }
    .small {
      font-size: 0.88rem;
    }
  `,
})
export class ReportsPanel implements OnInit, OnDestroy {
  private readonly service = inject(CheckInsService);

  readonly client = input.required<Client>();
  readonly periods = [
    { value: '4w', label: 'Last 4 weeks' },
    { value: '12w', label: 'Last 12 weeks' },
    { value: 'all', label: 'Since start' },
    { value: 'custom', label: 'Custom dates' },
  ];

  readonly reports = signal<Report[]>([]);
  readonly creating = signal(false);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  period = '4w';
  from = '';
  to = '';
  summary = '';
  private poll?: ReturnType<typeof setInterval>;

  ngOnInit(): void {
    this.load();
  }

  ngOnDestroy(): void {
    clearInterval(this.poll);
  }

  create(): void {
    this.busy.set(true);
    this.error.set(null);
    this.service
      .createReport(this.client().id, {
        period: this.period,
        ...(this.period === 'custom' ? { from: this.from, to: this.to } : {}),
        summary: this.summary.trim() || null,
      })
      .subscribe({
        next: (r) => {
          this.reports.update((list) => [r, ...list]);
          this.creating.set(false);
          this.summary = '';
          this.busy.set(false);
          this.watchQueued();
        },
        error: (err) => {
          const e = toApiErrors(err);
          this.error.set(Object.values(e.fields)[0] ?? e.message);
          this.busy.set(false);
        },
      });
  }

  download(r: Report): void {
    this.service.reportDownloadUrl(r.id).subscribe({
      next: (url) => window.open(url, '_blank', 'noopener'),
      error: () => this.error.set('Could not download the report.'),
    });
  }

  share(r: Report, share: boolean): void {
    if (share && !confirm(`Share this report with ${this.client().name.split(' ')[0]}? It will appear on their page.`)) return;
    this.service.shareReport(r.id, share).subscribe({
      next: (updated) => this.reports.update((list) => list.map((x) => (x.id === updated.id ? updated : x))),
      error: () => this.error.set('Something went wrong. Please try again.'),
    });
  }

  remove(r: Report): void {
    if (!confirm('Delete this report? The PDF is removed for good.')) return;
    this.service.deleteReport(r.id).subscribe({
      next: () => this.reports.update((list) => list.filter((x) => x.id !== r.id)),
      error: () => this.error.set('Could not delete the report.'),
    });
  }

  private load(): void {
    this.service.reports(this.client().id).subscribe((list) => {
      this.reports.set(list);
      this.watchQueued();
    });
  }

  /** Reports are built in the background: check every 2 seconds until they're ready. */
  private watchQueued(): void {
    clearInterval(this.poll);
    if (!this.reports().some((r) => r.status === 'queued')) return;
    this.poll = setInterval(() => {
      this.service.reports(this.client().id).subscribe((list) => {
        this.reports.set(list);
        if (!list.some((r) => r.status === 'queued')) clearInterval(this.poll);
      });
    }, 2000);
  }
}
