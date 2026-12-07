import { Routes } from '@angular/router';
import { buyerGuard } from '../core/guards';

export const BUYER_ROUTES: Routes = [
  {
    path: '',
    loadComponent: () => import('./buyer-shell.component').then((m) => m.BuyerShellComponent),
    children: [
      { path: '', pathMatch: 'full', loadComponent: () => import('./pages/start.page').then((m) => m.StartPage) },
      { path: 'b/:brandSlug', loadComponent: () => import('./pages/brand-landing.page').then((m) => m.BrandLandingPage) },
      { path: 'm/:modelToken', loadComponent: () => import('./pages/qr-landing.page').then((m) => m.QrLandingPage) },
      { path: 'u/:unitToken', loadComponent: () => import('./pages/qr-landing.page').then((m) => m.QrLandingPage) },
      { path: 'registrar', canActivate: [buyerGuard], loadComponent: () => import('./pages/register.page').then((m) => m.RegisterPage) },
      { path: 'garantias', canActivate: [buyerGuard], loadComponent: () => import('./pages/warranties.page').then((m) => m.WarrantiesPage) },
      { path: 'garantias/:id', canActivate: [buyerGuard], loadComponent: () => import('./pages/warranty-detail.page').then((m) => m.WarrantyDetailPage) },
      { path: 'reclamos', canActivate: [buyerGuard], loadComponent: () => import('./pages/claims.page').then((m) => m.ClaimsPage) },
      { path: 'reclamos/nuevo', canActivate: [buyerGuard], loadComponent: () => import('./pages/claim-new.page').then((m) => m.ClaimNewPage) },
      { path: 'reclamos/:id', canActivate: [buyerGuard], loadComponent: () => import('./pages/claim-detail.page').then((m) => m.ClaimDetailPage) },
      { path: 'bandeja', canActivate: [buyerGuard], loadComponent: () => import('./pages/inbox.page').then((m) => m.InboxPage) },
      { path: 'puntos', canActivate: [buyerGuard], loadComponent: () => import('./pages/points.page').then((m) => m.PointsPage) },
      { path: 'ingresar', loadComponent: () => import('./pages/login.page').then((m) => m.BuyerLoginPage) },
      { path: 'perfil', canActivate: [buyerGuard], loadComponent: () => import('./pages/profile.page').then((m) => m.ProfilePage) },
      { path: '**', loadComponent: () => import('./pages/not-found.page').then((m) => m.NotFoundPage) },
    ],
  },
];
