import { CurrencyPipe, DatePipe } from '@angular/common';
import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { toApiErrors } from '../core/api-errors';
import { AuthService } from '../core/auth.service';
import { CheckInsService } from '../core/check-ins.service';
import { BillingOverview, BillingQuote } from '../core/models';

/** Plan, trial, price breakdown; subscribe through Stripe Checkout; manage through Stripe's portal. */
@Component({
  selector: 'app-billing',
  imports: [CurrencyPipe, DatePipe],
  template: `
    <h1>Billing</h1>

    @if (checkoutResult() === 'success') {
      <p class="alert alert--success" role="status">
        Thank you! Your subscription is being set up. This page updates in a moment.
      </p>
    } @else if (checkoutResult() === 'cancelled') {
      <p class="alert alert--error" role="status">Checkout was cancelled. Nothing was charged.</p>
    }
    @if (error()) {
      <p class="alert alert--error" role="alert">{{ error() }}</p>
    }

    @if (data(); as d) {
      @let s = d.status;
      <section class="card section status status--{{ s.state }}">
        @switch (s.state) {
          @case ('trial') {
            <h2>Free trial</h2>
            <p>
              Every feature, no card needed. Your trial ends <strong>{{ s.trial_ends_at | date: 'EEEE d MMMM' }}</strong>
              ({{ daysLeft(s.trial_ends_at) }}).
              @if (s.subscribed) { You've already chosen a plan: you'll be charged when the trial ends. }
            </p>
          }
          @case ('active') {
            <h2>Subscribed</h2>
            @if (d.subscription; as sub) {
              @if (sub.status === 'trialing') {
                <p>
                  {{ sub.interval === 'year' ? 'Annual' : 'Monthly' }} plan chosen. You're still on your free trial: the first
                  payment is on <strong>{{ sub.renews_at | date: 'd MMMM y' }}</strong>.
                  @if (sub.card_last_four) { Card ending {{ sub.card_last_four }}. }
                </p>
              } @else {
              <p>
                {{ sub.interval === 'year' ? 'Annual' : 'Monthly' }} plan ·
                @if (sub.cancel_at_period_end) {
                  <strong>cancelled, ends {{ sub.renews_at | date: 'd MMMM y' }}</strong>
                } @else {
                  renews {{ sub.renews_at | date: 'd MMMM y' }}
                }
                @if (sub.card_last_four) { · card ending {{ sub.card_last_four }} }
              </p>
              }
            } @else {
              <p>Your subscription is active.</p>
            }
          }
          @case ('grace') {
            <h2>Payment problem</h2>
            <p>
              Your latest payment didn't go through. Everything keeps working until
              <strong>{{ s.grace_ends_at | date: 'EEEE d MMMM' }}</strong>. Please update your card.
            </p>
          }
          @case ('read_only') {
            <h2>Your account is paused</h2>
            <p>
              @switch (s.reason) {
                @case ('trial_ended') { Your free trial has ended. }
                @case ('payment_failed') { We couldn't take your payment. }
                @case ('canceled') { Your subscription has ended. }
              }
              You can still see everything, but you can't make changes, and your clients' pages and check-ins are
              paused.
            </p>
            <p>
              <strong>Your data will be deleted on {{ s.deletes_at | date: 'EEEE d MMMM y' }}</strong> unless you choose a plan.
            </p>
          }
        }
      </section>

      @if (!s.subscribed || s.state === 'read_only') {
        <section class="plans">
          @for (q of [d.quotes.month, d.quotes.year]; track q.interval) {
            <div class="card plan">
              <h2>{{ q.interval === 'month' ? 'Monthly' : 'Annual' }}</h2>
              @if (q.interval === 'year') { <p class="save">2 months free</p> }
              <p class="price">
                {{ q.total_cents / 100 | currency: q.currency.toUpperCase() }}
                <span class="muted">/ {{ q.interval }}</span>
              </p>
              <ul class="breakdown">
                <li>{{ q.base_cents / 100 | currency: q.currency.toUpperCase() }} includes {{ q.included_seats }} clients</li>
                <li>
                  {{ q.extra_seat_cents / 100 | currency: q.currency.toUpperCase() }} per extra client
                  @if (q.extra_seats) { × {{ q.extra_seats }} = {{ (q.extra_seats * q.extra_seat_cents) / 100 | currency: q.currency.toUpperCase() }} }
                </li>
              </ul>
              <button class="btn btn--primary btn--block" type="button" (click)="subscribe(q)" [disabled]="busy()">
                Choose {{ q.interval === 'month' ? 'monthly' : 'annual' }}
              </button>
            </div>
          }
        </section>
        <p class="muted small">
          You have {{ d.seats }} active {{ d.seats === 1 ? 'client' : 'clients' }}. Archived clients don't count.
          The price follows your number of active clients: adding or archiving clients adjusts your next invoice.
          @if (s.state === 'trial') { Choosing a plan now still gives you the rest of your free trial. }
          Payments are handled securely by Stripe.
        </p>
      }

      @if (s.subscribed) {
        <section class="card section">
          <h2>Manage billing</h2>
          <p class="muted">Update your card, download invoices, or cancel. Opens Stripe's secure billing page.</p>
          <button class="btn" type="button" (click)="manage()" [disabled]="busy()">Manage billing</button>
          <p class="muted small">
            {{ d.seats }} active {{ d.seats === 1 ? 'client' : 'clients' }} ·
            {{ (d.subscription?.interval === 'year' ? d.quotes.year : d.quotes.month).total_cents / 100 | currency: d.quotes.month.currency.toUpperCase() }}
            per {{ d.subscription?.interval === 'year' ? 'year' : 'month' }} at the current count.
          </p>
        </section>
      }
    } @else if (!error()) {
      <p class="muted">Loading…</p>
    }
  `,
  styles: `
    .section {
      padding: 20px 24px;
      margin-bottom: 20px;
      max-width: 820px;
    }
    .status h2 {
      margin-bottom: 6px;
    }
    .status p {
      margin: 0 0 6px;
    }
    .status--read_only {
      border-color: var(--danger-border);
      background: var(--danger-soft);
    }
    .status--grace {
      border-color: var(--warn-text);
      background: var(--warn-soft);
    }
    .plans {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
      gap: 16px;
      max-width: 820px;
      margin-bottom: 12px;
    }
    .plan {
      padding: 20px 24px;
      position: relative;
    }
    .save {
      position: absolute;
      top: 18px;
      right: 20px;
      margin: 0;
      font-size: 0.8rem;
      font-weight: 700;
      color: var(--accent);
      background: var(--accent-soft);
      padding: 2px 10px;
      border-radius: 999px;
    }
    .price {
      font-size: 2rem;
      font-weight: 700;
      margin: 4px 0 8px;
    }
    .price .muted {
      font-size: 1rem;
      font-weight: 400;
    }
    .breakdown {
      padding-left: 18px;
      color: var(--muted);
      margin: 0 0 16px;
    }
    .small {
      font-size: 0.9rem;
      max-width: 820px;
    }
  `,
})
export class Billing implements OnInit {
  private readonly service = inject(CheckInsService);
  private readonly auth = inject(AuthService);

