import { Component, inject, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { ApiErrors, toApiErrors } from '../core/api-errors';
import { AuthService } from '../core/auth.service';

@Component({
  selector: 'app-signup',
  imports: [ReactiveFormsModule, RouterLink],
  template: `
    <h1>Start your free trial</h1>
    <p class="muted">14 days, all features, no card needed.</p>
    <form [formGroup]="form" (ngSubmit)="submit()" novalidate>
      @if (errors()?.message; as message) {
        <p class="alert alert--error" role="alert">{{ message }}</p>
      }
      <label class="field">
        <span>Your name</span>
        <input formControlName="name" autocomplete="name" required />
        @if (errors()?.fields?.['name']; as e) { <small class="field__error">{{ e }}</small> }
      </label>
      <label class="field">
        <span>Business name <em>(optional)</em></span>
        <input formControlName="business_name" autocomplete="organization" />
      </label>
      <label class="field">
        <span>Email</span>
        <input type="email" formControlName="email" autocomplete="email" required />
        @if (errors()?.fields?.['email']; as e) { <small class="field__error">{{ e }}</small> }
      </label>
      <label class="field">
        <span>Password <em>(at least 10 characters)</em></span>
        <input type="password" formControlName="password" autocomplete="new-password" required />
        @if (errors()?.fields?.['password']; as e) { <small class="field__error">{{ e }}</small> }
      </label>
      <label class="field">
        <span>Repeat password</span>
        <input type="password" formControlName="password_confirmation" autocomplete="new-password" required />
      </label>
      <p class="muted agree">
        By creating an account you agree to the <a routerLink="/terms" target="_blank">terms</a> and the
        <a routerLink="/privacy" target="_blank">privacy policy</a>.
      </p>
      <button class="btn btn--primary btn--block" type="submit" [disabled]="busy()">
        {{ busy() ? 'Creating account…' : 'Create account' }}
      </button>
    </form>
    <p class="auth-links">
      <span>Already have an account? <a routerLink="/login">Log in</a></span>
    </p>
  `,
  styles: `
    .agree {
      font-size: 0.9rem;
    }
  `,
})
export class Signup {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  readonly form = inject(NonNullableFormBuilder).group({
    name: ['', Validators.required],
    business_name: [''],
    email: ['', [Validators.required, Validators.email]],
    password: ['', [Validators.required, Validators.minLength(10)]],
    password_confirmation: ['', Validators.required],
  });
  readonly busy = signal(false);
  readonly errors = signal<ApiErrors | null>(null);

  async submit(): Promise<void> {
    const value = this.form.getRawValue();
    if (this.form.invalid) {
      this.errors.set({ message: 'Please fill in all required fields.', fields: {} });
      return;
    }
    if (value.password !== value.password_confirmation) {
      this.errors.set({ message: 'The passwords do not match.', fields: {} });
      return;
    }
    this.busy.set(true);
    this.errors.set(null);
    try {
      await this.auth.signup({
        ...value,
        business_name: value.business_name || null,
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
      });
      await this.router.navigate(['/clients']);
    } catch (err) {
      this.errors.set(toApiErrors(err));
    } finally {
      this.busy.set(false);
    }
  }
}
