import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from './auth.service';

// Note: inject() only works before the first `await`, so both services are
// injected up front.

/** Only for logged-in coaches. */
export const authGuard: CanActivateFn = async () => {
  const auth = inject(AuthService);
  const router = inject(Router);

  const coach = await auth.ensureLoaded();
  return coach ? true : router.createUrlTree(['/login']);
};

/** Login/signup pages: send logged-in coaches to the dashboard. */
export const guestGuard: CanActivateFn = async () => {
  const auth = inject(AuthService);
  const router = inject(Router);

  const coach = await auth.ensureLoaded();
  return coach ? router.createUrlTree(['/clients']) : true;
};
