import { HttpClient, HttpParams } from '@angular/common/http';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatButtonToggleModule } from '@angular/material/button-toggle';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatTableModule } from '@angular/material/table';
import { Router, RouterLink } from '@angular/router';
import { CLAIM_STATUS } from '../../buyer/claim-status';
import { API } from '../../core/config';
import { Claim, ServiceCenter } from '../../core/models';
import { StaffAuthService } from '../../core/staff-auth.service';
import { DmyPipe } from '../../shared/pipes';

const BOARD = ['submitted', 'in_review', 'approved', 'in_repair', 'ready', 'rejected', 'closed'];

@Component({
  selector: 'app-admin-claims',
  standalone: true,
  imports: [FormsModule, RouterLink, MatButtonToggleModule, MatTableModule, MatFormFieldModule, MatSelectModule, MatInputModule, MatButtonModule, MatIconModule, DmyPipe],
  template: `
    <div class="page wide">
      <div class="row">
        <h1 class="page-title">Reclamos</h1>
        <span class="spacer"></span>
        <mat-button-toggle-group [(ngModel)]="view" aria-label="Vista">
          <mat-button-toggle value="board"><mat-icon>view_kanban</mat-icon> Tablero</mat-button-toggle>
          <mat-button-toggle value="list"><mat-icon>list</mat-icon> Lista</mat-button-toggle>
        </mat-button-toggle-group>
      </div>
      <div class="filters">
        <mat-form-field><mat-label>Número</mat-label><input matInput [(ngModel)]="f.q" (keyup.enter)="load()" /></mat-form-field>
        @if (!auth.hasRole('technician')) {
          <mat-form-field><mat-label>Service técnico</mat-label>
            <mat-select [(ngModel)]="f.service_center_id" (selectionChange)="load()">
              <mat-option value="">Todos</mat-option>
              @for (c of centers(); track c.id) { <mat-option [value]="c.id">{{ c.name }}</mat-option> }
            </mat-select></mat-form-field>
        }
        <mat-form-field><mat-label>Garantía</mat-label>
          <mat-select [(ngModel)]="f.in_warranty" (selectionChange)="load()">
            <mat-option value="">Todos</mat-option><mat-option value="1">En garantía</mat-option><mat-option value="0">Fuera de garantía</mat-option>
          </mat-select></mat-form-field>
        <mat-form-field><mat-label>Desde</mat-label><input matInput type="date" [(ngModel)]="f.from" (change)="load()" /></mat-form-field>
        <mat-form-field><mat-label>Hasta</mat-label><input matInput type="date" [(ngModel)]="f.to" (change)="load()" /></mat-form-field>
      </div>

      @if (loaded() && items().length === 0) {
        <div class="empty"><mat-icon>build</mat-icon><p>No hay reclamos con estos filtros.</p></div>
      } @else if (view === 'board') {
        <div class="board">
          @for (col of columns(); track col.status) {
            <div class="col">
              <div class="col-head"><span class="chip {{ st(col.status).css }}">{{ st(col.status).label }}</span> <span class="muted">{{ col.items.length }}</span></div>
              @for (c of col.items; track c.id) {
                <a class="card" [routerLink]="['/admin/reclamos', c.id]">
                  <div class="row"><strong>{{ c.number }}</strong><span class="spacer"></span>@if (!c.in_warranty) { <span class="chip warn">Fuera</span> }</div>
                  <div class="small">{{ c.warranty?.product_model?.name }}</div>
                  <div class="small muted">{{ c.problem_category?.label }}</div>
                  <div class="small muted">{{ c.service_center?.name ?? 'Sin asignar' }} · {{ c.created_at | dmy }}</div>
                </a>
              }
            </div>
          }
        </div>
      } @else {
        <div class="table-wrap">
          <table mat-table [dataSource]="items()">
            <ng-container matColumnDef="number"><th mat-header-cell *matHeaderCellDef>Número</th><td mat-cell *matCellDef="let c"><strong>{{ c.number }}</strong></td></ng-container>
            <ng-container matColumnDef="product"><th mat-header-cell *matHeaderCellDef>Producto</th><td mat-cell *matCellDef="let c">{{ c.warranty?.product_model?.name }}<div class="small muted">{{ c.problem_category?.label }}</div></td></ng-container>
            <ng-container matColumnDef="buyer"><th mat-header-cell *matHeaderCellDef>Comprador</th><td mat-cell *matCellDef="let c">{{ c.buyer?.name }}<div class="small muted">{{ c.buyer?.province }}</div></td></ng-container>
            <ng-container matColumnDef="center"><th mat-header-cell *matHeaderCellDef>Service</th><td mat-cell *matCellDef="let c">{{ c.service_center?.name ?? '—' }}</td></ng-container>
            <ng-container matColumnDef="date"><th mat-header-cell *matHeaderCellDef>Inicio</th><td mat-cell *matCellDef="let c">{{ c.created_at | dmy }}</td></ng-container>
            <ng-container matColumnDef="status"><th mat-header-cell *matHeaderCellDef>Estado</th>
              <td mat-cell *matCellDef="let c"><span class="chip {{ st(c.status).css }}">{{ st(c.status).label }}</span> @if (!c.in_warranty) { <span class="chip warn">Fuera de garantía</span> }</td></ng-container>
            <tr mat-header-row *matHeaderRowDef="cols"></tr>
            <tr mat-row *matRowDef="let row; columns: cols" class="clickable-row" (click)="open(row)"></tr>
          </table>
        </div>
      }
    </div>
  `,
  styles: [`
    .wide { max-width: 1600px; }
    .board { display: grid; grid-template-columns: repeat(7, minmax(200px, 1fr)); gap: 12px; overflow-x: auto; padding-bottom: 8px; }
    .col { background: #f5f5f4; border-radius: 8px; padding: 8px; display: flex; flex-direction: column; gap: 8px; min-height: 120px; }
    .col-head { display: flex; justify-content: space-between; align-items: center; padding: 4px; }
    .card { background: #fff; border-radius: 6px; padding: 8px 10px; border: 1px solid var(--wl-border); color: inherit; text-decoration: none; display: flex; flex-direction: column; gap: 2px; }
    .card:hover { border-color: var(--brand-color); }
  `],
})
export class AdminClaimsPage implements OnInit {
  private http = inject(HttpClient);
  private router = inject(Router);
  auth = inject(StaffAuthService);
  view: 'board' | 'list' = 'board';
  cols = ['number', 'product', 'buyer', 'center', 'date', 'status'];
  items = signal<Claim[]>([]);
  centers = signal<ServiceCenter[]>([]);
  loaded = signal(false);
  f = { q: '', service_center_id: '', in_warranty: '', from: '', to: '' };
  columns = computed(() => BOARD.map((status) => ({ status, items: this.items().filter((c) => c.status === status) })));

  ngOnInit(): void {
    if (!this.auth.hasRole('technician')) this.http.get<ServiceCenter[]>(`${API}/service-centers`).subscribe((c) => this.centers.set(c));
    this.load();
  }

  load(): void {
    let params = new HttpParams().set('per_page', 100);
    for (const [k, v] of Object.entries(this.f)) if (v !== '') params = params.set(k, String(v));
    this.http.get<{ data: Claim[] }>(`${API}/claims`, { params }).subscribe((r) => { this.items.set(r.data); this.loaded.set(true); });
  }

  st(s: string) {
    return CLAIM_STATUS[s] ?? { label: s, css: '' };
  }

  open(c: Claim): void {
    this.router.navigate(['/admin/reclamos', c.id]);
  }
}
