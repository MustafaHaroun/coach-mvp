import { Component, inject, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { ApiErrors, toApiErrors } from '../core/api-errors';
import { AuthService } from '../core/auth.service';

@Component({
  selector: 'app-login',
  imports: [ReactiveFormsModule, RouterLink],
  template: `
    <h1>Log in</h1>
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
        <span>Password</span>
        <input type="password" formControlName="password" autocomplete="current-password" required />
      </label>
      <label class="checkbox">
        <input type="checkbox" formControlName="remember" /> Keep me logged in
      </label>
      <button class="btn btn--primary btn--block" type="submit" [disabled]="busy()">
        {{ busy() ? 'Logging in…' : 'Log in' }}
      </button>
    </form>
    <p class="auth-links">
      <a routerLink="/forgot-password">Forgot password?</a>
      <span>New here? <a routerLink="/signup">Start your free trial</a></span>
    </p>
  `,
})
export class Login {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  readonly form = inject(NonNullableFormBuilder).group({
    email: ['', [Validators.required, Validators.email]],
    password: ['', Validators.required],
    remember: [true],
  });
  readonly busy = signal(false);
  readonly errors = signal<ApiErrors | null>(null);

  async submit(): Promise<void> {
    if (this.form.invalid) {
      this.errors.set({ message: 'Enter your email and password.', fields: {} });
      return;
    }
    this.busy.set(true);
    this.errors.set(null);
    try {
      const { email, password, remember } = this.form.getRawValue();
      await this.auth.login(email, password, remember);
      await this.router.navigate(['/clients']);
    } catch (err) {
      this.errors.set(toApiErrors(err));
    } finally {
      this.busy.set(false);
    }
  }
}
