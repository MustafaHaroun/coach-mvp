import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable, firstValueFrom, map } from 'rxjs';

export type Purpose = 'home' | 'intake' | 'check_in';
export type Units = 'metric' | 'imperial';

/** One field of the check-in form, as the coach set it up. */
export interface FormField {
  id: string;
  type:
    | 'weight'
    | 'adherence'
    | 'measurement'
    | 'photos'
    | 'notes'
    | 'number'
    | 'scale'
    | 'yes_no'
    | 'choice'
    | 'short_text'
    | 'long_text';
  label: string;
  help?: string | null;
  required: boolean;
  unit?: string;
  options?: string[];
  poses?: { key: string; label: string; enabled: boolean }[];
}

/** One item on the client's to-do list. */
export interface Task {
  key: string;
  kind: 'intake' | 'check_in';
  title: string;
  description: string;
  status: 'todo' | 'done';
  due_date?: string;
  done_at?: string;
}

export interface Macros {
  calories: number;
  protein_g: number | null;
  carbs_g: number | null;
  fat_g: number | null;
}

export interface NutritionDay extends Partial<Macros> {
  date: string;
  logged: boolean;
  editable: boolean;
}

/** One Monday-to-Sunday week of logged nutrition. */
export interface NutritionWeek {
  week_start: string;
  mode: 'day' | 'week';
  days: NutritionDay[];
  weekly: Macros | null;
  weekly_editable: boolean;
  days_logged: number;
  average: (Omit<Macros, 'calories'> & { calories: number | null }) | null;
}

export interface Plan {
  goal: 'lose_fat' | 'maintain' | 'build_muscle';
  /** The latest progress report the coach shared, if any. */
  report: { period_from: string; period_to: string } | null;
  target: (Macros & { since: string }) | null;
}

export interface LinkInfo {
  purpose: Purpose;
  coach_name: string;
  client_first_name: string;
  unit_system: Units;
  deletion_requested: boolean;
  /** The coach's account is paused: the page is temporarily unavailable (deleting data still works). */
  unavailable?: boolean;
  /** Same for every link of this client: drafts are saved under it. */
  client_key?: string;
  /** Personal page only. */
  tasks?: Task[];
  next_check_in?: string | null;
  plan?: Plan;
  nutrition?: NutritionWeek;
  intake?: {
    goal: string;
    consent: { version: string; paragraphs: string[] };
  };
  check_in?: {
    due_date: string;
    is_open: boolean;
    photos: string[];
    fields: FormField[];
  };
}

/** The coach asked for an email code on new devices, and this device isn't confirmed yet. */
export class VerificationRequired extends Error {
  constructor(
    readonly emailHint: string,
    readonly coachName: string,
  ) {
    super('verification_required');
  }
}

const DEVICE_TOKENS_KEY = 'device-tokens';

/**
 * Calls the public, token-based API. The token in the URL is the credential.
 *
 * When the coach requires device confirmation, the page link also needs a
 * device token (sent as X-Device-Token). Device tokens are kept in this
 * browser per client ("scope", an opaque id the API gives us), so a shared
 * tablet can hold several.
 */
@Injectable({ providedIn: 'root' })
export class LinkService {
  private readonly http = inject(HttpClient);
  private deviceToken: string | null = null;

  private base(token: string): string {
    return `/api/public/links/${encodeURIComponent(token)}`;
  }

  async get(token: string): Promise<LinkInfo> {
    return this.call(() => this.http.get<{ data: LinkInfo }>(this.base(token), this.options()).pipe(map((r) => r.data)));
  }

  submitIntake(token: string, body: unknown): Promise<unknown> {
    return this.call(() => this.http.post(`${this.base(token)}/intake`, body, this.options()));
  }

  uploadPhoto(token: string, pose: string, photo: Blob): Promise<unknown> {
    const form = new FormData();
    form.append('pose', pose);
    form.append('photo', photo, `${pose}.jpg`);
    return this.call(() => this.http.post(`${this.base(token)}/check-in/photos`, form, this.options()));
  }

  submitCheckIn(token: string, body: unknown): Promise<unknown> {
    return this.call(() => this.http.post(`${this.base(token)}/check-in`, body, this.options()));
  }

  requestDeletion(token: string): Promise<unknown> {
    return this.call(() => this.http.post(`${this.base(token)}/deletion-request`, {}, this.options()));
  }

