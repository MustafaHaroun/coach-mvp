import { DatePipe, NgTemplateOutlet } from '@angular/common';
import { Component, OnInit, computed, inject, input, signal } from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { LinkInfo, LinkService, Task, VerificationRequired } from '../core/link.service';
import { CheckInForm } from './check-in-form';
import { DeleteRequest } from './delete-request';
import { IntakeForm } from './intake-form';
import { InvalidLink } from './invalid-link';
import { NutritionCard } from './nutrition-card';
import { PlanCard } from './plan-card';
import { VerifyDevice } from './verify-device';

type View = 'intake' | 'check-in' | 'delete-my-data';

/**
 * The client's personal page: /c/h/<token> shows the to-do list, and
 * /c/h/<token>/<view> opens a form from it. Every email links here.
 */
@Component({
  selector: 'app-home-page',
  imports: [DatePipe, NgTemplateOutlet, RouterLink, IntakeForm, CheckInForm, DeleteRequest, InvalidLink, VerifyDevice, PlanCard, NutritionCard],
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
      @case ('verify') {
        <app-verify-device [token]="token()" [emailHint]="verification()!.emailHint" [coachName]="verification()!.coachName" (verified)="load()" />
      }
      @case ('ready') {
        @if (info(); as i) {
          @if (i.unavailable && view() !== 'delete-my-data') {
            <section class="card">
              <p class="eyebrow">{{ i.coach_name }}</p>
              <h1>Temporarily unavailable</h1>
              <p>Hi {{ i.client_first_name }}, this page isn't available right now. Please contact your coach.</p>
              <p class="muted">Your information is safe and hasn't changed.</p>
            </section>
          } @else {
          @switch (view()) {
            @case ('intake') {
              @if (i.intake) {
                <a class="back" [routerLink]="home()">&larr; My to-do list</a>
                <app-intake-form [token]="token()" [info]="i" (done)="finished('Intake form sent. Thank you!')" />
              } @else {
                <ng-container [ngTemplateOutlet]="nothingHere" />
              }
            }
            @case ('check-in') {
              @if (i.check_in?.is_open) {
                <a class="back" [routerLink]="home()">&larr; My to-do list</a>
                <app-check-in-form [token]="token()" [info]="i" (done)="finished('Check-in sent. Have a great week!')" />
              } @else {
                <ng-container [ngTemplateOutlet]="nothingHere" />
              }
            }
            @case ('delete-my-data') {
              <app-delete-request [token]="token()" [preloaded]="i" [back]="home()" />
            }
            @default {
              <header class="intro">
                <p class="eyebrow">{{ i.coach_name }}</p>
                <h1>Hi {{ i.client_first_name }}</h1>
              </header>

              @if (notice()) {
                <p class="notice" role="status">✓ {{ notice() }}</p>
              }

              <h2 class="section-title">To do</h2>
              @if (todo().length) {
                <ul class="tasks">
                  @for (t of todo(); track t.key) {
                    <li>
                      <a class="task card" [routerLink]="[...home(), viewFor(t)]">
                        <span class="task__check" aria-hidden="true"></span>
                        <span class="task__text">
                          <strong>{{ t.title }}</strong>
                          <span class="muted">
                            {{ t.description }}
                            @if (t.due_date) { · since {{ t.due_date | date: 'EEE d MMM' }} }
                          </span>
                        </span>
                        <span class="task__go" aria-hidden="true">›</span>
                      </a>
                    </li>
                  }
                </ul>
              } @else {
                <p class="card caught-up">You're all caught up ✓</p>
              }

              @if (i.next_check_in && !hasOpenCheckIn()) {
                <p class="muted next">Next check-in: <strong>{{ i.next_check_in | date: 'EEEE d MMMM' }}</strong>. We'll email you.</p>
              }

              @if (i.plan) {
                <div class="block"><app-plan-card [plan]="i.plan" [token]="token()" /></div>
              }
              @if (i.nutrition) {
                <div class="block"><app-nutrition-card [token]="token()" [week]="i.nutrition" [target]="i.plan?.target ?? null" /></div>
              }

              @if (done().length) {
                <h2 class="section-title">Done</h2>
                <ul class="tasks">
                  @for (t of done(); track t.key) {
                    <li class="task task--done card">
                      <span class="task__check task__check--done" aria-hidden="true">✓</span>
                      <span class="task__text">
                        <strong>{{ t.title }}</strong>
                        <span class="muted">{{ t.description }} {{ t.done_at | date: 'EEE d MMM' }}</span>
                      </span>
                    </li>
                  }
                </ul>
              }

              @if (showTip()) {
                <aside class="tip card">
                  <p><strong>Tip:</strong> bookmark this page or use "Add to Home Screen" so it's one tap away. Every email from your coach opens this page.</p>
                  <button type="button" class="link" (click)="hideTip()">Got it</button>
                </aside>
              }
            }
          }

          }
          <footer class="footer">
            <p>Coaching by {{ i.coach_name }}.</p>
            @if (view() !== 'delete-my-data') {
              <a [routerLink]="[...home(), 'delete-my-data']">Delete my data</a> ·
            }
            <a routerLink="/privacy">Privacy</a>
          </footer>
        }
      }
    }

    <ng-template #nothingHere>
      <section class="card">
        <h1>Nothing to fill in here</h1>
        <p>This has already been sent, or it isn't on your list right now.</p>
        <a class="btn" [routerLink]="home()">Go to my to-do list</a>
      </section>
    </ng-template>
  `,
  styles: `
    .back {
      display: inline-flex;
      min-height: 44px;
      align-items: center;
      color: var(--muted);
      margin-bottom: 4px;
    }
    .section-title {
      font-size: 1rem;
      text-transform: uppercase;
      letter-spacing: 0.04em;
      color: var(--muted);
      margin: 24px 0 8px;
    }
    .tasks {
      list-style: none;
      padding: 0;
      margin: 0;
      display: grid;
      gap: 10px;
    }
    .task {
      display: flex;
      align-items: center;
      gap: 14px;
      padding: 16px;
      color: var(--text);
      text-decoration: none;
      min-height: 72px;
    }
    a.task:active {
      transform: scale(0.99);
    }
    .task__check {
      width: 26px;
      height: 26px;
      flex-shrink: 0;
      border: 2px solid var(--accent);
      border-radius: 50%;
    }
    .task__check--done {
      background: var(--accent);
      color: var(--accent-text);
      display: grid;
      place-items: center;
      font-size: 0.9rem;
      font-weight: 700;
    }
    .task__text {
      flex: 1;
      display: flex;
      flex-direction: column;
      gap: 2px;
    }
    .task__text .muted {
      font-size: 0.92rem;
    }
    .task__go {
      font-size: 1.8rem;
      color: var(--muted);
      line-height: 1;
    }
    .task--done .task__text strong {
      color: var(--muted);
    }
    .caught-up {
      text-align: center;
      font-weight: 600;
    }
    .next {
      margin: 12px 0 0;
    }
    .block {
      margin-top: 24px;
    }
    .notice {
      background: color-mix(in srgb, var(--accent) 15%, var(--surface));
      color: var(--text);
      padding: 12px 14px;
      border-radius: 10px;
      font-weight: 600;
    }
    .tip {
      margin-top: 24px;
      font-size: 0.92rem;
    }
    .tip p {
      margin: 0 0 4px;
    }
    .link {
      background: none;
      border: none;
      padding: 0;
      min-height: 44px;
      color: var(--accent);
      font: inherit;
      font-weight: 600;
    }
  `,
})
export class HomePage implements OnInit {
  private readonly api = inject(LinkService);
  private readonly router = inject(Router);

  /** From the route: /h/:token and /h/:token/:view */
  readonly token = input.required<string>();
  readonly viewParam = input<string | undefined>(undefined, { alias: 'view' });

  readonly info = signal<LinkInfo | null>(null);
  readonly state = signal<'loading' | 'invalid' | 'offline' | 'verify' | 'ready'>('loading');
  readonly verification = signal<VerificationRequired | null>(null);
  /** "Check-in sent…", handed over by the form page when it sends the client back to the list. */
  readonly notice = signal<string | null>(this.router.getCurrentNavigation()?.extras.state?.['notice'] ?? null);
  readonly showTip = signal(this.tipWanted());

  readonly view = computed(() => this.viewParam() as View | undefined);
  readonly home = computed(() => ['/h', this.token()]);
  readonly todo = computed(() => (this.info()?.tasks ?? []).filter((t) => t.status === 'todo'));
  readonly done = computed(() => (this.info()?.tasks ?? []).filter((t) => t.status === 'done'));
  readonly hasOpenCheckIn = computed(() => !!this.info()?.check_in?.is_open);

  ngOnInit(): void {
    // Each address (list or a form) creates this page afresh, so loading once is enough.
    this.load();

    // Show the confirmation once: the browser would otherwise bring it back on reload.
    if (this.notice()) {
      try {
        const { notice: _shown, ...rest } = history.state ?? {};
        history.replaceState(rest, '');
      } catch {
        // ignore
      }
    }
  }

  async load(): Promise<void> {
    this.state.set('loading');
    try {
      this.info.set(await this.api.get(this.token()));
      this.state.set('ready');
    } catch (err) {
      if (err instanceof VerificationRequired) {
        this.verification.set(err);
        this.state.set('verify');
      } else {
        this.state.set((err as { status?: number })?.status === 0 ? 'offline' : 'invalid');
      }
    }
  }

  viewFor(task: Task): View {
    return task.kind === 'intake' ? 'intake' : 'check-in';
  }

  /** A form was sent: back to the list (a fresh page that loads it ticked), with a confirmation. */
  async finished(message: string): Promise<void> {
    await this.router.navigate(this.home(), { state: { notice: message } });
    window.scrollTo({ top: 0 });
  }

  hideTip(): void {
    this.showTip.set(false);
    try {
      localStorage.setItem('tip-hidden', '1');
    } catch {
      // ignore
    }
  }

  private tipWanted(): boolean {
    try {
      return localStorage.getItem('tip-hidden') !== '1';
    } catch {
      return true;
    }
  }
}
