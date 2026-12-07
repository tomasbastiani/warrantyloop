import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { apiErrorMessage, apiFieldErrors } from '../../core/errors';
import { todayIso } from '../../core/format';
import { ProductModel, Warranty } from '../../core/models';
import { DmyPipe } from '../../shared/pipes';
import { BrandThemeService } from '../brand-theme.service';
import { RegistrationDraft } from '../registration-draft.service';

@Component({
  selector: 'app-register',
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule, MatIconModule, MatCardModule, MatProgressBarModule, DmyPipe],
  template: `
    <div class="page-narrow">
      @if (result(); as w) {
        <div class="done">
          @if (w.status === 'active') {
            <mat-icon class="ok-icon">check_circle</mat-icon>
            <h1>¡Listo! Tu garantía está activa</h1>
            <p class="big">Tu garantía vence el <strong>{{ w.warranty_end | dmy }}</strong></p>
            <p class="muted">Te mandamos un mail con la confirmación y las condiciones. Te vamos a avisar antes de que venza.</p>
          } @else {
            <mat-icon class="warn-icon">hourglass_top</mat-icon>
            <h1>En revisión</h1>
            <p>Recibimos tu registro del {{ w.product_model?.name }}. Lo estamos revisando: te avisamos por mail.</p>
          }
          <a mat-flat-button class="brand-btn" routerLink="/garantias">Ver mis garantías</a>
          <button mat-button (click)="another()">Registrar otro producto</button>
        </div>
      } @else {
        @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
        <h1 class="page-title">Registrar producto</h1>

        @if (!model()) {
          <p class="muted">Elegí tu producto:</p>
          <mat-form-field class="full">
            <mat-label>Producto</mat-label>
            <mat-select (selectionChange)="pick($event.value)">
              @for (m of models(); track m.id) { <mat-option [value]="m">{{ m.name }}</mat-option> }
            </mat-select>
          </mat-form-field>
        } @else {
          <mat-card class="mb">
            <div class="row prod">
              @if (model()?.image_url) { <img [src]="model()?.image_url" alt="" class="thumb" /> }
              <div class="spacer"><strong>{{ model()?.name }}</strong><div class="muted small">{{ model()?.warranty_months }} meses de garantía</div></div>
              @if (canChange()) { <button mat-button (click)="model.set(null)">Cambiar</button> }
            </div>
          </mat-card>

          <form [formGroup]="form" (ngSubmit)="submit()" class="stack">
            <mat-form-field>
              <mat-label>Número de serie</mat-label>
              <input matInput formControlName="serial" autocapitalize="characters" autocomplete="off" />
              @if (model()?.serial_hint) { <mat-hint>{{ model()?.serial_hint }}</mat-hint> }
              @if (fieldErrors()['serial']) { <mat-error>{{ fieldErrors()['serial'] }}</mat-error> }
            </mat-form-field>
            @if (fieldErrors()['serial']) { <div class="banner danger">{{ fieldErrors()['serial'] }}
              @if (support()) { <span> · <a [href]="'mailto:' + support()">{{ support() }}</a></span> }</div> }

            <mat-form-field>
              <mat-label>Fecha de compra</mat-label>
              <input matInput type="date" formControlName="purchase_date" [max]="today" />
            </mat-form-field>
            @if (fieldErrors()['purchase_date']) { <div class="banner danger">{{ fieldErrors()['purchase_date'] }}</div> }

            <mat-form-field><mat-label>Comercio donde lo compraste (opcional)</mat-label><input matInput formControlName="retailer_name" /></mat-form-field>
            <mat-form-field><mat-label>Localidad del comercio (opcional)</mat-label><input matInput formControlName="retailer_city" /></mat-form-field>

            <div class="receipt">
              <div class="label">Foto del ticket o factura @if (theme.brand()?.require_receipt) { <span>(obligatoria)</span> }</div>
              @if (preview()) {
                <img [src]="preview()" alt="Vista previa del ticket" class="preview" />
              }
              <button mat-stroked-button type="button" (click)="cam.click()"><mat-icon>photo_camera</mat-icon> {{ preview() ? 'Cambiar foto' : 'Sacar o elegir foto' }}</button>
              <input #cam type="file" accept="image/*" capture="environment" hidden (change)="pickFile($event)" />
              <div class="muted small">JPG, PNG o WEBP de hasta 10 MB. Borramos la ubicación de la foto.</div>
              @if (fieldErrors()['receipt']) { <div class="banner danger">{{ fieldErrors()['receipt'] }}</div> }
            </div>

            @if (error()) { <div class="banner danger">{{ error() }}</div> }
            <button mat-flat-button class="brand-btn submit" type="submit" [disabled]="loading() || form.invalid || (theme.brand()?.require_receipt && !file)">Registrar</button>
          </form>
        }
      }
    </div>
  `,
  styles: [`
    .prod { padding: 12px; } .thumb { width: 56px; height: 56px; object-fit: cover; border-radius: 8px; }
    .receipt { display: flex; flex-direction: column; gap: 8px; } .label { font-weight: 500; }
    .preview { width: 100%; max-height: 300px; object-fit: contain; border-radius: 8px; border: 1px solid var(--wl-border); background: #fff; }
    .submit { height: 48px; font-size: 16px; }
    .done { text-align: center; display: flex; flex-direction: column; gap: 8px; padding-top: 24px; }
    .done mat-icon { font-size: 72px; width: 72px; height: 72px; margin: 0 auto; }
    .ok-icon { color: var(--wl-ok); } .warn-icon { color: var(--wl-warn); } .big { font-size: 18px; }
  `],
})
export class RegisterPage implements OnInit, OnDestroy {
  private http = inject(HttpClient);
  private fb = inject(FormBuilder);
  private draft = inject(RegistrationDraft);
  theme = inject(BrandThemeService);
  today = todayIso();
  models = signal<ProductModel[]>([]);
  model = signal<ProductModel | null>(null);
  canChange = signal(true);
  preview = signal<string | null>(null);
  loading = signal(false);
  error = signal<string | null>(null);
  fieldErrors = signal<Record<string, string>>({});
  support = signal<string | null>(null);
  result = signal<Warranty | null>(null);
  file: File | null = null;
  private source: 'qr_model' | 'qr_unit' | 'web' = 'web';