  nutritionWeek(token: string, weekStart: string): Promise<NutritionWeek> {
    return this.call(() =>
      this.http
        .get<{ data: NutritionWeek }>(`${this.base(token)}/nutrition`, { ...this.options(), params: { week: weekStart } })
        .pipe(map((r) => r.data)),
    );
  }

  /** Saves a day's totals or a weekly average; returns the updated week. */
  saveNutrition(token: string, body: { kind: 'day' | 'week'; date: string } & Partial<Macros>): Promise<NutritionWeek> {
    return this.call(() =>
      this.http.post<{ data: NutritionWeek }>(`${this.base(token)}/nutrition`, body, this.options()).pipe(map((r) => r.data)),
    );
  }

  deleteNutrition(token: string, kind: 'day' | 'week', date: string): Promise<NutritionWeek> {
    return this.call(() =>
      this.http
        .delete<{ data: NutritionWeek }>(`${this.base(token)}/nutrition`, { ...this.options(), body: { kind, date } })
        .pipe(map((r) => r.data)),
    );
  }

  /** A short-lived download link for the latest shared report. */
  reportUrl(token: string): Promise<string> {
    return this.call(() =>
      this.http.get<{ data: { url: string } }>(`${this.base(token)}/report`, this.options()).pipe(map((r) => r.data.url)),
    );
  }

  /** Emails the client a 6-digit code. Returns the message to show ("We sent a code to j•••@…"). */
  async sendDeviceCode(token: string): Promise<string> {
    const res = await firstValueFrom(this.http.post<{ message: string }>(`${this.base(token)}/device-code`, {}));
    return res.message;
  }

  /** Confirms this device with the emailed code and remembers it. */
  async verifyDevice(token: string, code: string): Promise<void> {
    const res = await firstValueFrom(
      this.http.post<{ data: { device_token: string; device_scope: string } }>(`${this.base(token)}/verify-device`, { code }),
    );
    this.deviceToken = res.data.device_token;
    this.storeDeviceToken(res.data.device_scope, res.data.device_token);
  }

  private options() {
    return this.deviceToken ? { headers: { 'X-Device-Token': this.deviceToken } } : {};
  }

  /**
   * Runs a request. If the API says this device needs confirming, retries once
   * with a device token this browser already has for that client; otherwise
   * throws VerificationRequired so the page can ask for the emailed code.
   */
  private async call<T>(request: () => Observable<T>): Promise<T> {
    try {
      return await firstValueFrom(request());
    } catch (err) {
      const body = err instanceof HttpErrorResponse && err.status === 403 ? err.error : null;
      if (!body?.verification_required) throw err;

      const stored = this.storedDeviceTokens()[body.device_scope];
      if (stored && stored !== this.deviceToken) {
        this.deviceToken = stored;
        return this.call(request);
      }
      throw new VerificationRequired(body.email_hint, body.coach_name);
    }
  }

  private storedDeviceTokens(): Record<string, string> {
    try {
      return JSON.parse(localStorage.getItem(DEVICE_TOKENS_KEY) ?? '{}');
    } catch {
      return {};
    }
  }

  private storeDeviceToken(scope: string, token: string): void {
    try {
      localStorage.setItem(DEVICE_TOKENS_KEY, JSON.stringify({ ...this.storedDeviceTokens(), [scope]: token }));
    } catch {
      // Storage blocked (private mode): the client will be asked for a code again next time.
    }
  }
}

/** A short, friendly message for any failed request. */
export function errorMessage(err: unknown): string {
  if (err instanceof HttpErrorResponse) {
    if (err.status === 0) return 'No connection. Your answers are saved on this phone. Try again when you are back online.';
    if (err.status === 404) return 'This link is no longer valid. Please ask your coach for a new one.';
    if (err.status === 409) return 'This has already been sent.';
    if (err.status === 413) return 'This photo is too large.';
    if (err.status === 423) return 'This page is temporarily unavailable. Please contact your coach.';
    if (err.status === 429) return 'Too many tries. Please wait a minute and try again.';
    if (err.status === 422) {
      const errors = err.error?.errors as Record<string, string[]> | undefined;
      const first = errors ? Object.values(errors)[0]?.[0] : undefined;
      return first ?? 'Please check your answers.';
    }
  }
  return 'Something went wrong. Please try again.';
}

export function fieldErrors(err: unknown): Record<string, string> {
  const out: Record<string, string> = {};
  if (err instanceof HttpErrorResponse && err.status === 422) {
    for (const [key, messages] of Object.entries((err.error?.errors ?? {}) as Record<string, string[]>)) {
      out[key] = messages[0];
    }
  }
  return out;
}
