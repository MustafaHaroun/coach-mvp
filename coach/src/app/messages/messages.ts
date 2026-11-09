import { DatePipe, NgTemplateOutlet } from '@angular/common';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { toApiErrors } from '../core/api-errors';
import { CheckInsService } from '../core/check-ins.service';
import { ClientsService } from '../core/clients.service';
import { Client, MessageTemplate, ScheduledMessage } from '../core/models';

/** Saved replies and one-off scheduled emails ("nudges") to clients. */
@Component({
  selector: 'app-messages',
  imports: [FormsModule, DatePipe, NgTemplateOutlet],
  template: `
    <h1>Messages</h1>
    <p class="muted">
      Save replies you use often, and schedule one-off emails to clients. Use <code>{{ placeholders.first }}</code> and
      <code>{{ placeholders.coach }}</code>, filled in for each client. Emails include a button to the client's page.
    </p>

    @if (error()) {
      <p class="alert alert--error" role="alert">{{ error() }}</p>
    }
    @if (notice()) {
      <p class="alert alert--success" role="status">{{ notice() }}</p>
    }

    <div class="layout">
      <!-- Schedule an email -->
      <form class="card section" (ngSubmit)="schedule()" novalidate>
        <h2>Schedule an email</h2>
        <label class="field">
          <span>Start from a saved message <em>(optional)</em></span>
          <select [ngModel]="''" (ngModelChange)="useTemplate($event)" name="tpl">
            <option value="">—</option>
            @for (t of templates(); track t.id) { <option [value]="t.id">{{ t.name }}</option> }
          </select>
        </label>
        <label class="field"><span>Subject</span><input name="subject" [(ngModel)]="draft.subject" maxlength="150" /></label>
        <label class="field"><span>Message</span><textarea name="body" rows="6" [(ngModel)]="draft.body" maxlength="5000"></textarea></label>

        <div class="field">
          <span>To</span>
          <div class="recipients">
            <label class="checkbox all">
              <input type="checkbox" [checked]="allSelected()" (change)="toggleAll()" name="all" />
              All active clients ({{ clients().length }})
            </label>
            <input class="search" type="search" placeholder="Search clients" [ngModel]="search()" (ngModelChange)="search.set($event)" name="search" />
            <div class="list">
              @for (c of filtered(); track c.id) {
                <label class="checkbox">
                  <input type="checkbox" [checked]="selected().has(c.id)" (change)="toggle(c.id)" [name]="'c' + c.id" />
                  {{ c.name }}
                </label>
              }
            </div>
            <small class="muted">{{ selected().size }} selected</small>
          </div>
        </div>

        <label class="field">
          <span>Send at <em>(your time)</em></span>
          <input type="datetime-local" name="send_at" [(ngModel)]="draft.sendAt" />
        </label>
        <button class="btn btn--primary" type="submit" [disabled]="busy()">Schedule email</button>
      </form>

      <!-- Saved messages -->
      <section class="card section">
        <h2>Saved messages</h2>
        <p class="muted small">Also available as "Insert saved reply" when you review a check-in.</p>
        @for (t of templates(); track t.id) {
          <div class="template">
            @if (editingId() === t.id) {
              <ng-container [ngTemplateOutlet]="templateForm" />
            } @else {
              <div class="template__head">
                <strong>{{ t.name }}</strong>
                <span>
                  <button class="link-button" type="button" (click)="editTemplate(t)">Edit</button>
                  <button class="link-button danger" type="button" (click)="deleteTemplate(t)">Delete</button>
                </span>
              </div>
              <p class="template__body">{{ t.body }}</p>
            }
          </div>
        } @empty {
          <p class="muted">No saved messages yet.</p>
        }
        @if (editingId() === 0) {
          <ng-container [ngTemplateOutlet]="templateForm" />
        } @else if (editingId() === null) {
          <button class="btn" type="button" (click)="newTemplate()">+ New saved message</button>
        }
      </section>
    </div>

    <section class="card section">
      <h2>Scheduled and sent</h2>
      @if (scheduled().length) {
        <div class="table-wrap">
          <table class="table">
            <thead><tr><th>Subject</th><th>To</th><th>When</th><th>Status</th><th></th></tr></thead>
            <tbody>
              @for (m of scheduled(); track m.id) {
                <tr>
                  <td>{{ m.subject }}</td>
                  <td>{{ recipientsLabel(m) }}</td>
                  <td>{{ (m.sent_at ?? m.send_at) | date: 'EEE d MMM, HH:mm' }}</td>
                  <td><span class="badge badge--{{ m.status === 'sent' ? 'active' : m.status === 'scheduled' ? 'onboarding' : 'neutral' }}">{{ m.status }}</span></td>
                  <td>
                    @if (m.status === 'scheduled') {
                      <button class="link-button danger" type="button" (click)="cancel(m)">Cancel</button>
                    }
                  </td>
                </tr>
              }
            </tbody>
          </table>
        </div>
      } @else {
        <p class="muted">Nothing scheduled yet.</p>
      }
    </section>

    <ng-template #templateForm>
      <form class="template-form" (ngSubmit)="saveTemplate()" novalidate>
        <label class="field"><span>Name</span><input name="tname" [(ngModel)]="tpl.name" maxlength="80" placeholder="e.g. Great week" /></label>
        <label class="field"><span>Text</span><textarea name="tbody" rows="4" [(ngModel)]="tpl.body" maxlength="5000"></textarea></label>
        <div class="actions">
          <button class="btn btn--primary" type="submit" [disabled]="busy()">Save</button>
          <button class="btn" type="button" (click)="editingId.set(null)">Cancel</button>
        </div>
      </form>
    </ng-template>
  `,
  styles: `
    .layout {
      display: grid;
      grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr);
      gap: 24px;
      align-items: start;
    }
    @media (max-width: 900px) {
      .layout {
        grid-template-columns: 1fr;
      }
    }
    .section {
      padding: 24px;
      margin-bottom: 24px;
    }
    .recipients {
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 10px;
      font-weight: 400;
    }
    .recipients .search {
      margin: 6px 0;
    }
    .list {
      max-height: 180px;
      overflow-y: auto;
    }
    .list .checkbox,
    .all {
      margin: 0;
      min-height: 32px;
      font-weight: 400;
    }
    .all {
      font-weight: 600;
    }
    .template {
      border-bottom: 1px solid var(--border);
      padding: 10px 0;
    }
    .template__head {
      display: flex;
      justify-content: space-between;
      gap: 8px;
    }
    .template__head .link-button {
      margin-left: 12px;
    }
    .template__body {
      white-space: pre-wrap;
      color: var(--muted);
      margin: 4px 0 0;
    }
    .template-form {
      padding: 10px 0;
    }
    .actions {
      display: flex;
      gap: 8px;
    }
    .danger {
      color: var(--danger);
    }
    .small {
      font-size: 0.88rem;
    }
    code {
      background: var(--border);
      padding: 1px 4px;
      border-radius: 4px;
    }
  `,
})
export class Messages implements OnInit {
  private readonly service = inject(CheckInsService);
  private readonly clientsService = inject(ClientsService);

