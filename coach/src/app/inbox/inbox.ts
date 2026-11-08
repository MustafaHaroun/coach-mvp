import { DatePipe } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AuthService } from '../core/auth.service';
import { CheckInsService } from '../core/check-ins.service';
import { CheckIn, DeletionRequestItem } from '../core/models';
import { formatWeight } from '../core/units';

/** Every submitted check-in in one place, oldest waiting first. */
@Component({
  selector: 'app-inbox',
  imports: [RouterLink, DatePipe],
  template: `
    <div class="page-header">
      <div>
        <h1>Check-in inbox</h1>
        <p class="muted">{{ tab() === 'submitted' ? 'Waiting for your review, oldest first.' : 'Recently reviewed.' }}</p>
      </div>
    </div>

    @for (request of deletionRequests(); track request.id) {
      <div class="alert alert--error deletion" role="alert">
        <span>
          <strong>{{ request.client.name }}</strong> asked for their data to be deleted
          ({{ request.requested_at | date: 'mediumDate' }}).
        </span>
        <a [routerLink]="['/clients', request.client.id]">Review request</a>
      </div>
    }

    <div class="tabs" role="tablist">
      <button type="button" role="tab" [class.is-active]="tab() === 'submitted'" [attr.aria-selected]="tab() === 'submitted'" (click)="setTab('submitted')">
        To review
      </button>
      <button type="button" role="tab" [class.is-active]="tab() === 'reviewed'" [attr.aria-selected]="tab() === 'reviewed'" (click)="setTab('reviewed')">
        Reviewed
      </button>
    </div>

    @if (error()) {
      <p class="alert alert--error" role="alert">{{ error() }}</p>
    }

    @if (loading()) {
      <p class="muted">Loading…</p>
    } @else if (checkIns().length === 0) {
      <div class="card empty">
        <p>{{ tab() === 'submitted' ? 'All caught up. No check-ins waiting.' : 'No reviewed check-ins yet.' }}</p>
      </div>
    } @else {
      <div class="card table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Client</th>
              <th>Check-in</th>
              <th>Weight</th>
              <th>Adherence</th>
              <th class="hide-sm">Photos</th>
              <th class="hide-sm">{{ tab() === 'submitted' ? 'Submitted' : 'Reviewed' }}</th>
            </tr>
          </thead>
          <tbody>
            @for (c of checkIns(); track c.id) {
              <tr>
                <td><a [routerLink]="['/check-ins', c.id]">{{ c.client?.name }}</a></td>
                <td>{{ c.due_date | date: 'd MMM' }}</td>
                <td>{{ weight(c.weight_kg) }}</td>
                <td>{{ c.adherence ?? '—' }}/10</td>
                <td class="hide-sm">{{ c.photos_count || '—' }}</td>
                <td class="hide-sm">{{ (tab() === 'submitted' ? c.submitted_at : c.reviewed_at) | date: 'EEE d MMM, HH:mm' }}</td>
              </tr>
            }
          </tbody>
        </table>
      </div>
    }
  `,
  styles: `
    .tabs {
      margin-bottom: 16px;
    }
    .empty {
      padding: 32px;
      text-align: center;
    }
    .deletion {
      display: flex;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
    }
  `,
})
export class Inbox implements OnInit {
  private readonly service = inject(CheckInsService);
  private readonly auth = inject(AuthService);

  readonly tab = signal<'submitted' | 'reviewed'>('submitted');
  readonly checkIns = signal<CheckIn[]>([]);
  readonly deletionRequests = signal<DeletionRequestItem[]>([]);
  readonly loading = signal(true);
  readonly error = signal<string | null>(null);
  private readonly units = computed(() => this.auth.coach()?.unit_system ?? 'metric');

  ngOnInit(): void {
    this.load();
    this.service.deletionRequests().subscribe((r) => this.deletionRequests.set(r));
  }

  setTab(tab: 'submitted' | 'reviewed'): void {
    this.tab.set(tab);
    this.load();
  }

  weight(kg: number | null): string {
    return formatWeight(kg, this.units());
  }

  private load(): void {
    this.loading.set(true);
    this.error.set(null);
    this.service.inbox(this.tab()).subscribe({
      next: (res) => {
        this.checkIns.set(res.data);
        this.loading.set(false);
      },
      error: () => {
        this.error.set('Could not load check-ins. Please try again.');
        this.loading.set(false);
      },
    });
  }
}
