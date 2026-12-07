import { HttpClient } from '@angular/common/http';
import { Component, Input, OnChanges, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { EXTENSION_SOURCE, WARRANTY_STATUS, Warranty } from '../../core/models';
import { StaffAuthService } from '../../core/staff-auth.service';
import { CLAIM_STATUS } from '../../buyer/claim-status';
import { confirmDialog } from '../../shared/confirm.dialog';
import { blobUrl } from '../../shared/download';
import { Notify } from '../../shared/notify';
import { DmyHmPipe, DmyPipe } from '../../shared/pipes';

@Component({
  selector: 'app-admin-warranty-detail',
  standalone: true,
  imports: [FormsModule, RouterLink, MatCardModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, MatSelectModule, DmyPipe, DmyHmPipe],
  template: `
    <div class="page">
      <a mat-button routerLink="/admin/garantias"><mat-icon>arrow_back</mat-icon> Garantías</a>
      @if (w(); as w) {
        <div class="row">
          <h1 class="page-title">{{ w.product_model?.name }} · <code>{{ w.serial }}</code></h1>
          <span class="chip {{ status[w.status].css }}">{{ status[w.status].label }}</span>
        </div>
        <div class="cols">
          <div class="stack">
            <mat-card><mat-card-content>
              <h3>Garantía</h3>
              <div class="kv">
                <span>Compra</span><span>{{ w.purchase_date | dmy }}</span>
                <span>Inicio</span><span>{{ w.warranty_start | dmy }}</span>
                <span>Vencimiento</span><span><strong>{{ w.warranty_end | dmy }}</strong></span>
                <span>Registrada</span><span>{{ w.registered_at | dmyhm }} ({{ w.source }})</span>
                <span>Comercio</span><span>{{ w.retailer_name || '—' }} {{ w.retailer_city }}</span>
                @if (w.serial_number) { <span>Lote</span><span>{{ w.serial_number.batch }} · fabricado {{ w.serial_number.manufactured_at | dmy }}</span> }
                @if (w.reviewer) { <span>Revisó</span><span>{{ w.reviewer.name }} el {{ w.reviewed_at | dmyhm }}</span> }
                @if (w.rejection_reason) { <span>Motivo</span><span>{{ w.rejection_reason }}</span> }
              </div>
              @if (w.review_flags?.length) {
                <div class="row mt">@for (f of w.review_flags; track f.code) { <span class="chip warn">{{ f.label }}</span> }</div>
              }
              <div class="row mt">
                @if (w.status === 'pending_review') {
                  <button mat-flat-button color="primary" (click)="approve()"><mat-icon>check</mat-icon> Aprobar</button>
                  <mat-form-field><mat-label>Motivo de rechazo</mat-label><input matInput [(ngModel)]="reason" /></mat-form-field>
                  <button mat-stroked-button color="warn" (click)="reject()" [disabled]="!reason.trim()">Rechazar</button>
                }
                @if (auth.hasRole('owner') && (w.status === 'active' || w.status === 'pending_review' || w.status === 'expired')) {
                  <button mat-button color="warn" (click)="voidIt()">Anular garantía</button>
                }
              </div>
            </mat-card-content></mat-card>

            <mat-card><mat-card-content>
              <h3>Extensiones</h3>
              @for (e of w.extensions ?? []; track e.id) {
                <div class="small">+{{ e.months }} meses · {{ extSource[e.source] ?? e.source }} @if (e.reference) { · {{ e.reference }} } · {{ e.created_at | dmy }} @if (e.notes) { — {{ e.notes }} }</div>
              } @empty { <div class="muted small">Sin extensiones.</div> }
              @if (w.status === 'active' || w.status === 'expired') {
                <div class="row mt">
                  <mat-form-field class="narrow"><mat-label>Meses</mat-label><input matInput type="number" [(ngModel)]="ext.months" min="1" /></mat-form-field>
                  <mat-form-field><mat-label>Origen</mat-label>
                    <mat-select [(ngModel)]="ext.source">
                      <mat-option value="goodwill">Cortesía</mat-option><mat-option value="promo">Promoción</mat-option><mat-option value="purchase_external">Compra externa</mat-option>
                    </mat-select></mat-form-field>
                  <mat-form-field><mat-label>Referencia</mat-label><input matInput [(ngModel)]="ext.reference" /></mat-form-field>
                  <mat-form-field><mat-label>Notas internas</mat-label><input matInput [(ngModel)]="ext.notes" /></mat-form-field>
                  <button mat-stroked-button (click)="addExtension()" [disabled]="!ext.months || ext.months < 1">Agregar extensión</button>
                </div>
              }
            </mat-card-content></mat-card>

            <mat-card><mat-card-content>
              <h3>Reclamos</h3>
              @for (c of w.claims ?? []; track c.id) {
                <div><a [routerLink]="['/admin/reclamos', c.id]">{{ c.number }}</a> · {{ claimStatus[c.status]?.label }} · {{ c.created_at | dmy }}</div>
              } @empty { <div class="muted small">Sin reclamos.</div> }
              <h3 class="mt">Recalls</h3>
              @for (n of w.recall_notices ?? []; track n.id) {
                <div class="small">{{ n.recall?.title }} · @if (n.resolved_at) { resuelto } @else if (n.acknowledged_at) { confirmado } @else { pendiente }</div>
              } @empty { <div class="muted small">Sin recalls.</div> }
            </mat-card-content></mat-card>
          </div>

          <div class="stack">
            <mat-card><mat-card-content>
              <h3>Comprador</h3>
              @if (w.buyer) {
                <div>{{ w.buyer.name }}</div>
                <div class="small">{{ w.buyer.email }}</div>
                <div class="small muted">{{ w.buyer.city }} {{ w.buyer.province }}</div>
                <a mat-button [routerLink]="['/admin/compradores', w.buyer.id]">Ver comprador</a>
              }
            </mat-card-content></mat-card>
            <mat-card><mat-card-content>
              <h3>Ticket</h3>
              @if (!w.has_receipt) { <div class="muted small">Sin ticket.</div> }
              @else if (receipt()) { <a [href]="receipt()" target="_blank" rel="noopener"><img [src]="receipt()" alt="Ticket" class="receipt" /></a> }
            </mat-card-content></mat-card>
          </div>
        </div>
      }
    </div>
  `,
  styles: [`
    .cols { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; } @media (max-width: 900px) { .cols { grid-template-columns: 1fr; } }
    h3 { margin: 0 0 8px; } .kv { display: grid; grid-template-columns: 140px 1fr; gap: 6px; font-size: 14px; } .kv span:nth-child(odd) { color: var(--wl-muted); }
    .receipt { width: 100%; border-radius: 6px; border: 1px solid var(--wl-border); } .narrow { width: 90px; min-width: 90px !important; }
  `],
})
export class AdminWarrantyDetailPage implements OnChanges {
  @Input() id = '';
  private http = inject(HttpClient);
  private notify = inject(Notify);
  private dialog = inject(MatDialog);
  auth = inject(StaffAuthService);
  status = WARRANTY_STATUS;
  claimStatus = CLAIM_STATUS;
  extSource = EXTENSION_SOURCE;
  w = signal<Warranty | null>(null);
  receipt = signal<string | null>(null);
  reason = '';
  ext = { months: 6, source: 'goodwill', reference: '', notes: '' };

  ngOnChanges(): void {
    this.load();
  }

  load(): void {
    this.http.get<{ data: Warranty }>(`${API}/warranties/${this.id}`).subscribe((r) => {
      this.w.set(r.data);
      if (r.data.has_receipt && !this.receipt()) blobUrl(this.http, `${API}/warranties/${this.id}/receipt`).subscribe((u) => this.receipt.set(u));
    });
  }

  approve(): void {
    this.http.post(`${API}/warranties/${this.id}/approve`, {}).subscribe({ next: () => { this.notify.ok('Aprobada'); this.load(); }, error: (e) => this.notify.error(e) });
  }

  reject(): void {
    this.http.post(`${API}/warranties/${this.id}/reject`, { reason: this.reason }).subscribe({ next: () => { this.notify.ok('Rechazada'); this.load(); }, error: (e) => this.notify.error(e) });
  }

  voidIt(): void {
    confirmDialog(this.dialog, { title: 'Anular garantía', message: 'La garantía deja de ser válida y el número de serie queda libre para un nuevo registro.', danger: true, confirmText: 'Anular' }).subscribe((ok) => {
      if (ok) this.http.post(`${API}/warranties/${this.id}/void`, {}).subscribe({ next: () => this.load(), error: (e) => this.notify.error(e) });
    });
  }

  addExtension(): void {
    this.http.post(`${API}/warranties/${this.id}/extensions`, this.ext).subscribe({
      next: () => { this.notify.ok('Extensión agregada'); this.load(); },
      error: (e) => this.notify.error(e),
    });
  }
}
