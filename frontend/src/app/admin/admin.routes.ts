import { Routes } from '@angular/router';
import { roleGuard, staffGuard } from '../core/guards';

export const ADMIN_ROUTES: Routes = [
  { path: 'login', loadComponent: () => import('./pages/login.page').then((m) => m.AdminLoginPage), title: 'Ingresar · Panel' },
  {
    path: '',
    canActivate: [staffGuard],
    loadComponent: () => import('./admin-shell.component').then((m) => m.AdminShellComponent),
    children: [
      { path: '', pathMatch: 'full', loadComponent: () => import('./pages/home.page').then((m) => m.AdminHomePage) },
      { path: 'dashboard', canActivate: [roleGuard('owner', 'support')], loadComponent: () => import('./pages/dashboard.page').then((m) => m.DashboardPage), title: 'Dashboard' },
      { path: 'compradores', canActivate: [roleGuard('owner', 'support')], loadComponent: () => import('./pages/buyers.page').then((m) => m.BuyersPage), title: 'Compradores' },
      { path: 'compradores/:id', canActivate: [roleGuard('owner', 'support')], loadComponent: () => import('./pages/buyer-detail.page').then((m) => m.BuyerDetailPage), title: 'Comprador' },
      { path: 'revision', canActivate: [roleGuard('owner', 'support')], loadComponent: () => import('./pages/review-queue.page').then((m) => m.ReviewQueuePage), title: 'Cola de revisión' },
      { path: 'garantias', canActivate: [roleGuard('owner', 'support')], loadComponent: () => import('./pages/warranties.page').then((m) => m.AdminWarrantiesPage), title: 'Garantías' },
      { path: 'garantias/:id', canActivate: [roleGuard('owner', 'support')], loadComponent: () => import('./pages/warranty-detail.page').then((m) => m.AdminWarrantyDetailPage), title: 'Garantía' },
      { path: 'reclamos', loadComponent: () => import('./pages/claims.page').then((m) => m.AdminClaimsPage), title: 'Reclamos' },
      { path: 'reclamos/:id', loadComponent: () => import('./pages/claim-detail.page').then((m) => m.AdminClaimDetailPage), title: 'Reclamo' },
      { path: 'recalls', canActivate: [roleGuard('owner', 'support')], loadComponent: () => import('./pages/recalls.page').then((m) => m.RecallsPage), title: 'Recalls' },
      { path: 'recalls/:id', canActivate: [roleGuard('owner', 'support')], loadComponent: () => import('./pages/recall-edit.page').then((m) => m.RecallEditPage), title: 'Recall' },
      { path: 'modelos', canActivate: [roleGuard('owner')], loadComponent: () => import('./pages/models.page').then((m) => m.ModelsPage), title: 'Modelos' },
      { path: 'modelos/importaciones', canActivate: [roleGuard('owner')], loadComponent: () => import('./pages/serial-imports.page').then((m) => m.SerialImportsPage), title: 'Importar series' },
      { path: 'modelos/:id', canActivate: [roleGuard('owner')], loadComponent: () => import('./pages/model-edit.page').then((m) => m.ModelEditPage), title: 'Modelo' },
      { path: 'usuarios', canActivate: [roleGuard('owner')], loadComponent: () => import('./pages/staff-users.page').then((m) => m.StaffUsersPage), title: 'Usuarios' },
      { path: 'service', canActivate: [roleGuard('owner')], loadComponent: () => import('./pages/service-centers.page').then((m) => m.ServiceCentersPage), title: 'Service técnicos' },
      { path: 'recompensas', canActivate: [roleGuard('owner')], loadComponent: () => import('./pages/rewards.page').then((m) => m.RewardsPage), title: 'Recompensas' },
      { path: 'configuracion', canActivate: [roleGuard('owner')], loadComponent: () => import('./pages/settings.page').then((m) => m.SettingsPage), title: 'Configuración' },
    ],
  },
];