  readonly placeholders = { first: '{first_name}', coach: '{coach_name}' };
  readonly templates = signal<MessageTemplate[]>([]);
  readonly scheduled = signal<ScheduledMessage[]>([]);
  readonly clients = signal<Client[]>([]);
  readonly selected = signal<Set<number>>(new Set());
  readonly search = signal('');
  readonly editingId = signal<number | null>(null); // 0 = new
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);

  readonly filtered = computed(() => {
    const q = this.search().toLowerCase().trim();
    return this.clients().filter((c) => !q || c.name.toLowerCase().includes(q));
  });
  readonly allSelected = computed(() => this.clients().length > 0 && this.selected().size === this.clients().length);

  draft = { subject: '', body: '', sendAt: this.defaultSendAt() };
  tpl = { id: 0, name: '', body: '' };

  ngOnInit(): void {
    this.service.templates().subscribe((t) => this.templates.set(t));
    this.service.scheduledMessages().subscribe((m) => this.scheduled.set(m));
    this.loadClients(1);
  }

  /** All active clients (the list API returns 50 per page). */
  private loadClients(page: number): void {
    this.clientsService.list({ archived: false, search: '', page }).subscribe((res) => {
      this.clients.update((list) => [...list, ...res.data.filter((c) => c.status === 'active')]);
      if (res.meta.current_page < res.meta.last_page) this.loadClients(page + 1);
    });
  }

  useTemplate(id: string): void {
    const t = this.templates().find((x) => x.id === +id);
    if (t) {
      this.draft.body = t.body;
      if (!this.draft.subject) this.draft.subject = t.name;
    }
  }

  toggle(id: number): void {
    this.selected.update((s) => {
      const next = new Set(s);
      next.has(id) ? next.delete(id) : next.add(id);
      return next;
    });
  }

  toggleAll(): void {
    this.selected.set(this.allSelected() ? new Set() : new Set(this.clients().map((c) => c.id)));
  }

  recipientsLabel(m: ScheduledMessage): string {
    const names = m.recipients.map((r) => r.name);
    return names.length <= 2 ? names.join(', ') : `${names.slice(0, 2).join(', ')} and ${names.length - 2} more`;
  }

  schedule(): void {
    if (!this.draft.subject.trim() || !this.draft.body.trim() || !this.selected().size || !this.draft.sendAt) {
      this.error.set('Add a subject, a message, at least one client and a time.');
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    this.service
      .scheduleMessage({
        subject: this.draft.subject.trim(),
        body: this.draft.body.trim(),
        send_at: new Date(this.draft.sendAt).toISOString(),
        client_ids: [...this.selected()],
      })
      .subscribe({
        next: (m) => {
          this.scheduled.update((list) => [m, ...list]);
          this.notice.set(`Scheduled for ${new Date(m.send_at).toLocaleString()} to ${m.recipients.length} client(s).`);
          this.draft = { subject: '', body: '', sendAt: this.defaultSendAt() };
          this.selected.set(new Set());
          this.busy.set(false);
        },
        error: (err) => this.fail(err),
      });
  }

  cancel(m: ScheduledMessage): void {
    if (!confirm(`Cancel "${m.subject}"? It won't be sent.`)) return;
    this.service.cancelMessage(m.id).subscribe({
      next: (updated) => this.scheduled.update((list) => list.map((x) => (x.id === updated.id ? updated : x))),
      error: (err) => this.fail(err),
    });
  }

  newTemplate(): void {
    this.tpl = { id: 0, name: '', body: '' };
    this.editingId.set(0);
  }

  editTemplate(t: MessageTemplate): void {
    this.tpl = { ...t };
    this.editingId.set(t.id);
  }

  saveTemplate(): void {
    this.busy.set(true);
    this.error.set(null);
    this.service.saveTemplate({ ...(this.tpl.id ? { id: this.tpl.id } : {}), name: this.tpl.name, body: this.tpl.body }).subscribe({
      next: (saved) => {
        this.templates.update((list) =>
          (list.some((x) => x.id === saved.id) ? list.map((x) => (x.id === saved.id ? saved : x)) : [...list, saved]).sort((a, b) =>
            a.name.localeCompare(b.name),
          ),
        );
        this.editingId.set(null);
        this.busy.set(false);
      },
      error: (err) => this.fail(err),
    });
  }

  deleteTemplate(t: MessageTemplate): void {
    if (!confirm(`Delete "${t.name}"?`)) return;
    this.service.deleteTemplate(t.id).subscribe(() => this.templates.update((list) => list.filter((x) => x.id !== t.id)));
  }

  private fail(err: unknown): void {
    const e = toApiErrors(err);
    this.error.set(Object.values(e.fields)[0] ?? e.message);
    this.busy.set(false);
  }

  /** Tomorrow at 09:00, as the value for a datetime-local input. */
  private defaultSendAt(): string {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    d.setHours(9, 0, 0, 0);
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T09:00`;
  }
}
