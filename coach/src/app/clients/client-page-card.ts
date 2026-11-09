import { DatePipe } from '@angular/common';
import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { toApiErrors } from '../core/api-errors';
import { CheckInsService, ClientPageStatus } from '../core/check-ins.service';
import { Client } from '../core/models';

/**
 * The client's personal page from the coach's side: every email the client
 * gets opens it. Share the link, see when it was last opened, or turn all
 * links off (e.g. if the client forwarded one).
 */
@Component({
  selector: 'app-client-page-card',
  imports: [DatePipe],
  template: `
    <section class="card section">
      <div class="section__header">
        <div>
          <h2>{{ firstName() }}'s page</h2>
          <p class="muted">
            One page for everything: their to-do list (intake, check-ins) and forms. Every email they get opens it.
          </p>
        </div>
      </div>

      @if (status(); as s) {
        <p class="stats">
          @if (s.last_opened_at) {
            Last opened <strong>{{ s.last_opened_at | date: 'EEE d MMM, HH:mm' }}</strong>
          } @else {
            <strong>Not opened yet</strong>
          }
          @if (s.confirmed_devices) { · {{ s.confirmed_devices }} confirmed {{ s.confirmed_devices === 1 ? 'device' : 'devices' }} }
        </p>
      }

      @if (error()) {
        <p class="alert alert--error" role="alert">{{ error() }}</p>
      }
      @if (notice()) {
        <p class="alert alert--success" role="status">{{ notice() }}</p>
      }
      @if (url(); as link) {
        <div class="copy">
          <input readonly [value]="link" aria-label="Link to the client's page" (focus)="$any($event.target).select()" />
          <button class="btn" type="button" (click)="copy(link)">{{ copied() ? 'Copied' : 'Copy' }}</button>
        </div>
      }

      @if (!client().archived_at) {
        <div class="actions">
          <button class="btn" type="button" (click)="emailLink()" [disabled]="busy()">Email page link</button>
          <button class="btn" type="button" (click)="getLink()" [disabled]="busy()">Get link to share</button>
          <button class="link-button danger" type="button" (click)="revoke()" [disabled]="busy()">
            Revoke all links
          </button>
        </div>
      }
    </section>
  `,
  styles: `
    .section {
      padding: 24px;
      margin-bottom: 24px;
    }
    .section__header h2 {
      margin: 0 0 4px;
    }
    .stats {
      margin: 0 0 12px;
    }
    .copy {
      display: flex;
      gap: 8px;
      margin-bottom: 12px;
    }
    .actions {
      display: flex;
      gap: 8px;
      align-items: center;
      flex-wrap: wrap;
    }
    .danger {
      color: var(--danger);
      margin-left: 8px;
    }
  `,
})
export class ClientPageCard implements OnInit {
  private readonly service = inject(CheckInsService);

  readonly client = input.required<Client>();
  readonly firstName = computed(() => this.client().name.split(' ')[0]);

  readonly status = signal<ClientPageStatus | null>(null);
  readonly url = signal<string | null>(null);
  readonly copied = signal(false);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);

  ngOnInit(): void {
    this.service.clientPage(this.client().id).subscribe((s) => this.status.set(s));
  }

  emailLink(): void {
    this.run(true, `Page link emailed to ${this.client().email}.`);
  }

  getLink(): void {
    this.run(false, 'Here is a link you can send by chat. Earlier links keep working.');
  }

  async copy(link: string): Promise<void> {
    await navigator.clipboard.writeText(link);
    this.copied.set(true);
  }

  revoke(): void {
    const ok = confirm(
      `Turn off all of ${this.firstName()}'s links?\n\n` +
        'Every link they have (in emails or bookmarks) will stop working, and confirmed devices are forgotten. ' +
        'Use this if a link was shared with someone else. You can then send a new one.',
    );
    if (!ok) return;
    this.busy.set(true);
    this.reset();
    this.service.revokeClientLinks(this.client().id).subscribe({
      next: (s) => {
        this.status.set(s);
        this.notice.set('All links are off. Use "Email page link" to send a new one.');
        this.busy.set(false);
      },
      error: (err) => this.fail(err),
    });
  }

  private run(sendEmail: boolean, message: string): void {
    this.busy.set(true);
    this.reset();
    this.service.clientPageLink(this.client().id, sendEmail).subscribe({
      next: ({ url, ...s }) => {
        this.status.set(s);
        this.url.set(url);
        this.notice.set(message);
        this.busy.set(false);
      },
      error: (err) => this.fail(err),
    });
  }

  private reset(): void {
    this.error.set(null);
    this.notice.set(null);
    this.url.set(null);
    this.copied.set(false);
  }

  private fail(err: unknown): void {
    this.error.set(toApiErrors(err).message);
    this.busy.set(false);
  }
}
