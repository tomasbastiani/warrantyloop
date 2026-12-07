import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatToolbarModule } from '@angular/material/toolbar';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { BuyerAuthService } from '../core/buyer-auth.service';
import { BrandThemeService } from './brand-theme.service';
import { SafetyBannerComponent } from './safety-banner.component';

@Component({
  selector: 'app-buyer-shell',
  standalone: true,
  imports: [RouterOutlet, RouterLink, RouterLinkActive, MatToolbarModule, MatIconModule, MatButtonModule, SafetyBannerComponent],
  template: `
    <mat-toolbar class="top">
      <a [routerLink]="auth.isLoggedIn() ? '/garantias' : '/'" class="brand-link">
        @if (theme.brand()?.logo_url) {
          <img [src]="theme.brand()?.logo_url" [alt]="theme.brand()?.name" class="logo" />
        } @else {
          <span>{{ theme.brand()?.name ?? 'Garantías' }}</span>
        }
      </a>
      <span class="spacer"></span>
      @if (auth.isLoggedIn()) {
        <a mat-icon-button routerLink="/perfil" aria-label="Perfil"><mat-icon>account_circle</mat-icon></a>
      } @else {
        <a mat-button routerLink="/ingresar" class="on-brand">Ingresar</a>
      }
    </mat-toolbar>
    @if (auth.isLoggedIn()) { <app-safety-banner /> }
    <main class="content" [class.with-nav]="auth.isLoggedIn()">
      <router-outlet />
    </main>
    @if (auth.isLoggedIn()) {
      <nav class="bottom-nav" aria-label="Navegación principal">
        <a routerLink="/garantias" routerLinkActive="active"><mat-icon>verified</mat-icon><span>Garantías</span></a>
        <a routerLink="/reclamos" routerLinkActive="active"><mat-icon>build</mat-icon><span>Reclamos</span></a>
        <a routerLink="/bandeja" routerLinkActive="active"><mat-icon>inbox</mat-icon><span>Bandeja</span></a>
        <a routerLink="/puntos" routerLinkActive="active"><mat-icon>stars</mat-icon><span>Puntos</span></a>
        <a routerLink="/perfil" routerLinkActive="active"><mat-icon>person</mat-icon><span>Perfil</span></a>
      </nav>
    }
    @if (offline()) { <div class="offline-bar">Sin conexión: podés ver la app, pero para enviar formularios necesitás internet.</div> }
  `,
  styles: [`
    .top { background: var(--brand-color); color: #fff; position: sticky; top: 0; z-index: 10; }
    .brand-link { color: #fff; text-decoration: none; font-weight: 500; display: flex; align-items: center; }
    .logo { height: 36px; max-width: 180px; object-fit: contain; background: #fff; border-radius: 4px; padding: 2px 6px; }
    .on-brand { color: #fff !important; }
    .top a[mat-icon-button] { color: #fff; }
    .content { min-height: calc(100vh - 64px); }
    .content.with-nav { padding-bottom: 72px; }
    .bottom-nav { position: fixed; bottom: 0; left: 0; right: 0; height: 60px; display: flex; background: #fff; border-top: 1px solid var(--wl-border); z-index: 10; }
    .bottom-nav a { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; color: var(--wl-muted); text-decoration: none; font-size: 11px; gap: 2px; }
    .bottom-nav a.active { color: var(--brand-color); }
  `],
})
export class BuyerShellComponent implements OnInit, OnDestroy {
  auth = inject(BuyerAuthService);
  theme = inject(BrandThemeService);
  offline = signal(!navigator.onLine);
  private onOnline = () => this.offline.set(false);
  private onOffline = () => this.offline.set(true);

  ngOnInit(): void {
    const slug = this.auth.brandSlug() ?? this.theme.currentSlug();
    this.theme.load(slug).subscribe({ error: () => undefined });
    window.addEventListener('online', this.onOnline);
    window.addEventListener('offline', this.onOffline);
  }

  ngOnDestroy(): void {
    window.removeEventListener('online', this.onOnline);
    window.removeEventListener('offline', this.onOffline);
  }
}
