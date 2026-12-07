import { HttpClient, HttpParams } from '@angular/common/http';
import { Component, Input, OnChanges, OnDestroy, inject, signal } from '@angular/core';
import { FormBuilder, FormsModule, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatSelectModule } from '@angular/material/select';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatTableModule } from '@angular/material/table';
import { MatTabsModule } from '@angular/material/tabs';
import { Router, RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { Paginated, ProductModel } from '../../core/models';
import { confirmDialog } from '../../shared/confirm.dialog';
import { blobUrl, downloadFile } from '../../shared/download';
import { Notify } from '../../shared/notify';
import { DmyPipe } from '../../shared/pipes';

interface Serial {
  id: number;
  serial: string;
  batch: string | null;
  manufactured_at: string | null;
  status: 'available' | 'registered' | 'blocked';
}

@Component({
  selector: 'app-model-edit',
  standalone: true,
  imports: [ReactiveFormsModule, FormsModule, RouterLink, MatCardModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule, MatIconModule, MatSlideToggleModule, MatTabsModule, MatTableModule, MatPaginatorModule, DmyPipe],
  template: `
    <div class="page">
      <a mat-button routerLink="/admin/modelos"><mat-icon>arrow_back</mat-icon> Modelos</a>
      <h1 class="page-title">{{ isNew() ? 'Nuevo modelo' : model()?.name }}</h1>

      <mat-tab-group>
        <mat-tab label="Datos">
          <form [formGroup]="form" (ngSubmit)="save()" class="stack mt">
            <div class="grid-2">
              <mat-form-field><mat-label>SKU</mat-label><input matInput formControlName="sku" /></mat-form-field>
              <mat-form-field><mat-label>Nombre</mat-label><input matInput formControlName="name" /></mat-form-field>
              <mat-form-field><mat-label>Categoría</mat-label><input matInput formControlName="category" /></mat-form-field>
              <mat-form-field><mat-label>Meses de garantía</mat-label><input matInput type="number" formControlName="warranty_months" /></mat-form-field>
              <mat-form-field><mat-label>Fecha de lanzamiento</mat-label><input matInput type="date" formControlName="launch_date" />
                <mat-hint>No se aceptan compras anteriores</mat-hint></mat-form-field>
              <mat-form-field>
                <mat-label>Validación del serie</mat-label>
                <mat-select formControlName="serial_validation">
                  <mat-option value="none">Sin validación</mat-option>
                  <mat-option value="pattern">Formato (expresión regular)</mat-option>
                  <mat-option value="list">Lista de series fabricados</mat-option>
                </mat-select>
              </mat-form-field>
              @if (form.value.serial_validation === 'pattern') {
                <mat-form-field><mat-label>Formato (regex)</mat-label><input matInput formControlName="serial_pattern" placeholder="FA-AT12-\\d{6}" />
                  <mat-hint>Se compara con el serie en mayúsculas y sin espacios</mat-hint></mat-form-field>
              }
              <mat-form-field><mat-label>Ayuda para encontrar el serie</mat-label><input matInput formControlName="serial_hint" placeholder="Lo encontrás en la etiqueta plateada debajo del mango" /></mat-form-field>
            </div>
            <mat-form-field><mat-label>Descripción</mat-label><textarea matInput rows="3" formControlName="description"></textarea></mat-form-field>
            <div class="row">
              <mat-slide-toggle formControlName="is_registrable">Se puede registrar</mat-slide-toggle>
              <mat-slide-toggle formControlName="is_active">Activo</mat-slide-toggle>
            </div>
            <div class="row">
              @if (preview() || model()?.image_url) { <img [src]="preview() || model()?.image_url" alt="Imagen del modelo" class="img" /> }
              <button mat-stroked-button type="button" (click)="img.click()"><mat-icon>image</mat-icon> Imagen</button>
              <input #img type="file" accept="image/*" hidden (change)="pickImage($event)" />
            </div>
            <div class="row">
              <button mat-flat-button color="primary" type="submit" [disabled]="form.invalid || saving()">Guardar</button>
              @if (!isNew()) { <button mat-button color="warn" type="button" (click)="remove()">Eliminar / desactivar</button> }
            </div>
          </form>
        </mat-tab>

        @if (!isNew()) {
          <mat-tab label="QR de la caja">
            <div class="row mt qr-row">
              @if (qrUrl()) { <img [src]="qrUrl()" alt="QR del modelo" class="qr" /> }
              <div class="stack">
                <div class="small muted">Este QR lleva al registro del producto:</div>
                <code class="url">{{ landingUrl() }}</code>
                <div class="row">
                  <button mat-stroked-button (click)="downloadQr('png')"><mat-icon>download</mat-icon> PNG</button>
                  <button mat-stroked-button (click)="downloadQr('svg')"><mat-icon>download</mat-icon> SVG</button>
                  <button mat-button color="warn" (click)="regenerate()"><mat-icon>autorenew</mat-icon> Regenerar token</button>
                </div>
                <div class="small muted">Regenerar invalida los QR ya impresos.</div>
              </div>
            </div>
          </mat-tab>

          <mat-tab label="Series ({{ model()?.serial_numbers_count ?? 0 }})">
            <div class="filters mt">
              <mat-form-field><mat-label>Buscar serie</mat-label><input matInput [(ngModel)]="q" (keyup.enter)="loadSerials(0)" /></mat-form-field>
              <mat-form-field><mat-label>Estado</mat-label>
                <mat-select [(ngModel)]="status" (selectionChange)="loadSerials(0)">
                  <mat-option value="">Todos</mat-option><mat-option value="available">Disponible</mat-option>
                  <mat-option value="registered">Registrado</mat-option><mat-option value="blocked">Bloqueado</mat-option>
                </mat-select></mat-form-field>
              <mat-form-field><mat-label>Lote</mat-label><input matInput [(ngModel)]="batch" (keyup.enter)="loadSerials(0)" /></mat-form-field>
              <button mat-stroked-button (click)="loadSerials(0)">Filtrar</button>
              <span class="spacer"></span>
              <button mat-stroked-button (click)="exportUnitQr()"><mat-icon>qr_code_2</mat-icon> Exportar QR por unidad (CSV)</button>
            </div>
            @if (serials().length === 0) {
              <div class="empty"><mat-icon>qr_code</mat-icon><p>No hay series. Importalos desde "Importar series".</p></div>
            } @else {
              <div class="table-wrap">
                <table mat-table [dataSource]="serials()">
                  <ng-container matColumnDef="serial"><th mat-header-cell *matHeaderCellDef>Serie</th><td mat-cell *matCellDef="let s"><code>{{ s.serial }}</code></td></ng-container>
                  <ng-container matColumnDef="batch"><th mat-header-cell *matHeaderCellDef>Lote</th><td mat-cell *matCellDef="let s">{{ s.batch }}</td></ng-container>
                  <ng-container matColumnDef="made"><th mat-header-cell *matHeaderCellDef>Fabricación</th><td mat-cell *matCellDef="let s">{{ s.manufactured_at | dmy }}</td></ng-container>
                  <ng-container matColumnDef="status"><th mat-header-cell *matHeaderCellDef>Estado</th>
                    <td mat-cell *matCellDef="let s"><span class="chip" [class.ok]="s.status === 'registered'" [class.danger]="s.status === 'blocked'">{{ statusLabel[s.status] }}</span></td></ng-container>
                  <ng-container matColumnDef="actions"><th mat-header-cell *matHeaderCellDef></th>
                    <td mat-cell *matCellDef="let s">
                      @if (s.status === 'available') { <button mat-button (click)="setSerial(s, 'blocked')">Bloquear</button> }
                      @if (s.status === 'blocked') { <button mat-button (click)="setSerial(s, 'available')">Desbloquear</button> }
                    </td></ng-container>
                  <tr mat-header-row *matHeaderRowDef="serialCols"></tr>
                  <tr mat-row *matRowDef="let row; columns: serialCols"></tr>
                </table>
                <mat-paginator [length]="total()" [pageSize]="50" [pageIndex]="page()" (page)="onPage($event)" [hidePageSize]="true" />
              </div>
            }
          </mat-tab>
        }
      </mat-tab-group>
    </div>
  `,
  styles: ['.img { width: 96px; height: 96px; object-fit: cover; border-radius: 8px; } .qr { width: 220px; height: 220px; border: 1px solid var(--wl-border); } .url { background: #f5f5f4; padding: 6px 8px; border-radius: 4px; word-break: break-all; } .qr-row { align-items: flex-start; }'],
})
export class ModelEditPage implements OnChanges, OnDestroy {
  @Input() id = '';
  private http = inject(HttpClient);
  private fb = inject(FormBuilder);
  private notify = inject(Notify);
  private router = inject(Router);
  private dialog = inject(MatDialog);
  statusLabel: Record<string, string> = { available: 'Disponible', registered: 'Registrado', blocked: 'Bloqueado' };
  serialCols = ['serial', 'batch', 'made', 'status', 'actions'];
  model = signal<ProductModel | null>(null);
  isNew = signal(true);
  saving = signal(false);
  preview = signal<string | null>(null);
  qrUrl = signal<string | null>(null);
  serials = signal<Serial[]>([]);
  total = signal(0);
  page = signal(0);
  q = '';
  status = '';
  batch = '';
  private image: File | null = null;

  form = this.fb.nonNullable.group({
    sku: ['', Validators.required],
    name: ['', Validators.required],
    category: [''],
    warranty_months: [12, [Validators.required, Validators.min(1)]],
    launch_date: [''],
    serial_validation: ['none' as 'none' | 'pattern' | 'list', Validators.required],
    serial_pattern: [''],
    serial_hint: [''],
    description: [''],
    is_registrable: [true],
    is_active: [true],
  });

  ngOnChanges(): void {
    this.isNew.set(this.id === 'nuevo');
    this.model.set(null);
    this.serials.set([]);
    if (!this.isNew()) this.load();
  }

  ngOnDestroy(): void {
    const url = this.qrUrl();
    if (url) URL.revokeObjectURL(url);
  }

  landingUrl(): string {
    return `${location.origin}/m/${this.model()?.public_token}`;
  }

  load(): void {
    this.http.get<ProductModel>(`${API}/models/${this.id}`).subscribe((m) => {
      this.model.set(m);
      this.form.patchValue({
        sku: m.sku, name: m.name, category: m.category ?? '', warranty_months: m.warranty_months, launch_date: m.launch_date ?? '',
        serial_validation: m.serial_validation, serial_pattern: m.serial_pattern ?? '', serial_hint: m.serial_hint ?? '',
        description: m.description ?? '', is_registrable: !!m.is_registrable, is_active: !!m.is_active,
      });
      blobUrl(this.http, `${API}/models/${m.id}/qr?format=png`).subscribe((u) => this.qrUrl.set(u));
      this.loadSerials(0);
    });
  }

  pickImage(ev: Event): void {
    const f = (ev.target as HTMLInputElement).files?.[0];
    if (!f) return;
    this.image = f;
    this.preview.set(URL.createObjectURL(f));
  }

  save(): void {
    const fd = new FormData();
    const v = this.form.getRawValue();
    for (const [k, val] of Object.entries(v)) {
      if (typeof val === 'boolean') fd.append(k, val ? '1' : '0');
      else fd.append(k, String(val ?? ''));
    }
    if (this.image) fd.append('image', this.image);
    this.saving.set(true);
    const url = this.isNew() ? `${API}/models` : `${API}/models/${this.id}`;
    this.http.post<ProductModel>(url, fd).subscribe({
      next: (m) => {
        this.saving.set(false);
        this.image = null;
        this.notify.ok('Modelo guardado');
        if (this.isNew()) this.router.navigate(['/admin/modelos', m.id]);
        else this.model.set(m);
      },
      error: (e) => { this.saving.set(false); this.notify.error(e); },
    });
  }

  remove(): void {
    confirmDialog(this.dialog, { title: 'Eliminar modelo', message: 'Si tiene series o garantías se desactiva en lugar de eliminarse.', danger: true, confirmText: 'Continuar' }).subscribe((ok) => {
      if (!ok) return;
      this.http.delete<{ message: string }>(`${API}/models/${this.id}`).subscribe({
        next: (r) => { this.notify.ok(r.message); this.router.navigateByUrl('/admin/modelos'); },
        error: (e) => this.notify.error(e),
      });
    });
  }

  downloadQr(format: 'png' | 'svg'): void {
    downloadFile(this.http, `${API}/models/${this.id}/qr?format=${format}`, `qr.${format}`).subscribe({ error: (e) => this.notify.error(e) });
  }

  regenerate(): void {
    confirmDialog(this.dialog, { title: 'Regenerar token del QR', message: 'Los QR ya impresos dejarán de funcionar. ¿Continuar?', danger: true, confirmText: 'Regenerar' }).subscribe((ok) => {
      if (!ok) return;
      this.http.post<ProductModel>(`${API}/models/${this.id}/regenerate-token`, {}).subscribe({ next: () => this.load(), error: (e) => this.notify.error(e) });
    });
  }

  loadSerials(page: number): void {
    this.page.set(page);
    let params = new HttpParams().set('page', page + 1).set('per_page', 50);
    if (this.q) params = params.set('q', this.q);
    if (this.status) params = params.set('status', this.status);
    if (this.batch) params = params.set('batch', this.batch);
    this.http.get<Paginated<Serial>>(`${API}/models/${this.id}/serials`, { params }).subscribe((r) => {
      this.serials.set(r.data);
      this.total.set(r.total);
    });
  }

  onPage(e: PageEvent): void {
    this.loadSerials(e.pageIndex);
  }

  setSerial(s: Serial, status: 'available' | 'blocked'): void {
    this.http.patch(`${API}/serials/${s.id}`, { status }).subscribe({ next: () => this.loadSerials(this.page()), error: (e) => this.notify.error(e) });
  }

  exportUnitQr(): void {
    downloadFile(this.http, `${API}/models/${this.id}/unit-qr-export`, 'qr-unidades.csv', 'POST', { batch: this.batch || null }).subscribe({ error: (e) => this.notify.error(e) });
  }
}
