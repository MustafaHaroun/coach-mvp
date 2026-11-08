import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom, map } from 'rxjs';

export type Purpose = 'intake' | 'check_in';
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

export interface LinkInfo {
  purpose: Purpose;
  coach_name: string;
  client_first_name: string;
  unit_system: Units;
  deletion_requested: boolean;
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

/** Calls the public, token-based API. The token in the URL is the only credential. */
@Injectable({ providedIn: 'root' })
export class LinkService {
  private readonly http = inject(HttpClient);

  private base(token: string): string {
    return `/api/public/links/${encodeURIComponent(token)}`;
  }

  get(token: string): Promise<LinkInfo> {
    return firstValueFrom(this.http.get<{ data: LinkInfo }>(this.base(token)).pipe(map((r) => r.data)));
  }

  submitIntake(token: string, body: unknown): Promise<unknown> {
    return firstValueFrom(this.http.post(`${this.base(token)}/intake`, body));
  }

  uploadPhoto(token: string, pose: string, photo: Blob): Promise<unknown> {
    const form = new FormData();
    form.append('pose', pose);
    form.append('photo', photo, `${pose}.jpg`);
    return firstValueFrom(this.http.post(`${this.base(token)}/check-in/photos`, form));
  }

  submitCheckIn(token: string, body: unknown): Promise<unknown> {
    return firstValueFrom(this.http.post(`${this.base(token)}/check-in`, body));
  }

  requestDeletion(token: string): Promise<unknown> {
    return firstValueFrom(this.http.post(`${this.base(token)}/deletion-request`, {}));
  }
}

/** A short, friendly message for any failed request. */
export function errorMessage(err: unknown): string {
  if (err instanceof HttpErrorResponse) {
    if (err.status === 0) return 'No connection. Your answers are saved on this phone. Try again when you are back online.';
    if (err.status === 404) return 'This link is no longer valid. Please ask your coach for a new one.';
    if (err.status === 409) return 'This has already been sent.';
    if (err.status === 413) return 'This photo is too large.';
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
