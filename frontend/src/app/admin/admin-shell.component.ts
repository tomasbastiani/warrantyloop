import { BreakpointObserver } from '@angular/cdk/layout';
import { Component, computed, inject } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatListModule } from '@angular/material/list';
import { MatMenuModule } from '@angular/material/menu';
import { MatSidenavModule } from '@angular/material/sidenav';
import { MatToolbarModule } from '@angular/material/toolbar';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { map } from 'rxjs';
import { StaffRole } from '../core/models';
import { StaffAuthService } from '../core/staff-auth.service';

interface NavItem {
  path: string;
  label: string;
  icon: string;
  roles: StaffRole[];
}

const NAV: NavItem[] = [
  { path: '/admin/dashboard', label: 'Dashboard', icon: 'insights', roles: ['owner', 'support'] },
  { path: '/admin/revision', label: 'Cola de revisión', icon: 'fact_check', roles: ['owner', 'support'] },
  { path: '/admin/garantias', label: 'Garantías', icon: 'verified', roles: ['owner', 'support'] },
  { path: '/admin/compradores', label: 'Compradores', icon: 'people', roles: ['owner', 'support'] },
  { path: '/admin/reclamos', label: 'Reclamos', icon: 'build', roles: ['owner', 'support', 'technician'] },
  { path: '/admin/recalls', label: 'Recalls', icon: 'campaign', roles: ['owner', 'support'] },
  { path: '/admin/modelos', label: 'Modelos y series', icon: 'inventory_2', roles: ['owner'] },
  { path: '/admin/service', label: 'Service técnicos', icon: 'store', roles: ['owner'] },
  { path: '/admin/usuarios', label: 'Usuarios', icon: 'manage_accounts', roles: ['owner'] },
  { path: '/admin/recompensas', label: 'Recompensas', icon: 'redeem', roles: ['owner'] },
  { path: '/admin/configuracion', label: 'Configuración', icon: 'settings', roles: ['owner'] },
];

const ROLE_LABEL: Record<StaffRole, string> = { owner: 'Owner', support: 'Atención', technician: 'Service técnico' };

@Component({
  selector: 'app-admin-shell',
  standalone: true,
  imports: [RouterOutlet, RouterLink, RouterLinkActive, MatSidenavModule, MatToolbarModule, MatListModule, MatIconModule, MatButtonModule, MatMenuModule],
  template: `
    <mat-sidenav-container class="shell">
      <mat-sidenav #nav [mode]="isMobile() ? 'over' : 'side'" [opened]="!isMobile()" class="nav">
        <div class="brand">
          <span class="dot" [style.background]="auth.brand()?.primary_color"></span>
          <span>{{ auth.brand()?.name }}</span>
        </div>
        <mat-nav-list>
          @for (item of items(); track item.path) {
            <a mat-list-item [routerLink]="item.path" routerLinkActive="active" (click)="isMobile() && nav.close()">
              <mat-icon matListItemIcon>{{ item.icon }}</mat-icon>
              <span matListItemTitle>{{ item.label }}</span>
            </a>
          }
        </mat-nav-list>
      </mat-sidenav>
      <mat-sidenav-content>
        <mat-toolbar class="top">
          @if (isMobile()) {
            <button mat-icon-button (click)="nav.toggle()" aria-label="Menú"><mat-icon>menu</mat-icon></button>
          }
          <span class="title">WarrantyLoop · Panel</span>
          <span class="spacer"></span>
          <button mat-button [matMenuTriggerFor]="menu">
            <mat-icon>account_circle</mat-icon> {{ auth.user()?.name }}
          </button>
          <mat-menu #menu="matMenu">
            <div class="menu-info">
              <div>{{ auth.user()?.email }}</div>
              <div class="muted small">{{ roleLabel() }}@if (auth.user()?.service_center) { · {{ auth.user()?.service_center?.name }} }</div>
            </div>
            <button mat-menu-item (click)="auth.logout()"><mat-icon>logout</mat-icon>Cerrar sesión</button>
          </mat-menu>
        </mat-toolbar>
        <router-outlet />
      </mat-sidenav-content>
    </mat-sidenav-container>
  `,
  styles: [`
    .shell { height: 100vh; }
    .nav { width: 248px; border-right: 1px solid var(--wl-border); }
    .brand { display: flex; align-items: center; gap: 10px; padding: 18px 16px; font-weight: 500; border-bottom: 1px solid var(--wl-border); }
    .dot { width: 14px; height: 14px; border-radius: 50%; display: inline-block; }
    .top { background: #fff; border-bottom: 1px solid var(--wl-border); position: sticky; top: 0; z-index: 5; }
    .title { font-size: 16px; }
    .active { background: #fff7ed; }
    .menu-info { padding: 8px 16px 12px; font-size: 14px; }
  `],
})
export class AdminShellComponent {
  auth = inject(StaffAuthService);
  private bp = inject(BreakpointObserver);
  isMobile = toSignal(this.bp.observe('(max-width: 900px)').pipe(map((r) => r.matches)), { initialValue: false });
  items = computed(() => {
    const role = this.auth.user()?.role;
    return NAV.filter((i) => role && i.roles.includes(role));
  });
  roleLabel = computed(() => {
    const role = this.auth.user()?.role;
    return role ? ROLE_LABEL[role] : '';
  });

  constructor() {
    this.auth.refresh();
  }
}
