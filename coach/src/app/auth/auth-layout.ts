import { Component } from '@angular/core';
import { RouterLink, RouterOutlet } from '@angular/router';

@Component({
  selector: 'app-auth-layout',
  imports: [RouterOutlet, RouterLink],
  template: `
    <main class="auth">
      <div class="auth__card card">
        <p class="auth__brand">Coach MVP</p>
        <router-outlet />
      </div>
      <p class="legal-links"><a routerLink="/privacy">Privacy</a> · <a routerLink="/terms">Terms</a></p>
    </main>
  `,
  styles: `
    .auth {
      min-height: 100dvh;
      display: grid;
      place-items: center;
      align-content: center;
      gap: 12px;
      padding: 24px 16px;
    }
    .legal-links {
      font-size: 0.9rem;
      color: var(--muted);
      margin: 0;
    }
    .legal-links a {
      color: var(--muted);
    }
    .auth__card {
      width: 100%;
      max-width: 400px;
      padding: 32px;
    }
    .auth__brand {
      font-weight: 700;
      color: var(--accent);
      margin: 0 0 24px;
    }
  `,
})
export class AuthLayout {}
