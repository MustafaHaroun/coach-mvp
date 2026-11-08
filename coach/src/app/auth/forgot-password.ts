import { Component, inject, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiErrors, toApiErrors } from '../core/api-errors';
import { AuthService } from '../core/auth.service';

@Component({
  selector: 'app-forgot-password',
  imports: [ReactiveFormsModule, RouterLink],
  template: `
    <h1>Reset your password</h1>
    @if (sent(); as message) {
      <p class="alert alert--success" role="status">{{ message }}</p>
    } @else {
      <p class="muted">We'll email you a link to choose a new password.</p>
      <form [formGroup]="form" (ngSubmit)="submit()" novalidate>
        @if (errors()?.message; as message) {
          <p class="alert alert--error" role="alert">{{ message }}</p>
        }
        <label class="field">
          <span>Email</span>
          <input type="email" formControlName="email" autocomplete="email" required />
        </label>
        <button class="btn btn--primary btn--block" type="submit" [disabled]="busy()">
          {{ busy() ? 'Sending…' : 'Send reset link' }}
        </button>
      </form>
    }
    <p class="auth-links"><a routerLink="/login">Back to log in</a></p>
  `,
})
export class ForgotPassword {
  private readonly auth = inject(AuthService);

  readonly form = inject(NonNullableFormBuilder).group({
    email: ['', [Validators.required, Validators.email]],
  });
  readonly busy = signal(false);
  readonly sent = signal<string | null>(null);
  readonly errors = signal<ApiErrors | null>(null);

  async submit(): Promise<void> {
    if (this.form.invalid) {
      this.errors.set({ message: 'Enter a valid email address.', fields: {} });
      return;
    }
    this.busy.set(true);
    this.errors.set(null);
    try {
      this.sent.set(await this.auth.forgotPassword(this.form.getRawValue().email));
    } catch (err) {
      this.errors.set(toApiErrors(err));
    } finally {
      this.busy.set(false);
    }
  }
}
