import { Routes } from '@angular/router';

/*
 * Client pages are opened from personal links (/c/<purpose>/<token>).
 * Phase 2 adds intake and check-in; phase 3 nutrition; phase 4 "My plan".
 */
export const routes: Routes = [
  {
    path: '**',
    loadComponent: () => import('./pages/invalid-link').then((m) => m.InvalidLink),
  },
];
