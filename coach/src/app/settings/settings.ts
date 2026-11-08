import { HttpClient } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { NonNullableFormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { firstValueFrom } from 'rxjs';
import { ApiErrors, toApiErrors } from '../core/api-errors';
import { AuthService } from '../core/auth.service';
import { Coach, TIME_ZONES, UnitSystem } from '../core/models';
import { CoachingSettingsForm } from './coaching-settings';

@Component({
  selector: 'app-settings',
  imports: [ReactiveFormsModule, CoachingSettingsForm, RouterLink],
  template: `
    <h1>Settings</h1>

    <form class="card section" [formGroup]="profile" (ngSubmit)="saveProfile()" novalidate>
      <h2>Profile</h2>
      @if (profileErrors()?.message; as message) {
        <p class="alert alert--error" role="alert">{{ message }}</p>
      }
      @if (profileSaved()) {
        <p class="alert alert--success" role="status">Profile saved.</p>
      }
      <div class="grid-2">
        <label class="field">
          <span>Your name</span>
          <input formControlName="name" autocomplete="name" />
          @if (profileErrors()?.fields?.['name']; as e) { <small class="field__error">{{ e }}</small> }
        </label>
        <label class="field">
          <span>Business name</span>
          <input formControlName="business_name" autocomplete="organization" />
          <small class="muted">Shown to your clients in emails and on their pages.</small>
        </label>
        <label class="field">
          <span>Email</span>
          <input type="email" formControlName="email" autocomplete="email" />
          @if (profileErrors()?.fields?.['email']; as e) { <small class="field__error">{{ e }}</small> }
        </label>
        <label class="field">
          <span>Time zone</span>
          <select formControlName="timezone">
            @for (tz of timeZones; track tz) {
              <option [value]="tz">{{ tz }}</option>
            }
          </select>
        </label>
        <label class="field">
          <span>Units</span>
          <select formControlName="unit_system">
            <option value="metric">Metric (kg, cm)</option>
            <option value="imperial">Imperial (lb, in)</option>
          </select>
        </label>
      </div>
      <button class="btn btn--primary" type="submit" [disabled]="busy()">Save profile</button>
    </form>

 <section class="card section link-card">
      <div>
        <h2>Check-in form</h2>
        <p class="muted">Choose the questions clients answer each week: switch fields on or off, reorder them, or add your own.</p>
      </div>
      <a class="btn" routerLink="/settings/check-in-form">Edit check-in form</a>
    </section>

    <app-coaching-settings />

    <form class="card section" [formGroup]="password" (ngSubmit)="savePassword()" novalidate>
      <h2>Change password</h2>
      @if (passwordErrors()?.message; as message) {
        <p class="alert alert--error" role="alert">{{ message }}</p>
      }
      @if (passwordSaved()) {
        <p class="alert alert--success" role="status">Password changed.</p>
      }
      <div class="grid-2">
        <label class="field">
          <span>Current password</span>
          <input type="password" formControlName="current_password" autocomplete="current-password" />
          @if (passwordErrors()?.fields?.['current_password']; as e) { <small class="field__error">{{ e }}</small> }
        </label>
        <span></span>
        <label class="field">
          <span>New password <em>(at least 10 characters)</em></span>
          <input type="password" formControlName="password" autocomplete="new-password" />
          @if (passwordErrors()?.fields?.['password']; as e) { <small class="field__error">{{ e }}</small> }
        </label>
        <label class="field">
          <span>Repeat new password</span>
          <input type="password" formControlName="password_confirmation" autocomplete="new-password" />
        </label>
      </div>
      <button class="btn btn--primary" type="submit" [disabled]="busy()">Change password</button>
    </form>
  `,
  styles: `
    .section {
      padding: 24px;
      margin-bottom: 24px;
      max-width: 760px;
    }
    .link-card {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      flex-wrap: wrap;
    }
    .link-card p {
      margin: 0;
    }
  `,
})
export class Settings implements OnInit {
  private readonly http = inject(HttpClient);
  private readonly auth = inject(AuthService);
  private readonly fb = inject(NonNullableFormBuilder);

  readonly timeZones = TIME_ZONES;

  readonly profile = this.fb.group({
    name: ['', Validators.required],
    business_name: [''],
    email: ['', [Validators.required, Validators.email]],
    timezone: ['UTC', Validators.required],
    unit_system: ['metric' as UnitSystem, Validators.required],
  });

  readonly password = this.fb.group({
    current_password: ['', Validators.required],
    password: ['', [Validators.required, Validators.minLength(10)]],
    password_confirmation: ['', Validators.required],
  });

  readonly busy = signal(false);
  readonly profileSaved = signal(false);
  readonly passwordSaved = signal(false);
  readonly profileErrors = signal<ApiErrors | null>(null);
  readonly passwordErrors = signal<ApiErrors | null>(null);

  ngOnInit(): void {
    const coach = this.auth.coach();
    if (coach) {
      this.profile.setValue({
        name: coach.name,
        business_name: coach.business_name ?? '',
        email: coach.email,
        timezone: coach.timezone,
        unit_system: coach.unit_system,
      });
    }
  }

  async saveProfile(): Promise<void> {
    this.profileSaved.set(false);
    this.profileErrors.set(null);
    this.busy.set(true);
    try {
      const v = this.profile.getRawValue();
      const res = await firstValueFrom(
        this.http.put<{ data: Coach }>('/api/me', { ...v, business_name: v.business_name || null }),
      );
      this.auth.setCoach(res.data);
      this.profileSaved.set(true);
    } catch (err) {
      this.profileErrors.set(toApiErrors(err));
    } finally {
      this.busy.set(false);
    }
  }

  async savePassword(): Promise<void> {
    this.passwordSaved.set(false);
    this.passwordErrors.set(null);
    const v = this.password.getRawValue();
    if (v.password !== v.password_confirmation) {
      this.passwordErrors.set({ message: 'The new passwords do not match.', fields: {} });
      return;
    }
    this.busy.set(true);
    try {
      await firstValueFrom(this.http.put('/api/me/password', v));
      this.password.reset();
      this.passwordSaved.set(true);
    } catch (err) {
      this.passwordErrors.set(toApiErrors(err));
    } finally {
      this.busy.set(false);
    }
  }
}
