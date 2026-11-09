import { Component, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { LinkService, errorMessage, fieldErrors } from '../core/link.service';

/** "Confirm this device": the coach asked for an emailed code the first time a page is opened on a new device. */
@Component({
  selector: 'app-verify-device',
  imports: [FormsModule],
  template: `
    <section class="card">
      <p class="eyebrow">{{ coachName() }}</p>
      <h1>Confirm it's you</h1>
      <p>
        To keep your information private, we'll email a 6-digit code to <strong>{{ emailHint() }}</strong>.
        You only need to do this once on this phone or computer.
      </p>

      @if (sentMessage()) {
        <p class="muted">{{ sentMessage() }} It works for 10 minutes.</p>
        <form (ngSubmit)="verify()" novalidate>
          <label class="field">
            <span>Code</span>
            <input
              name="code"
              [(ngModel)]="code"
              inputmode="numeric"
              autocomplete="one-time-code"
              maxlength="6"
              pattern="[0-9]*"
              class="code"
            />
          </label>
          @if (error()) {
            <p class="alert" role="alert">{{ error() }}</p>
          }
          <button class="btn" type="submit" [disabled]="busy()">{{ busy() ? 'Checking…' : 'Confirm' }}</button>
        </form>
        <button class="link" type="button" (click)="send()" [disabled]="busy()">Send a new code</button>
      } @else {
        @if (error()) {
          <p class="alert" role="alert">{{ error() }}</p>
        }
        <button class="btn" type="button" (click)="send()" [disabled]="busy()">
          {{ busy() ? 'Sending…' : 'Email me a code' }}
        </button>
      }
    </section>
  `,
  styles: `
    .code {
      font-size: 1.6rem !important;
      letter-spacing: 0.4em;
      text-align: center;
    }
    .link {
      display: block;
      margin: 16px auto 0;
      background: none;
      border: none;
      color: var(--muted);
      text-decoration: underline;
      font: inherit;
      min-height: 44px;
    }
  `,
})
export class VerifyDevice {
  private readonly api = inject(LinkService);

  readonly token = input.required<string>();
  readonly emailHint = input.required<string>();
  readonly coachName = input('');
  readonly verified = output<void>();

  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly sentMessage = signal<string | null>(null);
  code = '';

  async send(): Promise<void> {
    this.busy.set(true);
    this.error.set(null);
    try {
      this.sentMessage.set(await this.api.sendDeviceCode(this.token()));
      this.code = '';
    } catch (err) {
      this.error.set(Object.values(fieldErrors(err))[0] ?? errorMessage(err));
    } finally {
      this.busy.set(false);
    }
  }

  async verify(): Promise<void> {
    const code = this.code.replace(/\D/g, '');
    if (code.length !== 6) {
      this.error.set('Please enter the 6 digits from the email.');
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    try {
      await this.api.verifyDevice(this.token(), code);
      this.verified.emit();
    } catch (err) {
      this.error.set(Object.values(fieldErrors(err))[0] ?? errorMessage(err));
    } finally {
      this.busy.set(false);
    }
  }
}
