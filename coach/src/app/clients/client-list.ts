import { DatePipe } from '@angular/common';
import { Component, OnInit, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AuthService } from '../core/auth.service';
import { ClientsService } from '../core/clients.service';
import { Client, GOAL_LABELS, STATUS_LABELS } from '../core/models';

@Component({
  selector: 'app-client-list',
  imports: [RouterLink, DatePipe],
  template: `
    <div class="page-header">
      <div>
        <h1>Clients</h1>
        <p class="muted">{{ auth.coach()?.seat_count ?? 0 }} active (non-archived) clients</p>
      </div>
      <a class="btn btn--primary" routerLink="/clients/new">Add client</a>
    </div>

    <div class="toolbar">
      <input
        class="toolbar__search"
        type="search"
        placeholder="Search by name or email"
        aria-label="Search clients"
        [value]="search()"
        (input)="onSearch($any($event.target).value)"
      />
      <div class="tabs" role="tablist">
        <button type="button" role="tab" [class.is-active]="!archived()" [attr.aria-selected]="!archived()" (click)="setArchived(false)">
          Current
        </button>
        <button type="button" role="tab" [class.is-active]="archived()" [attr.aria-selected]="archived()" (click)="setArchived(true)">
          Archived
        </button>
      </div>
    </div>

    @if (error()) {
      <p class="alert alert--error" role="alert">{{ error() }}</p>
    }

    @if (loading() && clients().length === 0) {
      <p class="muted">Loading…</p>
    } @else if (clients().length === 0) {
      <div class="empty card">
        @if (search()) {
          <p>No clients match "{{ search() }}".</p>
        } @else if (archived()) {
          <p>No archived clients.</p>
        } @else {
          <p>You haven't added any clients yet.</p>
          <a class="btn btn--primary" routerLink="/clients/new">Add your first client</a>
        }
      </div>
    } @else {
      <div class="card table-wrap">
        <table class="table">
          <thead>
            <tr>
              <th>Name</th>
              <th class="hide-sm">Email</th>
              <th>Goal</th>
              <th>Status</th>
              <th class="hide-sm">Started</th>
            </tr>
          </thead>
          <tbody>
            @for (client of clients(); track client.id) {
              <tr>
                <td><a [routerLink]="['/clients', client.id]">{{ client.name }}</a></td>
                <td class="hide-sm">{{ client.email }}</td>
                <td>{{ goalLabels[client.goal] }}</td>
                <td>
                  @if (client.archived_at) {
                    <span class="badge">Archived</span>
                  } @else {
                    <span class="badge badge--{{ client.status }}">{{ statusLabels[client.status] }}</span>
                  }
                </td>
                <td class="hide-sm">{{ client.start_date | date: 'mediumDate' }}</td>
              </tr>
            }
          </tbody>
        </table>
      </div>
      @if (page() < lastPage()) {
        <button class="btn" type="button" (click)="loadMore()" [disabled]="loading()">Load more</button>
      }
    }
  `,
  styles: `
    .toolbar {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
      align-items: center;
      margin-bottom: 16px;
    }
    .toolbar__search {
      flex: 1 1 240px;
    }
    .empty {
      padding: 32px;
      text-align: center;
    }
  `,
})
export class ClientList implements OnInit {
  protected readonly auth = inject(AuthService);
  private readonly clientsService = inject(ClientsService);

  readonly goalLabels = GOAL_LABELS;
  readonly statusLabels = STATUS_LABELS;

  readonly clients = signal<Client[]>([]);
  readonly search = signal('');
  readonly archived = signal(false);
  readonly page = signal(1);
  readonly lastPage = signal(1);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);

  private searchTimer?: ReturnType<typeof setTimeout>;

  ngOnInit(): void {
    this.load(1);
    this.auth.refresh(); // keep the seat count fresh
  }

  onSearch(value: string): void {
    this.search.set(value);
    clearTimeout(this.searchTimer);
    this.searchTimer = setTimeout(() => this.load(1), 250);
  }

  setArchived(value: boolean): void {
    this.archived.set(value);
    this.load(1);
  }

  loadMore(): void {
    this.load(this.page() + 1);
  }

  private load(page: number): void {
    this.loading.set(true);
    this.error.set(null);
    this.clientsService
      .list({ archived: this.archived(), search: this.search(), page })
      .subscribe({
        next: (res) => {
          this.clients.set(page === 1 ? res.data : [...this.clients(), ...res.data]);
          this.page.set(res.meta.current_page);
          this.lastPage.set(res.meta.last_page);
          this.loading.set(false);
        },
        error: () => {
          this.error.set('Could not load clients. Please try again.');
          this.loading.set(false);
        },
      });
  }
}
