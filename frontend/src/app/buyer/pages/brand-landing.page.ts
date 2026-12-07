import { HttpClient } from '@angular/common/http';
import { Component, Input, OnChanges, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { Router, RouterLink } from '@angular/router';
import { BuyerAuthService } from '../../core/buyer-auth.service';
import { API } from '../../core/config';
import { apiErrorMessage } from '../../core/errors';
import { Brand, ProductModel } from '../../core/models';
import { BrandThemeService } from '../brand-theme.service';
import { RegistrationDraft } from '../registration-draft.service';

/** /b/:brandSlug — entry without QR: pick your product. */
@Component({
  selector: 'app-brand-landing',
  standalone: true,
  imports: [RouterLink, MatCardModule, MatButtonModule, MatIconModule, MatProgressSpinnerModule],
  template: `
    <div class="page-narrow">
      @if (error()) {
        <div class="empty"><mat-icon>error_outline</mat-icon><p>{{ error() }}</p></div>
      } @else if (!brand()) {
        <div class="center mt"><mat-spinner diameter="36" style="margin:auto" /></div>
      } @else {
        <section class="hero">
          <h1>Registrá tu producto {{ brand()?.name }}</h1>
          <p class="muted">Activá tu garantía en un minuto, recibí avisos antes de que venza y hacé reclamos desde el celular.</p>
          @if (auth.isLoggedIn()) {
            <a mat-flat-button class="brand-btn" routerLink="/garantias">Ver mis garantías</a>
          }
        </section>
        <h2 class="section">Elegí tu producto</h2>
        @if (models().length === 0) {
          <div class="empty"><mat-icon>inventory_2</mat-icon><p>Todavía no hay productos para registrar.</p></div>
        }
        <div class="stack">
          @for (m of models(); track m.id) {
            <mat-card class="model" (click)="choose(m)" (keyup.enter)="choose(m)" tabindex="0" role="button">
              <div class="row">
                @if (m.image_url) { <img [src]="m.image_url" [alt]="m.name" class="thumb" /> } @else { <div class="thumb ph"><mat-icon>construction</mat-icon></div> }
                <div class="spacer">
                  <div class="name">{{ m.name }}</div>
                  <div class="muted small">{{ m.warranty_months }} meses de garantía</div>
                </div>
                <mat-icon>chevron_right</mat-icon>
              </div>
            </mat-card>
          }
        </div>
      }
    </div>
  `,
  styles: [`
    .hero { padding: 16px 0; } .hero h1 { font-size: 24px; margin: 8px 0; }
    .section { font-size: 18px; margin: 16px 0 8px; }
    .model { cursor: pointer; padding: 12px; }
    .thumb { width: 64px; height: 64px; object-fit: cover; border-radius: 8px; }
    .ph { background: #f5f5f4; display: flex; align-items: center; justify-content: center; color: var(--wl-muted); }
    .name { font-weight: 500; }
  `],
})
export class BrandLandingPage implements OnChanges {
  @Input() brandSlug = '';
  private http = inject(HttpClient);
  private theme = inject(BrandThemeService);
  private router = inject(Router);
  private draft = inject(RegistrationDraft);
  auth = inject(BuyerAuthService);
  brand = signal<Brand | null>(null);
  models = signal<ProductModel[]>([]);
  error = signal<string | null>(null);

  ngOnChanges(): void {
    if (this.auth.isLoggedIn() && this.auth.brandSlug() && this.auth.brandSlug() !== this.brandSlug) {
      // A session belongs to one brand: switching brands requires a new login.
      this.auth.clear();
    }
    this.theme.load(this.brandSlug).subscribe({
      next: (b) => this.brand.set(b),
      error: (e) => this.error.set(apiErrorMessage(e, 'No encontramos la marca.')),
    });
    this.http.get<ProductModel[]>(`${API}/public/brands/${encodeURIComponent(this.brandSlug)}/models`).subscribe({
      next: (m) => this.models.set(m),
      error: () => undefined,
    });
  }

  choose(m: ProductModel): void {
    this.draft.set({ model: m, serial: null, source: 'web' });
    if (this.auth.isLoggedIn()) {
      this.router.navigateByUrl('/registrar');
    } else {
      this.auth.returnUrl = '/registrar';
      this.router.navigateByUrl('/ingresar');
    }
  }
}
