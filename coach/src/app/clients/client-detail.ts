import { DatePipe } from '@angular/common';
import { Component, OnInit, inject, input, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { AuthService } from '../core/auth.service';
import { ClientsService } from '../core/clients.service';
import { Client, GOAL_LABELS, STATUS_LABELS, WEEKDAYS } from '../core/models';
import { CheckInHistory } from './check-in-history';
import { ClientPageCard } from './client-page-card';
import { IntakePanel } from './intake-panel';
import { NutritionPanel } from './nutrition-panel';
import { ReportsPanel } from './reports-panel';
import { TargetsPanel } from './targets-panel';

@Component({
  selector: 'app-client-detail',
  imports: [RouterLink, DatePipe, ClientPageCard, IntakePanel, TargetsPanel, CheckInHistory, NutritionPanel, ReportsPanel],
  template: `
    <p><a routerLink="/clients">&larr; All clients</a></p>

    @if (error()) {
      <p class="alert alert--error" role="alert">{{ error() }}</p>
    }

    @if (client(); as c) {
      @if (c.deletion_requested) {
        <div class="alert alert--error" role="alert">
          <strong>{{ c.name }} asked for their data to be deleted.</strong>
          Use "Delete permanently" at the bottom of this page to remove everything, including photos.
        </div>
      }
      <div class="page-header">
        <div>
          <h1>{{ c.name }}</h1>
          <p class="muted">
            @if (c.archived_at) {
              <span class="badge">Archived {{ c.archived_at | date: 'mediumDate' }}</span>
            } @else {
              <span class="badge badge--{{ c.status }}">{{ statusLabels[c.status] }}</span>
            }
          </p>
        </div>
        <div class="actions">
          <a class="btn" [routerLink]="['/clients', c.id, 'edit']">Edit</a>
          @if (c.archived_at) {
            <button class="btn" type="button" (click)="unarchive(c)" [disabled]="busy()">Unarchive</button>
          } @else {
            <button class="btn" type="button" (click)="archive(c)" [disabled]="busy()">Archive</button>
          }
        </div>
      </div>

      <div class="card details">
        <dl>
          <div><dt>Email</dt><dd>{{ c.email }}</dd></div>
          <div><dt>Phone</dt><dd>{{ c.phone || '—' }}</dd></div>
          <div><dt>Goal</dt><dd>{{ goalLabels[c.goal] }}</dd></div>
          <div><dt>Start date</dt><dd>{{ (c.start_date | date: 'mediumDate') || '—' }}</dd></div>
          <div><dt>Time zone</dt><dd>{{ c.timezone || 'Same as yours (' + auth.coach()?.timezone + ')' }}</dd></div>
          <div><dt>Check-in day</dt><dd>{{ c.check_in_day !== null ? weekdays[c.check_in_day] : 'Not set' }}</dd></div>
        </dl>
        <h2>Coach notes</h2>
        <p class="notes">{{ c.notes || 'No notes yet.' }}</p>
      </div>

      <app-client-page-card [client]="c" />
      <app-intake-panel [client]="c" />
      <app-targets-panel [client]="c" />
      <app-check-in-history [client]="c" />
      <app-nutrition-panel [client]="c" />
      <app-reports-panel [client]="c" />

      <section class="card danger-zone">
        <h2>Delete client</h2>
        <p class="muted">
          Permanently deletes {{ c.name }} and all of their data. This cannot be undone.
          To stop billing for a client but keep their history, archive them instead.
        </p>
        <button class="btn btn--danger" type="button" (click)="remove(c)" [disabled]="busy()">
          Delete permanently
        </button>
      </section>
    } @else if (!error()) {
      <p class="muted">Loading…</p>
    }
  `,
  styles: `
    .actions {
      display: flex;
      gap: 8px;
    }
    .details {
      padding: 24px;
      margin-bottom: 24px;
    }
    dl {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 16px;
      margin: 0 0 24px;
    }
    dt {
      color: var(--muted);
      font-size: 0.85rem;
    }
    dd {
      margin: 4px 0 0;
      overflow-wrap: anywhere;
    }
    .notes {
      white-space: pre-wrap;
    }
    .danger-zone {
      padding: 24px;
      border-color: var(--danger-border);
    }
  `,
})
export class ClientDetail implements OnInit {
  protected readonly auth = inject(AuthService);
  private readonly clients = inject(ClientsService);
  private readonly router = inject(Router);

  readonly id = input.required<string>();
  readonly goalLabels = GOAL_LABELS;
  readonly statusLabels = STATUS_LABELS;
  readonly weekdays = WEEKDAYS;

  readonly client = signal<Client | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);

  ngOnInit(): void {
    this.clients.get(+this.id()).subscribe({
      next: (c) => this.client.set(c),
      error: () => this.error.set('This client could not be found.'),
    });
  }

  archive(c: Client): void {
    if (!confirm(`Archive ${c.name}? They will be hidden from your list and no longer count as a paid seat.`)) {
      return;
    }
    this.run(this.clients.archive(c.id));
  }

  unarchive(c: Client): void {
    this.run(this.clients.unarchive(c.id));
  }

  remove(c: Client): void {
    const typed = prompt(`This permanently deletes ${c.name} and all their data.\n\nType the client's name to confirm:`);
    if (typed === null) return;
    if (typed.trim() !== c.name) {
      alert('The name did not match. Nothing was deleted.');
      return;
    }
    this.busy.set(true);
    this.clients.delete(c.id).subscribe({
      next: () => this.router.navigate(['/clients']),
      error: () => {
        this.error.set('Could not delete the client. Please try again.');
        this.busy.set(false);
      },
    });
  }

  private run(request: ReturnType<ClientsService['archive']>): void {
    this.busy.set(true);
    request.subscribe({
      next: (updated) => {
        this.client.set(updated);
        this.busy.set(false);
        this.auth.refresh();
      },
      error: () => {
        this.error.set('Something went wrong. Please try again.');
        this.busy.set(false);
      },
    });
  }
}
