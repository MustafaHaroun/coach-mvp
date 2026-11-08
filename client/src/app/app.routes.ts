import { Routes } from '@angular/router';

/*
 * Client pages are opened from personal links: /c/l/<token>.
 * Phase 3 adds nutrition totals and phase 4 "My plan" to the same link page.
 */
export const routes: Routes = [
  {
    path: 'l/:token',
    loadComponent: () => import('./pages/link-page').then((m) => m.LinkPage),
  },
  {
    path: 'l/:token/delete-my-data',
    loadComponent: () => import('./pages/delete-request').then((m) => m.DeleteRequest),
  },
  {
    path: '**',
    loadComponent: () => import('./pages/invalid-link').then((m) => m.InvalidLink),
  },
];