  /** From the URL after Stripe Checkout: ?checkout=success|cancelled */
  readonly checkout = input<string | undefined>();
  readonly checkoutResult = computed(() => this.checkout());

  readonly data = signal<BillingOverview | null>(null);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);

  ngOnInit(): void {
    this.load();
    // Stripe tells us about a new subscription by webhook, a moment after Checkout.
    if (this.checkout() === 'success') {
      setTimeout(() => this.load(), 3000);
      setTimeout(() => this.load(), 8000);
    }
  }

  daysLeft(iso: string | null): string {
    if (!iso) return '';
    const days = Math.ceil((new Date(iso).getTime() - Date.now()) / 86_400_000);
    return days <= 1 ? 'last day' : `${days} days left`;
  }

  subscribe(q: BillingQuote): void {
    this.go(this.service.checkout(q.interval));
  }

  manage(): void {
    this.go(this.service.portal());
  }

  private go(request: ReturnType<CheckInsService['portal']>): void {
    this.busy.set(true);
    this.error.set(null);
    request.subscribe({
      next: (url) => (window.location.href = url),
      error: (err) => {
        this.error.set(toApiErrors(err).message);
        this.busy.set(false);
      },
    });
  }

  private load(): void {
    this.service.billing().subscribe({
      next: (d) => {
        this.data.set(d);
        this.auth.refresh(); // keep the banner in step
      },
      error: () => this.error.set('Could not load billing. Please try again.'),
    });
  }
}
