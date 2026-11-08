import { HttpClient } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { Coach } from './models';

export interface SignupInput {
  name: string;
  business_name: string | null;
  email: string;
  password: string;
  password_confirmation: string;
  timezone: string;
}

/**
 * Coach session. Uses Laravel Sanctum cookie auth: the API is on the same
 * origin (under /api), and Angular's built-in XSRF support sends the
 * X-XSRF-TOKEN header from the XSRF-TOKEN cookie.
 */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private loaded = false;

  readonly coach = signal<Coach | null>(null);

  /** Loads the current coach once per page load. Returns null when logged out. */
  async ensureLoaded(): Promise<Coach | null> {
    if (!this.loaded) {
      await this.refresh();
      this.loaded = true;
    }
    return this.coach();
  }

  async refresh(): Promise<void> {
    try {
      const res = await firstValueFrom(this.http.get<{ data: Coach }>('/api/me'));
      this.coach.set(res.data);
    } catch {
      this.coach.set(null);
    }
  }

  async login(email: string, password: string, remember: boolean): Promise<void> {
    await this.csrf();
    const res = await firstValueFrom(
      this.http.post<{ data: Coach }>('/api/login', { email, password, remember }),
    );
    this.setCoach(res.data);
  }

  async signup(input: SignupInput): Promise<void> {
    await this.csrf();
    const res = await firstValueFrom(this.http.post<{ data: Coach }>('/api/register', input));
    this.setCoach(res.data);
  }

  async logout(): Promise<void> {
    try {
      await firstValueFrom(this.http.post('/api/logout', {}));
    } finally {
      this.clear();
    }
  }

  async forgotPassword(email: string): Promise<string> {
    await this.csrf();
    const res = await firstValueFrom(
      this.http.post<{ message: string }>('/api/forgot-password', { email }),
    );
    return res.message;
  }

  async resetPassword(input: {
    token: string;
    email: string;
    password: string;
    password_confirmation: string;
  }): Promise<void> {
    await this.csrf();
    await firstValueFrom(this.http.post('/api/reset-password', input));
  }

  setCoach(coach: Coach): void {
    this.coach.set(coach);
    this.loaded = true;
  }

  /** Called when the API says the session is gone (401/419). */
  clear(): void {
    this.coach.set(null);
    this.loaded = true;
  }

  private csrf(): Promise<unknown> {
    return firstValueFrom(this.http.get('/sanctum/csrf-cookie'));
  }
}
