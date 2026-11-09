import { Component, OnInit, inject, input, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { LinkInfo, LinkService } from '../core/link.service';
import { CheckInForm } from './check-in-form';
import { IntakeForm } from './intake-form';
import { InvalidLink } from './invalid-link';

/** /c/l/:token, the page every client link opens. Shows the form for the link's purpose. */
@Component({
  selector: 'app-link-page',
  imports: [IntakeForm, CheckInForm, InvalidLink, RouterLink],
  template: `
    @switch (state()) {
      @case ('loading') {
        <p class="muted center">Loading…</p>
      }
      @case ('invalid') {
        <app-invalid-link />
      }
      @case ('offline') {
        <section class="card">
          <h1>No connection</h1>
          <p>Please check your internet connection and try again.</p>
          <button class="btn" type="button" (click)="load()">Try again</button>
        </section>
      }
      @case ('done') {
        <section class="card confirm" role="status">
          <div class="confirm__icon" aria-hidden="true">✓</div>
          <h1>{{ info()?.purpose === 'intake' ? 'All done, thank you!' : 'Check-in sent!' }}</h1>
          <p>
            {{ info()?.purpose === 'intake'
              ? info()?.coach_name + ' will review your answers and set up your plan.'
              : info()?.coach_name + ' will look at it soon. Have a great week!' }}
          </p>
          <p class="muted">You can close this page now.</p>
        </section>
      }
      @case ('form') {
        @if (info(); as i) {
          @if (i.unavailable) {
            <section class="card">
              <h1>Temporarily unavailable</h1>
              <p>This page isn't available right now. Please contact your coach.</p>
            </section>
          } @else if (i.purpose === 'intake') {
            <app-intake-form [token]="token()" [info]="i" (done)="state.set('done')" />
          } @else {
            <app-check-in-form [token]="token()" [info]="i" (done)="state.set('done')" />
          }
        }
      }
    }

    <!-- After submitting, this link is used up; later links (e.g. check-ins) carry the delete option. -->
    @if (info(); as i) {
      @if (state() === 'form') {
      <footer class="footer">
        <p>Coaching by {{ i.coach_name }}.</p>
        <a [routerLink]="['/l', token(), 'delete-my-data']">Delete my data</a> ·
        <a routerLink="/privacy">Privacy</a>
      </footer>
      }
    }
  `,
})
export class LinkPage implements OnInit {
  private readonly api = inject(LinkService);

  readonly token = input.required<string>();
  readonly info = signal<LinkInfo | null>(null);
  readonly state = signal<'loading' | 'invalid' | 'offline' | 'form' | 'done'>('loading');

  ngOnInit(): void {
    this.load();
  }

  async load(): Promise<void> {
    this.state.set('loading');
    try {
      this.info.set(await this.api.get(this.token()));
      this.state.set('form');
    } catch (err: unknown) {
      this.state.set((err as { status?: number })?.status === 0 ? 'offline' : 'invalid');
    }
  }
}
