import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { Router } from '@angular/router';
import { catchError, throwError } from 'rxjs';
import { AuthService } from './auth.service';

/**
 * - Asks Laravel for JSON responses (errors included).
 * - If the session has expired (401, or 419 CSRF mismatch), goes back to the login page.
 */
export const apiInterceptor: HttpInterceptorFn = (req, next) => {
  const auth = inject(AuthService);
  const router = inject(Router);

  const request = req.clone({
    setHeaders: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  });

  return next(request).pipe(
    catchError((err: unknown) => {
      const sessionGone =
        err instanceof HttpErrorResponse &&
        (err.status === 401 || err.status === 419) &&
        req.url !== '/api/me';

      if (sessionGone) {
        auth.clear();
        router.navigate(['/login']);
      }
      return throwError(() => err);
    }),
  );
};
