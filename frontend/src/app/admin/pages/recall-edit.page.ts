import { HttpClient, HttpParams } from '@angular/common/http';
import { Component, Input, OnChanges, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatSelectModule } from '@angular/material/select';
import { MatTableModule } from '@angular/material/table';
import { Router, RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { apiFieldErrors } from '../../core/errors';
import { ProductModel } from '../../core/models';
import { StaffAuthService } from '../../core/staff-auth.service';
import { confirmDialog } from '../../shared/confirm.dialog';
import { Notify } from '../../shared/notify';
import { DmyHmPipe, DmyPipe } from '../../shared/pipes';
import { RECALL_STATUS, Recall, RecallCriteria, SEVERITY } from '../recall-types';

interface PreviewRow { warranty_id: number; serial: string; status: string; model: string; batch: string | null; manufactured_at: string | null; buyer: { name: string; email: string; province: string } | null }
interface NoticeRow { id: number; warranty_id: number; serial: string; model: string; buyer: { name: string; email: string; phone: string | null; province: string | null } | null; sent_at: string | null; seen_at: string | null; acknowledged_at: string | null; resolved_at: string | null }
interface Meta { current_page: number; total: number; per_page: number }

@Component({
  selector: 'app-recall-edit',
  standalone: true,
  imports: [FormsModule, RouterLink, MatCardModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatTableModule, MatPaginatorModule, DmyPipe, DmyHmPipe],
  template: `
    <div class="page">
      <a mat-button routerLink="/admin/recalls"><mat-icon>arrow_back</mat-icon> Recalls</a>
      <div class="row">
        <h1 class="page-title">{{ isNew() ? 'Nuevo recall' : r().title }}</h1>
        @if (!isNew()) {
          <span class="chip {{ sev(r().severity).css }}">{{ sev(r().severity).label }}</span>
          <span class="chip {{ stat(r().status).css }}">{{ stat(r().status).label }}</span>
        }
        <span class="spacer"></span>
        @if (canEdit() && !isNew()) {
          <button mat-button color="warn" (click)="remove()"><mat-icon>delete</mat-icon> Eliminar borrador</button>
          <button mat-flat-button color="warn" (click)="publish()" [disabled]="!counts() || counts()!.warranties === 0"><mat-icon>send</mat-icon> Publicar</button>
        }
        @if (auth.hasRole('owner') && r().status === 'published') { <button mat-stroked-button (click)="close()">Cerrar recall</button> }
      </div>

      @if (editable()) {
        <mat-card><mat-card-content class="stack">
          <mat-form-field><mat-label>Título</mat-label><input matInput [(ngModel)]="form.title" maxlength="200" />@if (err['title']) { <mat-error>{{ err['title'] }}</mat-error> }</mat-form-field>
          <mat-form-field><mat-label>Severidad</mat-label>
            <mat-select [(ngModel)]="form.severity">
              <mat-option value="info">Informativo</mat-option><mat-option value="important">Importante</mat-option>
              <mat-option value="safety">Seguridad (banner destacado hasta que el comprador confirme)</mat-option>
            </mat-select></mat-form-field>
          <mat-form-field><mat-label>Descripción (qué pasa)</mat-label><textarea matInput rows="3" [(ngModel)]="form.description"></textarea></mat-form-field>
          <mat-form-field><mat-label>Instrucciones (qué tiene que hacer el comprador)</mat-label><textarea matInput rows="3" [(ngModel)]="form.instructions"></textarea></mat-form-field>
          <h3>Criterios <span class="muted small">(se combinan: deben cumplirse todos los que completes)</span></h3>
          <div class="grid2">
            <mat-form-field><mat-label>Modelos</mat-label>
              <mat-select multiple [(ngModel)]="criteria.product_model_ids">
                @for (m of models(); track m.id) { <mat-option [value]="m.id">{{ m.name }} ({{ m.sku }})</mat-option> }
              </mat-select></mat-form-field>
            <mat-form-field><mat-label>Lotes (separados por coma)</mat-label><input matInput [(ngModel)]="batchesText" placeholder="2603, 2604" /></mat-form-field>
            <mat-form-field><mat-label>Serie desde</mat-label><input matInput [(ngModel)]="criteria.serial_from" /></mat-form-field>
            <mat-form-field><mat-label>Serie hasta</mat-label><input matInput [(ngModel)]="criteria.serial_to" /></mat-form-field>
            <mat-form-field><mat-label>Fabricado desde</mat-label><input matInput type="date" [(ngModel)]="criteria.manufactured_from" /></mat-form-field>
            <mat-form-field><mat-label>Fabricado hasta</mat-label><input matInput type="date" [(ngModel)]="criteria.manufactured_to" /></mat-form-field>
          </div>
          @if (err['criteria']) { <div class="banner danger">{{ err['criteria'] }}</div> }
          <div class="row"><span class="spacer"></span><button mat-flat-button color="primary" (click)="save()">{{ isNew() ? 'Crear borrador y ver alcance' : 'Guardar y actualizar alcance' }}</button></div>
        </mat-card-content></mat-card>
      } @else if (!isNew()) {
        <mat-card><mat-card-content class="stack">
          <p class="pre">{{ r().description }}</p>
          <p class="pre"><strong>Instrucciones:</strong> {{ r().instructions }}</p>
          <div class="small muted">Criterios: {{ criteriaText() }}</div>
          @if (r().published_at) { <div class="small muted">Publicado el {{ r().published_at | dmyhm }}@if (r().closed_at) { · cerrado el {{ r().closed_at | dmy }} }</div> }
        </mat-card-content></mat-card>
      }

      @if (r().status === 'draft' && !isNew()) {
        <h2>Vista previa del alcance</h2>
        @if (counts(); as c) {
          <div class="stats">
            <div class="stat-card"><div class="n">{{ c.warranties }}</div><div class="muted small">garantías (activas y vencidas)</div></div>
            <div class="stat-card"><div class="n">{{ c.buyers }}</div><div class="muted small">compradores</div></div>
          </div>
        }
        <div class="table-wrap">
          <table mat-table [dataSource]="preview()">
            <ng-container matColumnDef="serial"><th mat-header-cell *matHeaderCellDef>Serie</th><td mat-cell *matCellDef="let p"><code>{{ p.serial }}</code></td></ng-container>
            <ng-container matColumnDef="model"><th mat-header-cell *matHeaderCellDef>Modelo</th><td mat-cell *matCellDef="let p">{{ p.model }}</td></ng-container>
            <ng-container matColumnDef="batch"><th mat-header-cell *matHeaderCellDef>Lote / fabricación</th><td mat-cell *matCellDef="let p">{{ p.batch ?? '—' }} · {{ p.manufactured_at | dmy }}</td></ng-container>
            <ng-container matColumnDef="buyer"><th mat-header-cell *matHeaderCellDef>Comprador</th><td mat-cell *matCellDef="let p">{{ p.buyer?.name }}<div class="small muted">{{ p.buyer?.email }}</div></td></ng-container>
            <ng-container matColumnDef="status"><th mat-header-cell *matHeaderCellDef>Garantía</th><td mat-cell *matCellDef="let p">{{ p.status === 'active' ? 'Activa' : 'Vencida' }}</td></ng-container>
            <tr mat-header-row *matHeaderRowDef="previewCols"></tr>
            <tr mat-row *matRowDef="let row; columns: previewCols"></tr>
          </table>
          @if (preview().length === 0) { <div class="empty small">Ninguna garantía coincide con estos criterios.</div> }
        </div>
        <mat-paginator [length]="previewMeta().total" [pageSize]="previewMeta().per_page" [pageIndex]="previewMeta().current_page - 1" (page)="loadPreview($event)"></mat-paginator>
      }

      @if (r().stats; as s) {
        <h2>Seguimiento</h2>
        <div class="stats">
          <div class="stat-card"><div class="n">{{ s.total }}</div><div class="muted small">alcanzados</div></div>
          <div class="stat-card"><div class="n">{{ s.sent }}</div><div class="muted small">enviados</div></div>
          <div class="stat-card"><div class="n">{{ s.seen }}</div><div class="muted small">vistos</div></div>
          <div class="stat-card"><div class="n">{{ s.acknowledged }}</div><div class="muted small">confirmados</div></div>
          <div class="stat-card"><div class="n">{{ s.resolved }}</div><div class="muted small">resueltos</div></div>
        </div>
        <div class="filters">
          <mat-form-field><mat-label>Mostrar</mat-label>
            <mat-select [(ngModel)]="noticeState" (selectionChange)="loadNotices()">
              <mat-option value="">Todos</mat-option><mat-option value="pending">Sin confirmar</mat-option>
              <mat-option value="acknowledged">Confirmados sin resolver</mat-option><mat-option value="resolved">Resueltos</mat-option>
            </mat-select></mat-form-field>
        </div>
        <div class="table-wrap">
          <table mat-table [dataSource]="notices()">
            <ng-container matColumnDef="buyer"><th mat-header-cell *matHeaderCellDef>Comprador</th><td mat-cell *matCellDef="let n">{{ n.buyer?.name }}<div class="small muted">{{ n.buyer?.email }} @if (n.buyer?.phone) { · {{ n.buyer?.phone }} }</div></td></ng-container>
            <ng-container matColumnDef="product"><th mat-header-cell *matHeaderCellDef>Producto</th><td mat-cell *matCellDef="let n">{{ n.model }}<div class="small"><code>{{ n.serial }}</code></div></td></ng-container>
            <ng-container matColumnDef="sent"><th mat-header-cell *matHeaderCellDef>Enviado</th><td mat-cell *matCellDef="let n">{{ n.sent_at ? (n.sent_at | dmy) : 'En cola' }}</td></ng-container>
            <ng-container matColumnDef="seen"><th mat-header-cell *matHeaderCellDef>Visto</th><td mat-cell *matCellDef="let n">{{ n.seen_at | dmy }}</td></ng-container>
            <ng-container matColumnDef="ack"><th mat-header-cell *matHeaderCellDef>Confirmado</th><td mat-cell *matCellDef="let n">{{ n.acknowledged_at | dmy }}</td></ng-container>
            <ng-container matColumnDef="resolved"><th mat-header-cell *matHeaderCellDef>Resuelto</th>
              <td mat-cell *matCellDef="let n">
                @if (n.resolved_at) { <span class="chip ok">{{ n.resolved_at | dmy }}</span> }
                @if (auth.hasRole('owner')) {
                  <button mat-button (click)="resolve(n, !n.resolved_at)">{{ n.resolved_at ? 'Deshacer' : 'Marcar resuelto' }}</button>
                }
              </td></ng-container>
            <tr mat-header-row *matHeaderRowDef="noticeCols"></tr>
            <tr mat-row *matRowDef="let row; columns: noticeCols"></tr>
          </table>
          @if (notices().length === 0) { <div class="empty small">Sin avisos para este filtro.</div> }
        </div>
        <mat-paginator [length]="noticeMeta().total" [pageSize]="noticeMeta().per_page" [pageIndex]="noticeMeta().current_page - 1" (page)="loadNotices($event)"></mat-paginator>
      }
    </div>
  `,
  styles: [`
    .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 0 16px; } @media (max-width: 700px) { .grid2 { grid-template-columns: 1fr; } }
    h3 { margin: 8px 0 0; }
    mat-form-field { width: 100%; }
    .filters mat-form-field { width: 260px; }
    .stats { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
    .stats .n { font-size: 28px; font-weight: 600; }
  `],
})
export class RecallEditPage implements OnChanges {
  @Input() id = '';
  private http = inject(HttpClient);
  private router = inject(Router);
  private dialog = inject(MatDialog);
  private notify = inject(Notify);
  auth = inject(StaffAuthService);
  r = signal<Recall>({ id: 0, title: '', description: '', instructions: '', severity: 'important', status: 'draft', criteria: {}, published_at: null, closed_at: null, created_at: '', stats: null });
  counts = signal<{ warranties: number; buyers: number } | null>(null);
  models = signal<ProductModel[]>([]);
  preview = signal<PreviewRow[]>([]);
  previewMeta = signal<Meta>({ current_page: 1, total: 0, per_page: 20 });
  notices = signal<NoticeRow[]>([]);
  noticeMeta = signal<Meta>({ current_page: 1, total: 0, per_page: 20 });
  noticeState = '';
  previewCols = ['serial', 'model', 'batch', 'buyer', 'status'];
  noticeCols = ['buyer', 'product', 'sent', 'seen', 'ack', 'resolved'];
  form = { title: '', severity: 'important', description: '', instructions: '' };
  criteria: RecallCriteria = {};
  batchesText = '';
  err: Record<string, string> = {};

  isNew(): boolean {
    return this.id === 'nuevo';
  }

  canEdit(): boolean {
    return this.auth.hasRole('owner') && this.r().status === 'draft';
  }

  editable(): boolean {
    return this.canEdit() || (this.isNew() && this.auth.hasRole('owner'));
  }

  ngOnChanges(): void {
    this.http.get<ProductModel[] | { data: ProductModel[] }>(`${API}/models`).subscribe((m) => this.models.set(Array.isArray(m) ? m : m.data));
    if (!this.isNew()) this.load();
  }

  load(): void {
    this.http.get<{ data: Recall }>(`${API}/recalls/${this.id}`).subscribe((res) => {
      const r = res.data;
      this.r.set(r);
      this.form = { title: r.title, severity: r.severity, description: r.description, instructions: r.instructions };
      this.criteria = { ...r.criteria, product_model_ids: r.criteria.product_model_ids ?? [] };
      this.batchesText = (r.criteria.batches ?? []).join(', ');
      if (r.status === 'draft') {
        this.counts.set(r.counts ?? null);
        this.loadPreview();
      } else {
        this.loadNotices();
      }
    });
  }

  loadPreview(e?: PageEvent): void {
    const params = new HttpParams().set('page', (e?.pageIndex ?? 0) + 1).set('per_page', e?.pageSize ?? 20);
    this.http.get<{ counts: { warranties: number; buyers: number }; data: PreviewRow[]; meta: Meta }>(`${API}/recalls/${this.id}/preview`, { params })
      .subscribe((res) => { this.counts.set(res.counts); this.preview.set(res.data); this.previewMeta.set(res.meta); });
  }

  loadNotices(e?: PageEvent): void {
    let params = new HttpParams().set('page', (e?.pageIndex ?? 0) + 1).set('per_page', e?.pageSize ?? 20);
    if (this.noticeState) params = params.set('state', this.noticeState);
    this.http.get<{ data: NoticeRow[]; meta: Meta }>(`${API}/recalls/${this.id}/notices`, { params })
      .subscribe((res) => { this.notices.set(res.data); this.noticeMeta.set(res.meta); });
  }

  private buildCriteria(): RecallCriteria {
    const c: RecallCriteria = {};
    if (this.criteria.product_model_ids?.length) c.product_model_ids = this.criteria.product_model_ids;
    const batches = this.batchesText.split(',').map((b) => b.trim()).filter(Boolean);
    if (batches.length) c.batches = batches;
    for (const k of ['serial_from', 'serial_to', 'manufactured_from', 'manufactured_to'] as const) {
      if (this.criteria[k]) c[k] = this.criteria[k];
    }
    return c;
  }

  save(): void {
    this.err = {};
    const body = { ...this.form, criteria: this.buildCriteria() };
    const req = this.isNew() ? this.http.post<{ data: Recall }>(`${API}/recalls`, body) : this.http.put<{ data: Recall }>(`${API}/recalls/${this.id}`, body);
    req.subscribe({
      next: (res) => {
        this.notify.ok('Borrador guardado');
        if (this.isNew()) this.router.navigate(['/admin/recalls', res.data.id]);
        else this.load();
      },
      error: (e) => { this.err = apiFieldErrors(e); this.notify.error(e); },
    });
  }

  publish(): void {
    const c = this.counts();
    confirmDialog(this.dialog, {
      title: 'Publicar recall',
      message: `Se va a avisar por mail y en la bandeja a ${c?.buyers ?? 0} compradores (${c?.warranties ?? 0} garantías).\nDespués de publicarlo no vas a poder cambiar los criterios.`,
      confirmText: 'Publicar y enviar',
      danger: true,
      typeToConfirm: 'PUBLICAR',
    }).subscribe((ok) => {
      if (!ok) return;
      this.http.post<{ notices: number }>(`${API}/recalls/${this.id}/publish`, {}).subscribe({
        next: (res) => { this.notify.ok(`Recall publicado: ${res.notices} avisos en cola de envío`); this.load(); },
        error: (e) => this.notify.error(e),
      });
    });
  }

  close(): void {
    confirmDialog(this.dialog, { title: 'Cerrar recall', message: 'El recall deja de mostrarse como activo. El seguimiento queda disponible.', confirmText: 'Cerrar' })
      .subscribe((ok) => ok && this.http.post(`${API}/recalls/${this.id}/close`, {}).subscribe({ next: () => { this.notify.ok('Recall cerrado'); this.load(); }, error: (e) => this.notify.error(e) }));
  }

  remove(): void {
    confirmDialog(this.dialog, { title: 'Eliminar borrador', message: '¿Eliminar este recall en borrador?', confirmText: 'Eliminar', danger: true })
      .subscribe((ok) => ok && this.http.delete(`${API}/recalls/${this.id}`).subscribe({ next: () => this.router.navigate(['/admin/recalls']), error: (e) => this.notify.error(e) }));
  }

  resolve(n: NoticeRow, resolved: boolean): void {
    this.http.patch<{ data: NoticeRow }>(`${API}/recall-notices/${n.id}`, { resolved }).subscribe({
      next: (res) => {
        this.notices.update((l) => l.map((x) => (x.id === n.id ? res.data : x)));
        this.http.get<{ data: Recall }>(`${API}/recalls/${this.id}`).subscribe((x) => this.r.set(x.data));
      },
      error: (e) => this.notify.error(e),
    });
  }

  criteriaText(): string {
    const c = this.r().criteria;
    const parts: string[] = [];
    if (c.product_model_ids?.length) parts.push('modelos: ' + c.product_model_ids.map((id) => this.models().find((m) => m.id === id)?.name ?? `#${id}`).join(', '));
    if (c.batches?.length) parts.push('lotes: ' + c.batches.join(', '));
    if (c.serial_from || c.serial_to) parts.push(`series ${c.serial_from ?? '…'} a ${c.serial_to ?? '…'}`);
    if (c.manufactured_from || c.manufactured_to) parts.push(`fabricados ${c.manufactured_from ?? '…'} a ${c.manufactured_to ?? '…'}`);
    return parts.join(' · ');
  }

  sev(s: string) {
    return SEVERITY[s] ?? { label: s, css: '' };
  }

  stat(s: string) {
    return RECALL_STATUS[s] ?? { label: s, css: '' };
  }
}
