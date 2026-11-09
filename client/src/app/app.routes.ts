import { Routes } from '@angular/router';

/*
 * Client pages are opened from personal links: /c/h/<token> (personal page).
 */
export const routes: Routes = [
  // The client's personal page (every email links here) and the forms opened from it.
  {
    path: 'h/:token',
    loadComponent: () => import('./pages/home-page').then((m) => m.HomePage),
  },
  {
    path: 'h/:token/:view',
    loadComponent: () => import('./pages/home-page').then((m) => m.HomePage),
  },
  // Older single-purpose links (intake / check-in) sent before the personal page.
  {
    path: 'l/:token',
    loadComponent: () => import('./pages/link-page').then((m) => m.LinkPage),
  },
  {
    path: 'l/:token/delete-my-data',
    loadComponent: () => import('./pages/delete-request').then((m) => m.DeleteRequest),
  },
  {
    path: 'privacy',
    loadComponent: () => import('./pages/privacy').then((m) => m.Privacy),
  },
  {
    path: '**',
    loadComponent: () => import('./pages/invalid-link').then((m) => m.InvalidLink),
  },
];
