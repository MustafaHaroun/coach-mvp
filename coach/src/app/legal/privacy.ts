import { Component } from '@angular/core';
import { LEGAL } from './legal';

@Component({
  selector: 'app-privacy',
  template: `
    <h1>Privacy policy</h1>
    <p>
      {{ l.product }} is operated by {{ l.company }} ("we"). It helps nutrition coaches work with their clients. This
      policy explains what we collect, why, and the choices coaches and clients have.
    </p>

    <h2>Who is responsible for what</h2>
    <p>
      <strong>Coach account data</strong> (your name, email, business details and billing): we are responsible for it.<br />
      <strong>Client data</strong> (everything about a coach's clients): the coach decides what to collect and why, and is
      responsible for it. We store and process it on the coach's behalf, only to run the service.
    </p>

    <h2>What we collect</h2>
    <ul>
      <li><strong>Coaches:</strong> name, email, business name, time zone, password (stored hashed), settings.</li>
      <li>
        <strong>Billing:</strong> handled by Stripe. We never see or store card numbers; we keep a Stripe customer ID and the
        last four digits of the card.
      </li>
      <li>
        <strong>Clients:</strong> name, email, phone (optional), goals, intake answers (which can include health information),
        body measurements, weight, progress photos, nutrition logs, check-in answers, and the consent they gave.
      </li>
      <li><strong>Technical:</strong> server logs for security (IP address, time, page), kept for a short time.</li>
    </ul>

    <h2>How we use it</h2>
    <ul>
      <li>To run the service: show coaches their clients' information, send check-in emails and reminders.</li>
      <li>To bill coaches through Stripe.</li>
      <li>To keep the service secure and fix problems.</li>
    </ul>
    <p>We do not sell personal information, use it for advertising, or use it to train AI models.</p>

    <h2>Where it is stored and who helps us</h2>
    <p>Data is stored in {{ l.hosting }}. We use these service providers, under contracts that protect the data:</p>
    <ul>
      <li>DigitalOcean: servers, database and file storage.</li>
      <li>Stripe: payments.</li>
      <li>Postmark: sending emails.</li>
    </ul>

    <h2>How we protect it</h2>
    <ul>
      <li>All connections use HTTPS.</li>
      <li>Sensitive text (such as health history and notes) is encrypted in the database.</li>
      <li>Photos and reports are stored privately and are only shown through links that expire after minutes.</li>
      <li>Client links are long random codes; we only store a scrambled (hashed) version.</li>
      <li>Database backups are encrypted.</li>
    </ul>

    <h2>How long we keep it</h2>
    <ul>
      <li>As long as the coach's account is active.</li>
      <li>When a coach deletes a client, all of that client's data and photos are deleted.</li>
      <li>If a coach's account stays paused (trial ended or not paid) for 30 days, the account and all its data are deleted.</li>
      <li>Encrypted backups are kept for 30 days, then deleted.</li>
      <li>Billing records are kept by Stripe as required for tax and accounting.</li>
    </ul>

    <h2>Your rights</h2>
    <p>
      You can ask to see, correct or delete your personal information. <strong>Clients</strong> can use "Delete my data" at the
      bottom of their coaching page, or ask their coach directly. <strong>Coaches</strong> can contact us at {{ l.email }}.
      Depending on where you live (for example under Canada's PIPEDA or the EU's GDPR), you may have further rights,
      including complaining to a privacy regulator.
    </p>

    <h2>Cookies and browser storage</h2>
    <p>
      The coach app uses one essential cookie to keep you logged in. Client pages don't use cookies; they keep form drafts in
      the browser so answers aren't lost. We don't use tracking or advertising cookies.
    </p>

    <h2>Not medical advice</h2>
    <p>The service supports coaching. It does not provide medical advice, diagnosis or treatment.</p>

    <h2>Changes and contact</h2>
    <p>
      We'll update this page if anything changes and tell coaches about important changes by email. Questions:
      {{ l.email }}.
    </p>
  `,
})
export class Privacy {
  readonly l = LEGAL;
}
