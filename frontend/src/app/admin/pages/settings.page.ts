import { HttpClient } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { API } from '../../core/config';
import { Brand, ProblemCategory } from '../../core/models';
import { StaffAuthService } from '../../core/staff-auth.service';
import { Notify } from '../../shared/notify';

@Component({
  selector: 'app-settings',
  standalone: true,
  imports: [ReactiveFormsModule, FormsModule, MatCardModule, MatFormFieldModule, MatInputModule, MatButtonModule, MatSlideToggleModule, MatIconModule],
  template: `
    <div class="page">
      <h1 class="page-title">Configuración de la marca</h1>
      <form [formGroup]="form" (ngSubmit)="save()" class="stack">
        <mat-card>
          <mat-card-content>
            <h3>Marca</h3>
            <div class="grid-2">
              <mat-form-field><mat-label>Nombre</mat-label><input matInput formControlName="name" /></mat-form-field>
              <mat-form-field>
                <mat-label>Color principal</mat-label>
                <input matInput formControlName="primary_color" placeholder="#C2410C" />
                <span matTextSuffix><input type="color" [value]="form.value.primary_color" (input)="setColor($event)" aria-label="Elegir color" /></span>
              </mat-form-field>
              <mat-form-field><mat-label>Mail de soporte</mat-label><input matInput formControlName="support_email" /></mat-form-field>
              <mat-form-field><mat-label>Teléfono de soporte</mat-label><input matInput formControlName="support_phone" /></mat-form-field>
              <mat-form-field><mat-label>Sitio web</mat-label><input matInput formControlName="website" /></mat-form-field>
              <div class="row">
                @if (brand()?.logo_url) { <img [src]="brand()?.logo_url" alt="Logo" class="logo" /> }
                <button mat-stroked-button type="button" (click)="logoInput.click()"><mat-icon>upload</mat-icon> Subir logo</button>
                <input #logoInput type="file" accept="image/*" hidden (change)="uploadLogo($event)" />
              </div>
            </div>
          </mat-card-content>
        </mat-card>

        <mat-card>
          <mat-card-content>
            <h3>Registro y avisos</h3>
            <div class="grid-2">
              <mat-form-field>
                <mat-label>Ventana de registro (días desde la compra)</mat-label>
                <input matInput type="number" formControlName="registration_window_days" />
                <mat-hint>Después de este plazo el registro va a revisión</mat-hint>
              </mat-form-field>
              <mat-form-field>
                <mat-label>Avisos de vencimiento (días antes)</mat-label>
                <input matInput formControlName="expiry_days" placeholder="60, 30, 7" />
                <mat-hint>Separados por coma</mat-hint>
              </mat-form-field>
              <mat-slide-toggle formControlName="auto_approve">Aprobar automáticamente si pasa los chequeos</mat-slide-toggle>
              <mat-slide-toggle formControlName="require_receipt">Ticket de compra obligatorio</mat-slide-toggle>
            </div>
          </mat-card-content>
        </mat-card>

        <mat-card>
          <mat-card-content>
            <h3>Textos legales y condiciones</h3>
            <mat-form-field class="full"><mat-label>Condiciones de garantía</mat-label><textarea matInput rows="4" formControlName="warranty_terms_text"></textarea></mat-form-field>
            <mat-form-field class="full"><mat-label>Consentimiento de datos (obligatorio)</mat-label><textarea matInput rows="3" formControlName="privacy_text"></textarea></mat-form-field>
            <mat-form-field class="full"><mat-label>Consentimiento de marketing (opcional)</mat-label><textarea matInput rows="2" formControlName="marketing_consent_text"></textarea></mat-form-field>
          </mat-card-content>
        </mat-card>

        <mat-card>
          <mat-card-content>
            <h3>Oferta de extensión (link externo)</h3>
            <div class="grid-2">
              <mat-form-field><mat-label>Texto</mat-label><input matInput formControlName="extension_offer_text" /></mat-form-field>
              <mat-form-field><mat-label>URL</mat-label><input matInput formControlName="extension_offer_url" /></mat-form-field>
            </div>
          </mat-card-content>
        </mat-card>

        <mat-card>
          <mat-card-content>
            <h3>Puntos</h3>
            <div class="grid-2">
              <mat-form-field><mat-label>Puntos por registrar un producto</mat-label><input matInput type="number" formControlName="points_per_registration" /></mat-form-field>
              <mat-form-field><mat-label>Vencimiento de los puntos (meses, 0 = no vencen)</mat-label><input matInput type="number" formControlName="points_expiry_months" /></mat-form-field>
            </div>
          </mat-card-content>
        </mat-card>

        <div><button mat-flat-button color="primary" type="submit" [disabled]="form.invalid || saving()">Guardar configuración</button></div>
      </form>

      <mat-card class="mt">
        <mat-card-content>
          <h3>Categorías de problema</h3>
          <div class="stack">
            @for (c of categories(); track c.id) {
              <div class="row">
                <span [class.muted]="!c.is_active">{{ c.label }}</span>
                <span class="spacer"></span>
                <button mat-button (click)="toggleCategory(c)">{{ c.is_active ? 'Desactivar' : 'Activar' }}</button>
              </div>
            }
            <div class="row">
              <mat-form-field class="spacer"><mat-label>Nueva categoría</mat-label><input matInput [(ngModel)]="newCategory" [ngModelOptions]="{ standalone: true }" /></mat-form-field>
              <button mat-stroked-button (click)="addCategory()" [disabled]="!newCategory.trim()">Agregar</button>
            </div>
          </div>
        </mat-card-content>
      </mat-card>
    </div>
  `,
  styles: ['.logo { height: 40px; max-width: 160px; object-fit: contain; } h3 { margin-top: 0; } mat-slide-toggle { margin: 8px 0; }'],
})
export class SettingsPage implements OnInit {
  private http = inject(HttpClient);
  private fb = inject(FormBuilder);
  private notify = inject(Notify);
  private auth = inject(StaffAuthService);
  brand = signal<Brand | null>(null);
  categories = signal<ProblemCategory[]>([]);
  saving = signal(false);
  newCategory = '';
  form = this.fb.nonNullable.group({
    name: ['', Validators.required],
    primary_color: ['#C2410C', [Validators.required, Validators.pattern(/^#[0-9A-Fa-f]{6}$/)]],
    support_email: [''],
    support_phone: [''],
    website: [''],
    registration_window_days: [365, [Validators.required, Validators.min(1)]],
    expiry_days: ['60, 30, 7'],
    auto_approve: [true],
    require_receipt: [true],
    warranty_terms_text: [''],
    privacy_text: ['', Validators.required],
    marketing_consent_text: [''],
    extension_offer_text: [''],
    extension_offer_url: [''],
    points_per_registration: [100],
    points_expiry_months: [12],
  });

  ngOnInit(): void {
    this.http.get<Brand>(`${API}/brand`).subscribe((b) => this.patch(b));
    this.loadCategories();
  }

  private patch(b: Brand): void {
    this.brand.set(b);
    this.auth.setBrand(b);
    this.form.patchValue({
      name: b.name, primary_color: b.primary_color, support_email: b.support_email ?? '', support_phone: b.support_phone ?? '',
      website: b.website ?? '', registration_window_days: b.registration_window_days ?? 365,
      expiry_days: (b.alert_settings?.expiry_days ?? []).join(', '), auto_approve: !!b.auto_approve, require_receipt: !!b.require_receipt,
      warranty_terms_text: b.warranty_terms_text ?? '', privacy_text: b.privacy_text ?? '', marketing_consent_text: b.marketing_consent_text ?? '',
      extension_offer_text: b.extension_offer_text ?? '', extension_offer_url: b.extension_offer_url ?? '',
      points_per_registration: b.points_per_registration ?? 100, points_expiry_months: b.points_expiry_months ?? 12,
    });
  }

  setColor(ev: Event): void {
    this.form.controls.primary_color.setValue((ev.target as HTMLInputElement).value.toUpperCase());
  }

  save(): void {
    const v = this.form.getRawValue();
    const body = {
      ...v,
      expiry_days: v.expiry_days.split(',').map((s) => parseInt(s.trim(), 10)).filter((n) => n > 0),
      support_email: v.support_email || null, website: v.website || null, extension_offer_url: v.extension_offer_url || null,
    };
    this.saving.set(true);
    this.http.put<Brand>(`${API}/brand`, body).subscribe({
      next: (b) => {
        this.patch(b);
        this.saving.set(false);
        this.notify.ok('Configuración guardada');
      },
      error: (e) => {
        this.saving.set(false);
        this.notify.error(e);
      },
    });
  }

  uploadLogo(ev: Event): void {
    const file = (ev.target as HTMLInputElement).files?.[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('logo', file);
    this.http.post<Brand>(`${API}/brand`, fd).subscribe({ next: (b) => { this.patch(b); this.notify.ok('Logo actualizado'); }, error: (e) => this.notify.error(e) });
  }

  loadCategories(): void {
    this.http.get<ProblemCategory[]>(`${API}/problem-categories`).subscribe((c) => this.categories.set(c));
  }

  addCategory(): void {
    this.http.post(`${API}/problem-categories`, { label: this.newCategory.trim(), sort_order: this.categories().length + 1 }).subscribe({
      next: () => { this.newCategory = ''; this.loadCategories(); },
      error: (e) => this.notify.error(e),
    });
  }

  toggleCategory(c: ProblemCategory): void {
    this.http.put(`${API}/problem-categories/${c.id}`, { is_active: !c.is_active }).subscribe({ next: () => this.loadCategories(), error: (e) => this.notify.error(e) });
  }
}
