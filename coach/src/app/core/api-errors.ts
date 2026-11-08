import { HttpErrorResponse } from '@angular/common/http';

export interface ApiErrors {
  message: string;
  fields: Record<string, string>;
}

/** Turns a Laravel error response (422 validation, 429, 5xx...) into something a form can show. */
export function toApiErrors(err: unknown): ApiErrors {
  if (!(err instanceof HttpErrorResponse)) {
    return { message: 'Something went wrong. Please try again.', fields: {} };
  }

  if (err.status === 0) {
    return { message: 'Cannot reach the server. Check your connection.', fields: {} };
  }

  if (err.status === 429) {
    return { message: 'Too many attempts. Please wait a minute and try again.', fields: {} };
  }

  const fields: Record<string, string> = {};
  const errors = err.error?.errors as Record<string, string[]> | undefined;
  for (const [key, messages] of Object.entries(errors ?? {})) {
    fields[key] = messages[0];
  }

  const message =
    err.status === 422
      ? Object.keys(fields).length
        ? 'Please fix the highlighted fields.'
        : (err.error?.message ?? 'Please check your input.')
      : (err.error?.message ?? 'Something went wrong. Please try again.');

  return { message, fields };
}
