import { Component } from '@angular/core';

/**
 * Privacy notice for clients (people being coached). DRAFT TEXT: have a lawyer
 * review it before launch, together with the coach-facing policy.
 */
@Component({
  selector: 'app-privacy',
  template: `
    <article class="card legal">
      <h1>Your privacy</h1>
      <p>
        Your coach uses this service to manage your coaching. Your coach decides what information to ask for and is
        responsible for it. We store it securely on their behalf.
      </p>
      <h2>What's stored</h2>
      <p>
        What you share in your forms: your goals, health and food answers, measurements, weight, progress photos, nutrition
        logs and check-in answers, plus your name and email.
      </p>
      <h2>Who can see it</h2>
      <p>Only your coach. It's never sold, used for advertising, or shown publicly.</p>
      <h2>How it's protected</h2>
      <p>
        Everything is sent over secure connections (HTTPS). Sensitive answers are encrypted. Photos are private and only shown
        to your coach through links that expire within minutes. Your personal link is a long random code; please don't share
        it.
      </p>
      <h2>Your choices</h2>
      <p>
        You can ask your coach to see, correct or delete your information at any time, or use "Delete my data" at the bottom
        of your coaching page. When your coach deletes your data, everything is removed, including photos.
      </p>
      <h2>Browser storage</h2>
      <p>This page doesn't use cookies. It saves unfinished forms on your phone so you don't lose your answers.</p>
      <p class="muted">Not medical advice: if you have a medical condition, check with your doctor before changing your diet.</p>
    </article>
  `,
  styles: `
    .legal h2 {
      font-size: 1.05rem;
      margin: 20px 0 6px;
    }
    .legal p {
      margin: 0 0 8px;
    }
  `,
})
export class Privacy {}
