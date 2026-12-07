import { HttpClient } from '@angular/common/http';
import { Component, Input, OnChanges, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressSpinnerModule } from '@angular/material/progress-spinner';
import { Router } from '@angular/router';
import { BuyerAuthService } from '../../core/buyer-auth.service';
import { API } from '../../core/config';
import { apiErrorMessage } from '../../core/errors';
import { Brand, ProductModel } from '../../core/models';
import { BrandThemeService } from '../brand-theme.service';
import { RegistrationDraft } from '../registration-draft.service';

/** /m/:modelToken (QR on the box) and /u/:unitToken (QR per unit, serial prefilled). */
@Component({
  selector: 'app-qr-landing',
  standalone: true,
  imports: [MatButtonModule, MatIconModule, MatProgressSpinnerModule],
  template: `
    <div class="page-narrow">
      @if (error()) {
        <div class="empty"><mat-icon>qr_code_2</mat-icon><h2>QR no válido</h2><p>{{ error() }}</p></div>
      } @else if (!model()) {
        <div class="center mt"><mat-spinner diameter="36" style="margin:auto" /></div>
      } @else {
        <div class="product">
          @if (model()?.image_url) { <img [src]="model()?.image_url" [alt]="model()?.name" class="photo" /> }
          @else { <div class="photo ph"><mat-icon>construction</mat-icon></div> }
          <div class="muted small">{{ brand()?.name }}</div>
          <h1>{{ model()?.name }}</h1>
          <div class="months"><mat-icon>verified_user</mat-icon> {{ model()?.warranty_months }} meses de garantía</div>
          @if (serial()) { <p class="muted">Número de serie: <strong>{{ serial() }}</strong></p> }
          <p class="muted">Registrá tu producto para activar la garantía, recibir avisos antes de que venza y hacer reclamos desde el celular.</p>
          <button mat-flat-button class="brand-btn big" (click)="start()">Registrar mi producto</button>
        </div>
      }
    </div>
  `,
  styles: [`
    .product { text-align: center; padding-top: 8px; }
    .photo { width: 100%; max-height: 280px; object-fit: contain; border-radius: 12px; background: #fff; }
    .ph { height: 200px; display: flex; align-items: center; justify-content: center; background: #f5f5f4; color: var(--wl-muted); }
    .ph mat-icon { font-size: 64px; width: 64px; height: 64px; }
    h1 { margin: 4px 0 8px; font-size: 24px; }
    .months { display: inline-flex; gap: 6px; align-items: center; font-weight: 500; color: var(--brand-color); }
    .big { width: 100%; height: 48px; font-size: 16px; margin-top: 8px; }
  `],
})
export class QrLandingPage implements OnChanges {
  @Input() modelToken?: string;
  @Input() unitToken?: string;
  private http = inject(HttpClient);
  private router = inject(Router);
  private auth = inject(BuyerAuthService);
  private theme = inject(BrandThemeService);
  private draft = inject(RegistrationDraft);
  brand = signal<Brand | null>(null);
  model = signal<ProductModel | null>(null);
  serial = signal<string | null>(null);
  error = signal<string | null>(null);

  ngOnChanges(): void {
    const url = this.unitToken ? `${API}/public/qr/unit/${this.unitToken}` : `${API}/public/qr/model/${this.modelToken}`;
    this.http.get<{ brand: Brand; model: ProductModel; serial: string | null }>(url).subscribe({
      next: (r) => {
        if (this.auth.isLoggedIn() && this.auth.brandSlug() !== r.brand.slug) this.auth.clear();
        this.theme.apply(r.brand);
        this.brand.set(r.brand);
        this.model.set(r.model);
        this.serial.set(r.serial);
      },
      error: (e) => this.error.set(apiErrorMessage(e, 'Este código no corresponde a ningún producto.')),
    });
  }

  start(): void {
    const m = this.model();
    if (!m) return;
    this.draft.set({ model: m, serial: this.serial(), source: this.unitToken ? 'qr_unit' : 'qr_model' });
    if (this.auth.isLoggedIn()) {
      this.router.navigateByUrl('/registrar');
    } else {
      this.auth.returnUrl = '/registrar';
      this.router.navigateByUrl('/ingresar');
    }
  }
}
