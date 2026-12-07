import { HttpClient } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { Router, RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { apiErrorMessage } from '../../core/errors';
import { WARRANTY_STATUS, Warranty } from '../../core/models';
import { DmyPipe } from '../../shared/pipes';
import { SafetyBannerComponent } from '../safety-banner.component';

@Component({
  selector: 'app-warranties',
  standalone: true,
  imports: [RouterLink, MatCardModule, MatButtonModule, MatIconModule, MatProgressBarModule, DmyPipe, SafetyBannerComponent],
  template: `
    <div class="page-narrow">
      <app-safety-banner />
      <div class="row">
        <h1 class="page-title">Mis garantías</h1>
        <span class="spacer"></span>
        <a mat-stroked-button routerLink="/registrar"><mat-icon>add</mat-icon> Registrar</a>
      </div>
      @if (error()) { <div class="banner danger">{{ error() }}</div> }
      @if (loaded() && items().length === 0) {
        <div class="empty">
          <mat-icon>verified_user</mat-icon>
          <p>Todavía no registraste productos.</p>
          <a mat-flat-button class="brand-btn" routerLink="/registrar">Registrar mi primer producto</a>
        </div>
      }
      <div class="stack">
        @for (w of items(); track w.id) {
          <mat-card class="card">
            <a class="link" [routerLink]="['/garantias', w.id]">
              <div class="row">
                @if (w.product_model?.image_url) { <img [src]="w.product_model?.image_url" alt="" class="thumb" /> }
                <div class="spacer">
                  <div class="name">{{ w.product_model?.name }}</div>
                  <div class="muted small">Serie {{ w.serial }}</div>
                </div>
                <span class="chip {{ status[w.status].css }}">{{ status[w.status].label }}</span>
              </div>
              @if (openRecalls(w).length) {
                <div class="banner danger recall"><mat-icon>warning</mat-icon><span>Aviso de seguridad: {{ openRecalls(w)[0].recall?.title }}</span></div>
              }
              @if (w.status === 'active' && w.days_remaining !== null) {
                <mat-progress-bar mode="determinate" [value]="progress(w)" [class.ending]="w.days_remaining <= 30" />
                <div class="row small mt-s">
                  <span>Vence el <strong>{{ w.warranty_end | dmy }}</strong></span>
                  <span class="spacer"></span>
                  <span [class.warn-text]="w.days_remaining <= 30">{{ w.days_remaining }} días</span>
                </div>
              }
              @if (w.status === 'expired') { <div class="small muted">Venció el {{ w.warranty_end | dmy }}</div> }
              @if (w.status === 'pending_review') { <div class="small muted">Estamos revisando tu registro. Te avisamos por mail.</div> }
              @if (w.status === 'rejected') { <div class="small">Motivo: {{ w.rejection_reason }}</div> }
            </a>
            @if (w.status === 'active' || w.status === 'expired') {
              <div class="actions">
                <button mat-button (click)="problem(w)"><mat-icon>report_problem</mat-icon> Tengo un problema</button>
              </div>
            }
          </mat-card>
        }
      </div>
    </div>
  `,
  styles: [`
    .card { padding: 12px; } .link { color: inherit; text-decoration: none; display: flex; flex-direction: column; gap: 8px; }
    .thumb { width: 52px; height: 52px; object-fit: cover; border-radius: 8px; } .name { font-weight: 500; }
    .mt-s { margin-top: 4px; } .warn-text { color: var(--wl-warn); font-weight: 500; }
    .recall { margin: 0; padding: 8px; font-size: 13px; align-items: center; }
    .actions { border-top: 1px solid var(--wl-border); margin-top: 8px; padding-top: 4px; }
    ::ng-deep .ending .mdc-linear-progress__bar-inner { border-color: var(--wl-warn) !important; }
  `],
})
export class WarrantiesPage implements OnInit {
  private http = inject(HttpClient);
  private router = inject(Router);
  status = WARRANTY_STATUS;
  items = signal<Warranty[]>([]);
  loaded = signal(false);
  error = signal<string | null>(null);

  ngOnInit(): void {
    this.http.get<{ data: Warranty[] }>(`${API}/buyer/warranties`).subscribe({
      next: (r) => { this.items.set(r.data); this.loaded.set(true); },
      error: (e) => { this.error.set(apiErrorMessage(e)); this.loaded.set(true); },
    });
  }

  progress(w: Warranty): number {
    if (!w.total_days || w.days_remaining === null) return 0;
    return Math.max(0, Math.min(100, (w.days_remaining / w.total_days) * 100));
  }

  openRecalls(w: Warranty) {
    return (w.recall_notices ?? []).filter((n) => !n.resolved_at && n.recall?.status === 'published');
  }

  problem(w: Warranty): void {
    this.router.navigate(['/reclamos/nuevo'], { queryParams: { garantia: w.id } });
  }
}
