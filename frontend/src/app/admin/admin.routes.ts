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
      { path: 'usuarios', canActivate: [roleGuard('owner')], loadComponent: () => import('./pages/staff-users.page').then((m) => m.StaffUsersPage), title: 'Usuarios' },
      { path: 'service', canActivate: [roleGuard('owner')], loadComponent: () => import('./pages/service-centers.page').then((m) => m.ServiceCentersPage), title: 'Service técnicos' },
      { path: 'configuracion', canActivate: [roleGuard('owner')], loadComponent: () => import('./pages/settings.page').then((m) => m.SettingsPage), title: 'Configuración' },
    ],
  },
];
