import { Component, OnInit, inject, input, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { LinkInfo, LinkService, errorMessage } from '../core/link.service';
import { InvalidLink } from './invalid-link';

/** "Delete my data": the client asks; the coach is told and deletes everything. */
@Component({
  selector: 'app-delete-request',
  imports: [RouterLink, InvalidLink],
  template: `
    @if (invalid()) {
      <app-invalid-link />
    } @else if (info(); as i) {
      <section class="card">
        @if (sent() || i.deletion_requested) {
          <h1>Request sent</h1>
          <p>
            {{ i.coach_name }} has been asked to delete all of your data, including photos. Once they do,
            it is gone for good.
          </p>
          <p class="muted">Questions? Reply to any email from your coach.</p>
        } @else {
          <h1>Delete my data</h1>
          <p>
            This asks {{ i.coach_name }} to permanently delete everything stored about you: your answers,
            check-ins, measurements and photos. Your coach will be notified straight away.
          </p>
          <p>This cannot be undone, and your coaching through this service will end.</p>
          @if (error()) {
            <p class="alert" role="alert">{{ error() }}</p>
          }
          <button class="btn btn--danger" type="button" (click)="send()" [disabled]="busy()">
            {{ busy() ? 'Sending…' : 'Yes, ask to delete my data' }}
          </button>
          <a class="btn btn--secondary" [routerLink]="back() ?? ['/l', token()]">Go back</a>
        }
      </section>
    } @else {
      <p class="muted center">Loading…</p>
    }
  `,
  styles: `
    .btn + .btn {
      margin-top: 12px;
    }
  `,
})
export class DeleteRequest implements OnInit {
  private readonly api = inject(LinkService);

  readonly token = input.required<string>();
  /** Already loaded by the personal page; old single-purpose links load it here. */
  readonly preloaded = input<LinkInfo | null>(null);
  /** Where "Go back" leads (defaults to the old link page). */
  readonly back = input<string[] | null>(null);
  readonly info = signal<LinkInfo | null>(null);
  readonly invalid = signal(false);
  readonly sent = signal(false);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);

  async ngOnInit(): Promise<void> {
    if (this.preloaded()) {
      this.info.set(this.preloaded());
      return;
    }
    try {
      this.info.set(await this.api.get(this.token()));
    } catch {
      this.invalid.set(true);
    }
  }

  async send(): Promise<void> {
    this.busy.set(true);
    this.error.set(null);
    try {
      await this.api.requestDeletion(this.token());
      this.sent.set(true);
    } catch (err) {
      this.error.set(errorMessage(err));
    } finally {
      this.busy.set(false);
    }
  }
}