  form = this.fb.nonNullable.group({
    serial: ['', Validators.required],
    purchase_date: ['', Validators.required],
    retailer_name: [''],
    retailer_city: [''],
  });

  ngOnInit(): void {
    const d = this.draft.draft();
    if (d) {
      this.model.set(d.model);
      this.source = d.source;
      if (d.serial) {
        this.form.controls.serial.setValue(d.serial);
        this.canChange.set(false);
      }
    }
    this.http.get<ProductModel[]>(`${API}/public/brands/${this.theme.currentSlug()}/models`).subscribe((m) => this.models.set(m));
  }

  ngOnDestroy(): void {
    const p = this.preview();
    if (p) URL.revokeObjectURL(p);
  }

  pick(m: ProductModel): void {
    this.model.set(m);
    this.source = 'web';
  }

  pickFile(ev: Event): void {
    const f = (ev.target as HTMLInputElement).files?.[0];
    if (!f) return;
    if (f.size > 10 * 1024 * 1024) {
      this.fieldErrors.set({ ...this.fieldErrors(), receipt: 'La foto supera los 10 MB.' });
      return;
    }
    this.file = f;
    const old = this.preview();
    if (old) URL.revokeObjectURL(old);
    this.preview.set(URL.createObjectURL(f));
    const { receipt: _drop, ...rest } = this.fieldErrors();
    void _drop;
    this.fieldErrors.set(rest);
  }

  submit(): void {
    const m = this.model();
    if (!m || this.form.invalid) return;
    if (!navigator.onLine) {
      this.error.set('Necesitás conexión a internet para registrar el producto.');
      return;
    }
    const v = this.form.getRawValue();
    const fd = new FormData();
    fd.append('product_model_id', String(m.id));
    fd.append('serial', v.serial);
    fd.append('purchase_date', v.purchase_date);
    if (v.retailer_name) fd.append('retailer_name', v.retailer_name);
    if (v.retailer_city) fd.append('retailer_city', v.retailer_city);
    fd.append('source', this.source);
    if (this.file) fd.append('receipt', this.file);

    this.loading.set(true);
    this.error.set(null);
    this.fieldErrors.set({});
    this.support.set(null);
    this.http.post<{ data: Warranty }>(`${API}/buyer/warranties`, fd).subscribe({
      next: (r) => {
        this.loading.set(false);
        this.result.set(r.data);
        this.draft.clear();
        window.scrollTo(0, 0);
      },
      error: (e: HttpErrorResponse) => {
        this.loading.set(false);
        const fields = apiFieldErrors(e);
        this.fieldErrors.set(fields);
        if (e.status === 409) this.support.set(e.error?.support?.email ?? this.theme.brand()?.support_email ?? null);
        if (!Object.keys(fields).length) this.error.set(apiErrorMessage(e));
      },
    });
  }

  another(): void {
    this.result.set(null);
    this.model.set(null);
    this.canChange.set(true);
    this.form.reset();
    this.file = null;
    this.preview.set(null);
  }
}
