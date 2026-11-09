import { Component, inject } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { AuthService } from '../core/auth.service';

@Component({
  selector: 'app-shell',
  imports: [RouterOutlet, RouterLink, RouterLinkActive],
  template: `
    <header class="topbar">
      <div class="topbar__inner">
        <a class="topbar__brand" routerLink="/home">
          {{ auth.coach()?.business_name || 'Coach MVP' }}
        </a>
        <nav class="topbar__nav">
          <a routerLink="/home" routerLinkActive="is-active">Home</a>
          <a routerLink="/inbox" routerLinkActive="is-active">Inbox</a>
          <a routerLink="/clients" routerLinkActive="is-active">Clients</a>
          <a routerLink="/messages" routerLinkActive="is-active">Messages</a>
          <a routerLink="/settings" routerLinkActive="is-active">Settings</a>
          <button class="link-button" type="button" (click)="logout()">Log out</button>
        </nav>
      </div>
    </header>
    <main class="page">
      <router-outlet />
    </main>
  `,
  styles: `
    .topbar {
      background: var(--surface);
      border-bottom: 1px solid var(--border);
    }
    .topbar__inner {
      max-width: 1100px;
      margin: 0 auto;
      padding: 0 16px;
      height: 56px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 16px;
    }
    .topbar__brand {
      font-weight: 700;
      color: var(--text);
      text-decoration: none;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .topbar__nav {
      display: flex;
      gap: 16px;
      align-items: center;
      flex-shrink: 0;
      white-space: nowrap;
    }
    @media (max-width: 480px) {
      .topbar__nav {
        gap: 12px;
        font-size: 0.95rem;
      }
    }
    .topbar__nav a {
      color: var(--muted);
      text-decoration: none;
      font-weight: 500;
    }
    .topbar__nav a.is-active {
      color: var(--accent);
    }
    .page {
      max-width: 1100px;
      margin: 0 auto;
      padding: 24px 16px 64px;
    }
  `,
})
export class Shell {
  protected readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  async logout(): Promise<void> {
    await this.auth.logout();
    await this.router.navigate(['/login']);
  }
}
