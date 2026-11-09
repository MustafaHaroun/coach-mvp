import { Routes } from '@angular/router';
import { authGuard, guestGuard } from './core/auth.guards';

export const routes: Routes = [
  // "/" goes to the dashboard; authGuard sends logged-out visitors on to /login.
  { path: '', pathMatch: 'full', redirectTo: 'home' },
  // Public pages, no login needed.
  {
    path: '',
    loadComponent: () => import('./legal/legal-layout').then((m) => m.LegalLayout),
    children: [
      { path: 'privacy', loadComponent: () => import('./legal/privacy').then((m) => m.Privacy) },
      { path: 'terms', loadComponent: () => import('./legal/terms').then((m) => m.Terms) },
    ],
  },
  {
    path: '',
    canActivate: [guestGuard],
    loadComponent: () => import('./auth/auth-layout').then((m) => m.AuthLayout),
    children: [
      { path: 'login', loadComponent: () => import('./auth/login').then((m) => m.Login) },
      { path: 'signup', loadComponent: () => import('./auth/signup').then((m) => m.Signup) },
      {
        path: 'forgot-password',
        loadComponent: () => import('./auth/forgot-password').then((m) => m.ForgotPassword),
      },
      {
        path: 'reset-password/:token',
        loadComponent: () => import('./auth/reset-password').then((m) => m.ResetPassword),
      },
    ],
  },
  {
    path: '',
    canActivate: [authGuard],
    loadComponent: () => import('./layout/shell').then((m) => m.Shell),
    children: [
      {
        path: 'clients',
        loadComponent: () => import('./clients/client-list').then((m) => m.ClientList),
      },
      {
        path: 'clients/new',
        loadComponent: () => import('./clients/client-form').then((m) => m.ClientForm),
      },
      {
        path: 'clients/:id',
        loadComponent: () => import('./clients/client-detail').then((m) => m.ClientDetail),
      },
      {
        path: 'clients/:id/edit',
        loadComponent: () => import('./clients/client-form').then((m) => m.ClientForm),
      },
      {
        path: 'home',
        loadComponent: () => import('./home/attention').then((m) => m.Attention),
      },
      {
        path: 'inbox',
        loadComponent: () => import('./inbox/inbox').then((m) => m.Inbox),
      },
      {
        path: 'check-ins/:id',
        loadComponent: () => import('./inbox/check-in-detail').then((m) => m.CheckInDetail),
      },
      {
        path: 'billing',
        loadComponent: () => import('./billing/billing').then((m) => m.Billing),
      },
      {
        path: 'messages',
        loadComponent: () => import('./messages/messages').then((m) => m.Messages),
      },
      {
        path: 'settings/check-in-form',
        loadComponent: () => import('./settings/check-in-form-editor').then((m) => m.CheckInFormEditor),
      },
      {
        path: 'settings',
        loadComponent: () => import('./settings/settings').then((m) => m.Settings),
      },
    ],
  },
  { path: '**', redirectTo: 'home' },
];
