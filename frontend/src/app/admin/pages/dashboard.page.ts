import { HttpClient, HttpParams } from '@angular/common/http';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatButtonToggleModule } from '@angular/material/button-toggle';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { fmtDate } from '../../core/format';
import { ProductModel } from '../../core/models';
import { BarItem, BarListComponent } from '../../shared/bar-list.component';
import { SEVERITY } from '../recall-types';

interface Dashboard {
  range: { from: string; to: string };
  registrations_per_day: { date: string; count: number }[];
  registrations_total: number;
  active: number;
  expiring_30: number;
  review_pending: number;
  buyers_by_model: { model: string; buyers: number }[];
  buyers_by_province: { province: string; buyers: number }[];
  open_claims_by_status: { status: string; label: string; count: number }[];
  avg_first_response_hours: number | null;
  avg_close_days: number | null;
  top_categories: { category: string; claims: number }[];
  claim_rate_by_model: { model: string; warranties: number; claims: number; rate: number }[];
  active_recalls: { id: number; title: string; severity: string; stats: { total: number; sent: number; seen: number; acknowledged: number; resolved: number } }[];
}

function isoDaysAgo(n: number): string {
  const d = new Date();
  d.setDate(d.getDate() - n);
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

@Component({
  selector: 'app-dashboard',
  standalone: true,
  imports: [FormsModule, RouterLink, MatCardModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule, MatButtonToggleModule, MatIconModule, MatProgressBarModule, BarListComponent],
  template: `
    <div class="page wide">
      <h1 class="page-title">Dashboard</h1>
      <div class="filters">
        <mat-button-toggle-group [(ngModel)]="preset" (change)="applyPreset()" aria-label="Período">
          <mat-button-toggle value="7">7 días</mat-button-toggle>
          <mat-button-toggle value="30">30 días</mat-button-toggle>
          <mat-button-toggle value="90">90 días</mat-button-toggle>
          <mat-button-toggle value="365">12 meses</mat-button-toggle>
        </mat-button-toggle-group>
        <mat-form-field><mat-label>Desde</mat-label><input matInput type="date" [(ngModel)]="from" (change)="preset = ''; load()" /></mat-form-field>
        <mat-form-field><mat-label>Hasta</mat-label><input matInput type="date" [(ngModel)]="to" (change)="preset = ''; load()" /></mat-form-field>
        <mat-form-field><mat-label>Modelo</mat-label>
          <mat-select [(ngModel)]="modelId" (selectionChange)="load()">
            <mat-option [value]="null">Todos</mat-option>
            @for (m of models(); track m.id) { <mat-option [value]="m.id">{{ m.name }}</mat-option> }
          </mat-select></mat-form-field>
      </div>

      @if (d(); as d) {
        <div class="kpis">
          <div class="stat-card"><div class="label">Registros en el período</div><div class="value">{{ d.registrations_total }}</div></div>
          <a class="stat-card link" routerLink="/admin/garantias" [queryParams]="{ status: 'active' }"><div class="label">Garantías activas</div><div class="value">{{ d.active }}</div></a>
          <a class="stat-card link" routerLink="/admin/garantias" [queryParams]="{ expiring_in_days: 30 }"><div class="label">Vencen en 30 días</div><div class="value">{{ d.expiring_30 }}</div></a>
          <a class="stat-card link" routerLink="/admin/revision"><div class="label">Cola de revisión</div><div class="value">{{ d.review_pending }}</div></a>
          <div class="stat-card"><div class="label">Primera respuesta promedio</div><div class="value">{{ d.avg_first_response_hours !== null ? d.avg_first_response_hours + ' h' : '—' }}</div></div>
          <div class="stat-card"><div class="label">Cierre promedio</div><div class="value">{{ d.avg_close_days !== null ? d.avg_close_days + ' días' : '—' }}</div></div>
        </div>

        <mat-card class="full"><mat-card-content>
          <h3>Registros por día</h3>
          <div class="cols-chart" role="img" [attr.aria-label]="'Registros por día: ' + d.registrations_total + ' en total'">
            @for (p of d.registrations_per_day; track p.date) {
              <div class="col" [title]="fmt(p.date) + ': ' + p.count + (p.count === 1 ? ' registro' : ' registros')">
                <div class="bar" [style.height.%]="(p.count / maxDay()) * 100"></div>
              </div>
            }
          </div>
          <div class="axis small muted"><span>{{ fmt(d.range.from) }}</span><span>máx. {{ maxDay() }} por día</span><span>{{ fmt(d.range.to) }}</span></div>
        </mat-card-content></mat-card>

        <div class="grid">
          <mat-card><mat-card-content>
            <div class="row"><h3>Compradores por modelo</h3><span class="spacer"></span><button mat-button (click)="tables.set(!tables())">{{ tables() ? 'Ver gráfico' : 'Ver tabla' }}</button></div>
            @if (tables()) {
              <table class="simple"><tr><th>Modelo</th><th>Compradores</th></tr>@for (r of d.buyers_by_model; track r.model) { <tr><td>{{ r.model }}</td><td>{{ r.buyers }}</td></tr> }</table>
            } @else { <app-bar-list label="Compradores por modelo" [items]="byModel()" /> }
          </mat-card-content></mat-card>
          <mat-card><mat-card-content>
            <div class="row"><h3>Compradores por provincia</h3><span class="spacer"></span><button mat-button (click)="tables.set(!tables())">{{ tables() ? 'Ver gráfico' : 'Ver tabla' }}</button></div>
            @if (tables()) {
              <table class="simple"><tr><th>Provincia</th><th>Compradores</th></tr>@for (r of d.buyers_by_province; track r.province) { <tr><td>{{ r.province }}</td><td>{{ r.buyers }}</td></tr> }</table>
            } @else { <app-bar-list label="Compradores por provincia" [items]="byProvince()" /> }
          </mat-card-content></mat-card>
          <mat-card><mat-card-content>
            <h3>Reclamos abiertos por estado</h3>
            <app-bar-list label="Reclamos abiertos por estado" [items]="openClaims()" />
            <a mat-button routerLink="/admin/reclamos">Ir al tablero</a>
          </mat-card-content></mat-card>
          <mat-card><mat-card-content>
            <h3>Top categorías de problema <span class="muted small">(período)</span></h3>
            <app-bar-list label="Top categorías" [items]="topCategories()" />
          </mat-card-content></mat-card>
          <mat-card><mat-card-content>
            <h3>Tasa de reclamos por modelo</h3>
            <table class="simple">
              <tr><th>Modelo</th><th>Garantías</th><th>Reclamos</th><th>Tasa</th></tr>
              @for (r of d.claim_rate_by_model; track r.model) { <tr><td>{{ r.model }}</td><td>{{ r.warranties }}</td><td>{{ r.claims }}</td><td>{{ r.rate }} %</td></tr> }
              @empty { <tr><td colspan="4" class="muted">Sin datos.</td></tr> }
            </table>
          </mat-card-content></mat-card>
          <mat-card><mat-card-content>
            <h3>Recalls activos</h3>
            @for (r of d.active_recalls; track r.id) {
              <a class="recall" [routerLink]="['/admin/recalls', r.id]">
                <div class="row"><strong>{{ r.title }}</strong><span class="spacer"></span><span class="chip {{ sev(r.severity).css }}">{{ sev(r.severity).label }}</span></div>
                <div class="small muted">{{ r.stats.total }} avisos · {{ r.stats.seen }} vistos · {{ r.stats.acknowledged }} confirmados · {{ r.stats.resolved }} resueltos</div>
                <mat-progress-bar mode="determinate" [value]="r.stats.total ? (r.stats.resolved / r.stats.total) * 100 : 0" aria-label="Resueltos"></mat-progress-bar>
              </a>
            } @empty { <div class="muted small">No hay recalls activos.</div> }
          </mat-card-content></mat-card>
        </div>
      }
    </div>
  `,
  styles: [`
    .wide { max-width: 1400px; }
    .kpis { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 12px; margin-bottom: 16px; }
    .stat-card.link { text-decoration: none; color: inherit; } .stat-card.link:hover { border-color: var(--brand-color); }
    .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(420px, 1fr)); gap: 16px; margin-top: 16px; }
    @media (max-width: 600px) { .grid { grid-template-columns: 1fr; } }
    h3 { margin: 0 0 12px; }
    .cols-chart { display: flex; align-items: flex-end; gap: 2px; height: 160px; border-bottom: 1px solid var(--wl-border); }
    .cols-chart .col { flex: 1; height: 100%; display: flex; align-items: flex-end; cursor: default; }
    .cols-chart .col:hover { background: #f5f5f4; }
    .cols-chart .bar { width: 100%; background: var(--chart-color, #c2410c); border-radius: 4px 4px 0 0; min-height: 0; }
    .axis { display: flex; justify-content: space-between; margin-top: 4px; }
    table.simple { width: 100%; border-collapse: collapse; font-size: 13px; }
    table.simple th { text-align: left; color: var(--wl-muted); font-weight: 500; }
    table.simple th, table.simple td { padding: 4px 6px; border-bottom: 1px solid var(--wl-border); }
    .recall { display: block; color: inherit; text-decoration: none; padding: 8px 0; border-bottom: 1px solid var(--wl-border); }
  `],
})
export class DashboardPage implements OnInit {
  private http = inject(HttpClient);
  d = signal<Dashboard | null>(null);
  models = signal<ProductModel[]>([]);
  tables = signal(false);
  preset = '30';
  from = isoDaysAgo(29);
  to = isoDaysAgo(0);
  modelId: number | null = null;

  maxDay = computed(() => Math.max(1, ...(this.d()?.registrations_per_day ?? []).map((p) => p.count)));
  byModel = computed<BarItem[]>(() => (this.d()?.buyers_by_model ?? []).map((r) => ({ label: r.model, value: r.buyers })));
  byProvince = computed<BarItem[]>(() => (this.d()?.buyers_by_province ?? []).map((r) => ({ label: r.province, value: r.buyers })));
  openClaims = computed<BarItem[]>(() => (this.d()?.open_claims_by_status ?? []).map((r) => ({ label: r.label, value: r.count })));
  topCategories = computed<BarItem[]>(() => (this.d()?.top_categories ?? []).map((r) => ({ label: r.category, value: r.claims })));

  ngOnInit(): void {
    this.http.get<ProductModel[]>(`${API}/models`).subscribe((m) => this.models.set(m));
    this.load();
  }

  applyPreset(): void {
    if (!this.preset) return;
    this.from = isoDaysAgo(Number(this.preset) - 1);
    this.to = isoDaysAgo(0);
    this.load();
  }

  load(): void {
    let params = new HttpParams();
    if (this.from) params = params.set('from', this.from);
    if (this.to) params = params.set('to', this.to);
    if (this.modelId) params = params.set('model_id', this.modelId);
    this.http.get<Dashboard>(`${API}/dashboard`, { params }).subscribe((d) => this.d.set(d));
  }

  fmt(iso: string): string {
    return fmtDate(iso);
  }

  sev(s: string) {
    return SEVERITY[s] ?? { label: s, css: '' };
  }
}
