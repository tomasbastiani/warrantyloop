import { Routes } from '@angular/router';
import { buyerGuard } from '../core/guards';

export const BUYER_ROUTES: Routes = [
  {
    path: '',
    loadComponent: () => import('./buyer-shell.component').then((m) => m.BuyerShellComponent),
    children: [
      { path: '', pathMatch: 'full', loadComponent: () => import('./pages/start.page').then((m) => m.StartPage) },
      { path: 'b/:brandSlug', loadComponent: () => import('./pages/brand-landing.page').then((m) => m.BrandLandingPage) },
      { path: 'ingresar', loadComponent: () => import('./pages/login.page').then((m) => m.BuyerLoginPage) },
      { path: 'perfil', canActivate: [buyerGuard], loadComponent: () => import('./pages/profile.page').then((m) => m.ProfilePage) },
      { path: '**', loadComponent: () => import('./pages/not-found.page').then((m) => m.NotFoundPage) },
    ],
  },
];
