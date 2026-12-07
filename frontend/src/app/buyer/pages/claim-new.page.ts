import { HttpClient, HttpErrorResponse } from '@angular/common/http';
import { Component, Input, OnDestroy, OnInit, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { Router, RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { apiErrorMessage } from '../../core/errors';
import { todayIso } from '../../core/format';
import { Claim, Warranty } from '../../core/models';
import { DmyPipe } from '../../shared/pipes';

const MAX_PHOTOS = 6;
const MIN_DESCRIPTION = 20;

@Component({
  selector: 'app-claim-new',
  standalone: true,
  imports: [ReactiveFormsModule, RouterLink, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule, MatIconModule, MatProgressBarModule, DmyPipe],
  template: `
    <div class="page-narrow">
      @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
      <h1 class="page-title">Tengo un problema</h1>
      @if (loaded() && warranties().length === 0) {
        <div class="empty"><mat-icon>build</mat-icon><p>Para iniciar un reclamo necesitás un producto registrado con la garantía vigente o vencida.</p>
          <a mat-flat-button class="brand-btn" routerLink="/garantias">Mis garantías</a></div>
      } @else {
        <form [formGroup]="form" (ngSubmit)="submit()" class="stack">
          <mat-form-field>
            <mat-label>Producto</mat-label>
            <mat-select formControlName="warranty_id">
              @for (w of warranties(); track w.id) { <mat-option [value]="w.id">{{ w.product_model?.name }} · {{ w.serial }}</mat-option> }
            </mat-select>
          </mat-form-field>
          @if (outOfWarranty()) {
            <div class="banner warn"><mat-icon>info</mat-icon><span>Fuera de garantía: la marca puede ofrecerte un presupuesto de reparación.</span></div>
          }
          <mat-form-field>
            <mat-label>¿Qué le pasa?</mat-label>
            <mat-select formControlName="problem_category_id">
              @for (c of categories(); track c.id) { <mat-option [value]="c.id">{{ c.label }}</mat-option> }
            </mat-select>
          </mat-form-field>
          <mat-form-field>
            <mat-label>Contanos el problema</mat-label>
            <textarea matInput rows="4" formControlName="description"></textarea>
            <mat-hint>Mínimo {{ minDescription }} caracteres ({{ form.value.description?.length ?? 0 }})</mat-hint>
          </mat-form-field>
          <mat-form-field>
            <mat-label>¿Cuándo empezó a fallar?</mat-label>
            <input matInput type="date" formControlName="failure_date" [max]="today" [min]="selected()?.purchase_date ?? ''" />
          </mat-form-field>

          <div class="stack">
            <div><strong>Fotos del problema</strong> <span class="muted small">(al menos 1, hasta {{ maxPhotos }})</span></div>
            <div class="photo-grid">
              @for (p of previews(); track p; let i = $index) {
                <div class="ph-wrap"><img [src]="p" alt="Foto {{ i + 1 }}" /><button type="button" mat-icon-button class="rm" (click)="remove(i)" aria-label="Quitar"><mat-icon>close</mat-icon></button></div>
              }
            </div>
            @if (files.length < maxPhotos) {
              <button mat-stroked-button type="button" (click)="cam.click()"><mat-icon>add_a_photo</mat-icon> Agregar foto</button>
              <input #cam type="file" accept="image/*" capture="environment" hidden (change)="add($event)" multiple />
            }
          </div>

          @if (error()) { <div class="banner danger">{{ error() }}</div> }
          <button mat-flat-button class="brand-btn submit" type="submit" [disabled]="loading() || form.invalid || files.length === 0">Enviar reclamo</button>
        </form>
      }
    </div>
  `,
  styles: [`
    .submit { height: 48px; } .ph-wrap { position: relative; }
    .rm { position: absolute; top: -8px; right: -8px; background: #fff; transform: scale(.8); box-shadow: 0 1px 3px rgba(0,0,0,.3); }
  `],
})
export class ClaimNewPage implements OnInit, OnDestroy {
  @Input() garantia?: string;
  private http = inject(HttpClient);
  private fb = inject(FormBuilder);
  private router = inject(Router);
  today = todayIso();
  maxPhotos = MAX_PHOTOS;
  minDescription = MIN_DESCRIPTION;
  warranties = signal<Warranty[]>([]);
  categories = signal<{ id: number; label: string }[]>([]);
  previews = signal<string[]>([]);
  loading = signal(false);
  loaded = signal(false);
  error = signal<string | null>(null);
  files: File[] = [];
  private selectedId = signal<number | null>(null);
  private failureDate = signal<string>('');

  form = this.fb.nonNullable.group({
    warranty_id: [null as number | null, Validators.required],
    problem_category_id: [null as number | null, Validators.required],
    description: ['', [Validators.required, Validators.minLength(MIN_DESCRIPTION)]],
    failure_date: ['', Validators.required],
  });

  selected = computed(() => this.warranties().find((w) => w.id === this.selectedId()) ?? null);
  outOfWarranty = computed(() => {
    const w = this.selected();
    if (!w) return false;
    if (w.status === 'expired') return true;
    const d = this.failureDate();
    return !!d && !!w.warranty_end && d > w.warranty_end;
  });

  ngOnInit(): void {
    this.form.controls.warranty_id.valueChanges.subscribe((v) => this.selectedId.set(v));
    this.form.controls.failure_date.valueChanges.subscribe((v) => this.failureDate.set(v));
    this.http.get<{ data: Warranty[] }>(`${API}/buyer/warranties`).subscribe((r) => {
      const usable = r.data.filter((w) => w.status === 'active' || w.status === 'expired');
      this.warranties.set(usable);
      this.loaded.set(true);
      const pre = this.garantia ? Number(this.garantia) : usable.length === 1 ? usable[0].id : null;
      if (pre && usable.some((w) => w.id === pre)) this.form.controls.warranty_id.setValue(pre);
    });
    this.http.get<{ id: number; label: string }[]>(`${API}/buyer/problem-categories`).subscribe((c) => this.categories.set(c));
  }

  ngOnDestroy(): void {
    this.previews().forEach((p) => URL.revokeObjectURL(p));
  }

  add(ev: Event): void {
    const input = ev.target as HTMLInputElement;
    for (const f of Array.from(input.files ?? [])) {
      if (this.files.length >= MAX_PHOTOS) break;
      if (f.size > 10 * 1024 * 1024) { this.error.set(`La foto ${f.name} supera los 10 MB.`); continue; }
      this.files.push(f);
      this.previews.update((p) => [...p, URL.createObjectURL(f)]);
    }
    input.value = '';
  }

  remove(i: number): void {
    URL.revokeObjectURL(this.previews()[i]);
    this.files.splice(i, 1);
    this.previews.update((p) => p.filter((_, idx) => idx !== i));
  }

  submit(): void {
    if (this.form.invalid || !this.files.length) return;
    if (!navigator.onLine) { this.error.set('Necesitás conexión a internet para enviar el reclamo.'); return; }
    const v = this.form.getRawValue();
    const fd = new FormData();
    fd.append('warranty_id', String(v.warranty_id));
    fd.append('problem_category_id', String(v.problem_category_id));
    fd.append('description', v.description);
    fd.append('failure_date', v.failure_date);
    this.files.forEach((f) => fd.append('photos[]', f));
    this.loading.set(true);
    this.error.set(null);
    this.http.post<{ data: Claim }>(`${API}/buyer/claims`, fd).subscribe({
      next: (r) => this.router.navigate(['/reclamos', r.data.id], { queryParams: { nuevo: 1 } }),
      error: (e: HttpErrorResponse) => { this.loading.set(false); this.error.set(apiErrorMessage(e)); },
    });
  }
}
