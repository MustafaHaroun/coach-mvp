import { Component } from '@angular/core';
import { RouterLink, RouterOutlet } from '@angular/router';
import { LEGAL } from './legal';

/** Public pages (no login): privacy policy and terms. */
@Component({
  selector: 'app-legal-layout',
  imports: [RouterOutlet, RouterLink],
  template: `
    <main class="legal">
      <p><a routerLink="/login">&larr; {{ legal.product }}</a></p>
      <article class="card">
        <router-outlet />
      </article>
      <p class="muted small">
        <a routerLink="/privacy">Privacy policy</a> · <a routerLink="/terms">Terms of service</a> · Last updated {{ legal.updated }}
      </p>
    </main>
  `,
  styles: `
    .legal {
      max-width: 760px;
      margin: 0 auto;
      padding: 24px 16px 64px;
    }
    article {
      padding: 28px 32px;
      line-height: 1.6;
    }
    @media (max-width: 600px) {
      article {
        padding: 20px;
      }
    }
    .small {
      font-size: 0.9rem;
      margin-top: 16px;
    }
  `,
})
export class LegalLayout {
  readonly legal = LEGAL;
}
