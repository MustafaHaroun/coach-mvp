import { Component, inject, input, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { ApiErrors, toApiErrors } from '../core/api-errors';
import { AuthService } from '../core/auth.service';

@Component({
  selector: 'app-reset-password',
  imports: [ReactiveFormsModule, RouterLink],
  template: `
    <h1>Choose a new password</h1>
    @if (done()) {
      <p class="alert alert--success" role="status">Your password has been changed.</p>
      <a class="btn btn--primary btn--block" routerLink="/login">Log in</a>
    } @else {
      <form [formGroup]="form" (ngSubmit)="submit()" novalidate>
        @if (errors()?.message; as message) {
          <p class="alert alert--error" role="alert">{{ message }}</p>
        }
        <label class="field">
          <span>Email</span>
          <input type="email" formControlName="email" autocomplete="email" required />
          @if (errors()?.fields?.['email']; as e) { <small class="field__error">{{ e }}</small> }
        </label>
        <label class="field">
          <span>New password <em>(at least 10 characters)</em></span>
          <input type="password" formControlName="password" autocomplete="new-password" required />
          @if (errors()?.fields?.['password']; as e) { <small class="field__error">{{ e }}</small> }
        </label>
        <label class="field">
          <span>Repeat new password</span>
          <input type="password" formControlName="password_confirmation" autocomplete="new-password" required />
        </label>
        <button class="btn btn--primary btn--block" type="submit" [disabled]="busy()">
          {{ busy() ? 'Saving…' : 'Save new password' }}
        </button>
      </form>
    }
  `,
})
export class ResetPassword {
  private readonly auth = inject(AuthService);

  /** From the route: /reset-password/:token */
  readonly token = input.required<string>();

  readonly form = inject(NonNullableFormBuilder).group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required, Validators.minLength(10)]],
    password_confirmation: ['', Validators.required],
  });
  readonly busy = signal(false);
  readonly done = signal(false);
  readonly errors = signal<ApiErrors | null>(null);

  async submit(): Promise<void> {
    const value = this.form.getRawValue();
    if (this.form.invalid || value.password !== value.password_confirmation) {
      this.errors.set({ message: 'Check your email and that both passwords match.', fields: {} });
      return;
    }
    this.busy.set(true);
    this.errors.set(null);
    try {
      await this.auth.resetPassword({ ...value, token: this.token() });
      this.done.set(true);
    } catch (err) {
      this.errors.set(toApiErrors(err));
    } finally {
      this.busy.set(false);
    }
  }
}
