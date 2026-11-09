import { Component } from '@angular/core';
import { LEGAL } from './legal';

@Component({
  selector: 'app-terms',
  template: `
    <h1>Terms of service</h1>
    <p>
      These terms are an agreement between you (the coach) and {{ l.company }} for using {{ l.product }}. By creating an
      account you agree to them.
    </p>

    <h2>The service</h2>
    <p>
      {{ l.product }} helps nutrition coaches manage clients: intake forms, weekly check-ins, nutrition logs, targets,
      reports and messages. Clients use personal links and don't need an account.
    </p>

    <h2>Free trial</h2>
    <p>
      New accounts get a 14-day free trial with every feature and no card required. If you don't choose a plan by the end
      of the trial, your account is paused (read-only) and your data is kept for 30 days, then deleted.
    </p>

    <h2>Plans and billing</h2>
    <ul>
      <li>
        Prices are in Canadian dollars and shown on the Billing page before you subscribe. The plan includes a set number of
        active clients; each additional active client costs extra. Archived clients don't count.
      </li>
      <li>
        The number of active clients is kept in step with your subscription automatically. When it changes during a billing
        period, the difference is prorated onto your next invoice.
      </li>
      <li>Annual plans are billed once a year in advance.</li>
      <li>Prices don't include taxes unless stated. We'll give notice before changing prices.</li>
      <li>Payments are processed by Stripe.</li>
    </ul>

    <h2>Missed payments and cancelling</h2>
    <p>
      If a payment fails, the service keeps working for 7 days while you update your card. After that, your account is
      paused until payment succeeds. You can cancel anytime from the Billing page; your plan stays active until the end of
      the period you've paid for, then the account is paused. A paused account's data is deleted after 30 days, with email
      warnings before. Payments already made are not refunded, except where the law requires.
    </p>

    <h2>Your responsibilities</h2>
    <ul>
      <li>
        You're responsible for the client information you collect: tell your clients how you use it, get their consent, and
        handle their requests (such as deletion) promptly.
      </li>
      <li>You give nutrition coaching, not medical care. Refer clients to a doctor when needed.</li>
      <li>Keep your login safe, and don't share your account.</li>
      <li>Don't use the service for anything unlawful, or to send spam.</li>
    </ul>

    <h2>Your data</h2>
    <p>
      You own your data and your clients' data. We only use it to provide the service, as described in our
      <a href="/privacy">privacy policy</a>. You can delete clients at any time.
    </p>

    <h2>Availability and changes</h2>
    <p>
      We work to keep the service available and secure but can't promise it will never be interrupted. We may improve or
      change features; we'll tell you in advance about changes that significantly affect you.
    </p>

    <h2>Liability</h2>
    <p>
      To the extent the law allows, we aren't liable for indirect or consequential losses, and our total liability is limited
      to the fees you paid in the 12 months before the claim.
    </p>

    <h2>Ending the agreement</h2>
    <p>
      You can stop using the service at any time. We may suspend accounts that break these terms. Data is handled as
      described above and in the privacy policy.
    </p>

    <h2>Law and contact</h2>
    <p>These terms are governed by the laws of {{ l.province }}, Canada. Questions: {{ l.email }}.</p>
  `,
})
export class Terms {
  readonly l = LEGAL;
}
