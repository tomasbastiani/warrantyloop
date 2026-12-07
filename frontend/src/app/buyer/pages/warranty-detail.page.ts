import { HttpClient } from '@angular/common/http';
import { Component, Input, OnChanges, OnDestroy, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { Router, RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { apiErrorMessage } from '../../core/errors';
import { EXTENSION_SOURCE, WARRANTY_STATUS, Warranty } from '../../core/models';
import { blobUrl } from '../../shared/download';
import { Notify } from '../../shared/notify';
import { DmyPipe } from '../../shared/pipes';
import { CLAIM_STATUS } from '../claim-status';
import { BrandThemeService } from '../brand-theme.service';

@Component({
  selector: 'app-warranty-detail',
  standalone: true,
  imports: [RouterLink, MatCardModule, MatButtonModule, MatIconModule, MatProgressBarModule, DmyPipe],
  template: `
    <div class="page-narrow stack">
      <a mat-button routerLink="/garantias" class="back"><mat-icon>arrow_back</mat-icon> Mis garantías</a>
      @if (error()) { <div class="banner danger">{{ error() }}</div> }
      @if (w(); as w) {
        <div class="row">
          @if (w.product_model?.image_url) { <img [src]="w.product_model?.image_url" alt="" class="thumb" /> }
          <div class="spacer"><h1 class="title">{{ w.product_model?.name }}</h1><div class="muted small">Serie {{ w.serial }}</div></div>
          <span class="chip {{ status[w.status].css }}">{{ status[w.status].label }}</span>
        </div>

        @for (n of w.recall_notices ?? []; track n.id) {
          @if (n.recall && !n.resolved_at) {
            <div class="banner" [class.danger]="n.recall.severity === 'safety'" [class.warn]="n.recall.severity === 'important'" [class.info]="n.recall.severity === 'info'">
              <mat-icon>campaign</mat-icon>
              <div class="spacer">
                <strong>{{ n.recall.title }}</strong>
                <p class="pre">{{ n.recall.description }}</p>
                <p class="pre"><strong>Qué tenés que hacer:</strong> {{ n.recall.instructions }}</p>
                @if (!n.acknowledged_at) { <button mat-flat-button color="warn" (click)="ack(n.id)">Leí el aviso</button> }
                @else { <span class="small">Confirmaste la lectura el {{ n.acknowledged_at | dmy }}</span> }
              </div>
            </div>
          }
        }

        <mat-card>
          <mat-card-content class="stack">
            <div class="grid">
              <div><div class="muted small">Fecha de compra</div>{{ w.purchase_date | dmy }}</div>
              <div><div class="muted small">Inicio de la garantía</div>{{ w.warranty_start | dmy }}</div>
              <div><div class="muted small">Vencimiento</div><strong>{{ w.warranty_end | dmy }}</strong></div>
              @if (w.status === 'active') { <div><div class="muted small">Días restantes</div>{{ w.days_remaining }}</div> }
              @if (w.retailer_name) { <div><div class="muted small">Comercio</div>{{ w.retailer_name }}@if (w.retailer_city) {, {{ w.retailer_city }}}</div> }
            </div>
            @if (w.status === 'pending_review') { <div class="banner warn">Estamos revisando tu registro. Te avisamos por mail.</div> }
            @if (w.status === 'rejected') { <div class="banner danger">Registro rechazado: {{ w.rejection_reason }}</div> }
            @if (w.status === 'active' || w.status === 'expired') {
              <button mat-flat-button class="brand-btn" (click)="problem()"><mat-icon>report_problem</mat-icon> Tengo un problema</button>
            }
          </mat-card-content>
        </mat-card>

        @if (w.extensions?.length) {
          <mat-card><mat-card-content>
            <h3>Extensiones</h3>
            @for (e of w.extensions; track e.id) { <div class="small">+{{ e.months }} meses · {{ extSource[e.source] ?? e.source }} · {{ e.created_at | dmy }}</div> }
          </mat-card-content></mat-card>
        }

        @if (w.status === 'active' && theme.brand()?.extension_offer_url) {
          <mat-card><mat-card-content>
            <h3>Extendé tu garantía</h3>
            <p class="small">{{ theme.brand()?.extension_offer_text }}</p>
            <a mat-stroked-button [href]="theme.brand()?.extension_offer_url" target="_blank" rel="noopener">Ver la oferta</a>
            <a mat-button routerLink="/puntos">Canjear puntos</a>
          </mat-card-content></mat-card>
        }

        @if (w.claims?.length) {
          <mat-card><mat-card-content>
            <h3>Reclamos</h3>
            @for (c of w.claims; track c.id) {
              <a class="claim" [routerLink]="['/reclamos', c.id]">{{ c.number }} · {{ claimStatus[c.status]?.label ?? c.status }} · {{ c.created_at | dmy }}</a>
            }
          </mat-card-content></mat-card>
        }

        @if (w.has_receipt) {
          <mat-card><mat-card-content>
            <h3>Ticket de compra</h3>
            @if (receipt()) { <img [src]="receipt()" alt="Ticket de compra" class="receipt" /> }
            @else { <button mat-stroked-button (click)="loadReceipt()"><mat-icon>receipt_long</mat-icon> Ver ticket</button> }
          </mat-card-content></mat-card>
        }

        @if (theme.brand()?.warranty_terms_text) {
          <mat-card><mat-card-content>
            <h3>Condiciones de la garantía</h3>
            <p class="small pre">{{ theme.brand()?.warranty_terms_text }}</p>
          </mat-card-content></mat-card>
        }
      } @else if (!error()) {
        <mat-progress-bar mode="indeterminate" />
      }
    </div>
  `,
  styles: [`
    .back { align-self: flex-start; } .title { font-size: 20px; margin: 0; }
    .thumb { width: 56px; height: 56px; object-fit: cover; border-radius: 8px; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    h3 { margin: 0 0 8px; font-size: 16px; } .receipt { width: 100%; border-radius: 8px; }
    .claim { display: block; padding: 4px 0; }
    .banner p { margin: 6px 0; }
  `],
})
export class WarrantyDetailPage implements OnChanges, OnDestroy {
  @Input() id = '';
  private http = inject(HttpClient);
  private router = inject(Router);
  private notify = inject(Notify);
  theme = inject(BrandThemeService);
  status = WARRANTY_STATUS;
  claimStatus = CLAIM_STATUS;
  extSource = EXTENSION_SOURCE;
  w = signal<Warranty | null>(null);
  error = signal<string | null>(null);
  receipt = signal<string | null>(null);

  ngOnChanges(): void {
    this.load();
  }

  ngOnDestroy(): void {
    const r = this.receipt();
    if (r) URL.revokeObjectURL(r);
  }

  load(): void {
    this.http.get<{ data: Warranty }>(`${API}/buyer/warranties/${this.id}`).subscribe({
      next: (r) => this.w.set(r.data),
      error: (e) => this.error.set(apiErrorMessage(e)),
    });
  }

  loadReceipt(): void {
    blobUrl(this.http, `${API}/buyer/warranties/${this.id}/receipt`).subscribe({ next: (u) => this.receipt.set(u), error: (e) => this.notify.error(e) });
  }

  ack(noticeId: number): void {
    this.http.post(`${API}/buyer/recall-notices/${noticeId}/acknowledge`, {}).subscribe({ next: () => { this.load(); window.dispatchEvent(new Event('wl:recall-ack')); }, error: (e) => this.notify.error(e) });
  }

  problem(): void {
    this.router.navigate(['/reclamos/nuevo'], { queryParams: { garantia: this.id } });
  }
}
