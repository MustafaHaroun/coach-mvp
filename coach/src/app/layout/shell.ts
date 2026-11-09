import { Component, computed, inject, signal } from '@angular/core';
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
        <button class="menu-button" type="button" (click)="menuOpen.set(!menuOpen())" [attr.aria-expanded]="menuOpen()" aria-controls="main-nav">
          {{ menuOpen() ? 'Close' : 'Menu' }}
        </button>
        <nav class="topbar__nav" id="main-nav" [class.is-open]="menuOpen()" (click)="menuOpen.set(false)">
          <a routerLink="/home" routerLinkActive="is-active">Home</a>
          <a routerLink="/inbox" routerLinkActive="is-active">Inbox</a>
          <a routerLink="/clients" routerLinkActive="is-active">Clients</a>
          <a routerLink="/messages" routerLinkActive="is-active">Messages</a>
          <a routerLink="/settings" routerLinkActive="is-active">Settings</a>
          <a routerLink="/billing" routerLinkActive="is-active">Billing</a>
          <button class="link-button" type="button" (click)="logout()">Log out</button>
        </nav>
      </div>
    </header>
    @if (banner(); as b) {
      <div class="banner banner--{{ b.tone }}" role="status">
        <div class="banner__inner">
          <span>{{ b.text }}</span>
          <a routerLink="/billing">{{ b.action }}</a>
        </div>
      </div>
    }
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
    .menu-button {
      display: none;
      background: none;
      border: 1px solid var(--border);
      border-radius: 8px;
      color: var(--text);
      font: inherit;
      font-weight: 600;
      padding: 6px 14px;
      min-height: 40px;
    }
    /* Phones and small tablets: the links fold into a menu under the top bar. */
    @media (max-width: 760px) {
      .topbar__inner {
        position: relative;
      }
      .menu-button {
        display: block;
      }
      .topbar__nav {
        display: none;
        position: absolute;
        top: 56px;
        left: 0;
        right: 0;
        z-index: 10;
        flex-direction: column;
        align-items: stretch;
        gap: 0;
        background: var(--surface);
        border-bottom: 1px solid var(--border);
        box-shadow: 0 8px 16px rgb(0 0 0 / 0.15);
      }
      .topbar__nav.is-open {
        display: flex;
      }
      .topbar__nav a,
      .topbar__nav .link-button {
        padding: 14px 16px;
        border-top: 1px solid var(--border);
        text-align: left;
        min-height: 48px;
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
    .banner {
      padding: 10px 16px;
      font-weight: 500;
    }
    .banner__inner {
      max-width: 1100px;
      margin: 0 auto;
      display: flex;
      gap: 12px;
      justify-content: space-between;
      flex-wrap: wrap;
    }
    .banner a {
      font-weight: 700;
      color: inherit;
    }
    .banner--info {
      background: var(--accent-soft);
      color: var(--accent);
    }
    .banner--warn {
      background: var(--warn-soft);
      color: var(--warn-text);
    }
    .banner--danger {
      background: var(--danger-soft);
      color: var(--danger);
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
  readonly menuOpen = signal(false);

  /** Trial ending soon, payment problem, or paused: always visible, linking to Billing. */
  readonly banner = computed(() => {
    const b = this.auth.coach()?.billing;
    if (!b) return null;
    const date = (iso: string | null) =>
      iso ? new Date(iso).toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'long' }) : '';
    if (b.state === 'read_only') {
      return { tone: 'danger', text: `Your account is paused. Your data will be deleted on ${date(b.deletes_at)}.`, action: 'Choose a plan' };
    }
    if (b.state === 'grace') {
      return { tone: 'warn', text: `Your last payment failed. Please update your card before ${date(b.grace_ends_at)}.`, action: 'Fix billing' };
    }
    if (b.state === 'trial' && !b.subscribed && b.trial_ends_at) {
      const days = Math.ceil((new Date(b.trial_ends_at).getTime() - Date.now()) / 86_400_000);
      if (days <= 5) {
        return { tone: 'info', text: `Your free trial ends ${days <= 1 ? 'today' : `in ${days} days`}.`, action: 'Choose a plan' };
      }
    }
    return null;
  });
  private readonly router = inject(Router);

  async logout(): Promise<void> {
    await this.auth.logout();
    await this.router.navigate(['/login']);
  }
}
