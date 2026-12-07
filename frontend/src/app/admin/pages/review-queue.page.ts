import { HttpClient, HttpParams } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { Warranty } from '../../core/models';
import { blobUrl } from '../../shared/download';
import { Notify } from '../../shared/notify';
import { DmyPipe } from '../../shared/pipes';

@Component({
  selector: 'app-review-queue',
  standalone: true,
  imports: [FormsModule, RouterLink, MatCardModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, DmyPipe],
  template: `
    <div class="page">
      <h1 class="page-title">Cola de revisión <span class="muted">({{ total() }})</span></h1>
      @if (loaded() && items().length === 0) {
        <div class="empty"><mat-icon>task_alt</mat-icon><p>No hay registros pendientes de revisión.</p></div>
      }
      <div class="stack">
        @for (w of items(); track w.id) {
          <mat-card>
            <mat-card-content class="item">
              <div class="info stack">
                <div class="row">
                  <strong>{{ w.product_model?.name }}</strong>
                  <code>{{ w.serial }}</code>
                  <a mat-button [routerLink]="['/admin/garantias', w.id]">Ver detalle</a>
                </div>
                <div class="row">
                  @for (f of w.review_flags ?? []; track f.code) { <span class="chip warn">{{ f.label }}</span> }
                </div>
                <div class="small">
                  Comprador: {{ w.buyer?.name }} · {{ w.buyer?.email }} · {{ w.buyer?.province }}<br />
                  Compra: {{ w.purchase_date | dmy }} · Registrado: {{ w.registered_at | dmy }}
                  @if (w.retailer_name) { · Comercio: {{ w.retailer_name }} }
                </div>
                <mat-form-field class="full">
                  <mat-label>Motivo (para rechazar)</mat-label>
                  <input matInput [(ngModel)]="reasons[w.id]" />
                </mat-form-field>
                <div class="row">
                  <button mat-flat-button color="primary" (click)="approve(w)" [disabled]="busy()"><mat-icon>check</mat-icon> Aprobar</button>
                  <button mat-stroked-button color="warn" (click)="reject(w)" [disabled]="busy() || !(reasons[w.id] || '').trim()"><mat-icon>close</mat-icon> Rechazar</button>
                </div>
              </div>
              <div class="receipt">
                @if (!w.has_receipt) { <div class="muted small">Sin ticket</div> }
                @else if (receipts()[w.id]) { <a [href]="receipts()[w.id]" target="_blank" rel="noopener"><img [src]="receipts()[w.id]" alt="Ticket" /></a> }
                @else { <button mat-stroked-button (click)="loadReceipt(w)">Ver ticket</button> }
              </div>
            </mat-card-content>
          </mat-card>
        }
      </div>
    </div>
  `,
  styles: [`
    .item { display: flex; gap: 16px; flex-wrap: wrap; } .info { flex: 1 1 360px; }
    .receipt { width: 240px; display: flex; align-items: center; justify-content: center; }
    .receipt img { width: 240px; max-height: 320px; object-fit: contain; border: 1px solid var(--wl-border); border-radius: 6px; }
  `],
})
export class ReviewQueuePage implements OnInit {
  private http = inject(HttpClient);
  private notify = inject(Notify);
  items = signal<Warranty[]>([]);
  total = signal(0);
  loaded = signal(false);
  busy = signal(false);
  receipts = signal<Record<number, string>>({});
  reasons: Record<number, string> = {};

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    const params = new HttpParams().set('status', 'pending_review').set('per_page', 50);
    this.http.get<{ data: Warranty[]; meta: { total: number } }>(`${API}/warranties`, { params }).subscribe((r) => {
      this.items.set(r.data);
      this.total.set(r.meta.total);
      this.loaded.set(true);
      r.data.filter((w) => w.has_receipt).slice(0, 10).forEach((w) => this.loadReceipt(w));
    });
  }

  loadReceipt(w: Warranty): void {
    blobUrl(this.http, `${API}/warranties/${w.id}/receipt`).subscribe((u) => this.receipts.update((r) => ({ ...r, [w.id]: u })));
  }

  approve(w: Warranty): void {
    this.act(this.http.post(`${API}/warranties/${w.id}/approve`, {}), 'Registro aprobado');
  }

  reject(w: Warranty): void {
    this.act(this.http.post(`${API}/warranties/${w.id}/reject`, { reason: this.reasons[w.id] }), 'Registro rechazado');
  }

  private act(req: ReturnType<HttpClient['post']>, msg: string): void {
    this.busy.set(true);
    req.subscribe({
      next: () => { this.busy.set(false); this.notify.ok(msg); this.load(); },
      error: (e) => { this.busy.set(false); this.notify.error(e); },
    });
  }
}
