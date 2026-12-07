import { HttpClient, HttpParams } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatSelectModule } from '@angular/material/select';
import { MatTableModule } from '@angular/material/table';
import { ActivatedRoute, Router } from '@angular/router';
import { API } from '../../core/config';
import { PROVINCES, Paginated, ProductModel, WARRANTY_STATUS, Warranty } from '../../core/models';
import { DmyPipe } from '../../shared/pipes';

@Component({
  selector: 'app-admin-warranties',
  standalone: true,
  imports: [FormsModule, MatTableModule, MatPaginatorModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule, MatIconModule, DmyPipe],
  template: `
    <div class="page">
      <h1 class="page-title">Garantías</h1>
      <div class="filters">
        <mat-form-field><mat-label>Serie o mail</mat-label><input matInput [(ngModel)]="f.q" (keyup.enter)="load(0)" /></mat-form-field>
        <mat-form-field><mat-label>Estado</mat-label>
          <mat-select [(ngModel)]="f.status" (selectionChange)="load(0)">
            <mat-option value="">Todos</mat-option>
            @for (s of statuses; track s[0]) { <mat-option [value]="s[0]">{{ s[1].label }}</mat-option> }
          </mat-select></mat-form-field>
        <mat-form-field><mat-label>Modelo</mat-label>
          <mat-select [(ngModel)]="f.model" (selectionChange)="load(0)">
            <mat-option value="">Todos</mat-option>
            @for (m of models(); track m.id) { <mat-option [value]="m.id">{{ m.name }}</mat-option> }
          </mat-select></mat-form-field>
        <mat-form-field><mat-label>Provincia</mat-label>
          <mat-select [(ngModel)]="f.province" (selectionChange)="load(0)">
            <mat-option value="">Todas</mat-option>
            @for (p of provinces; track p) { <mat-option [value]="p">{{ p }}</mat-option> }
          </mat-select></mat-form-field>
        <mat-form-field><mat-label>Registradas desde</mat-label><input matInput type="date" [(ngModel)]="f.from" (change)="load(0)" /></mat-form-field>
        <mat-form-field><mat-label>Hasta</mat-label><input matInput type="date" [(ngModel)]="f.to" (change)="load(0)" /></mat-form-field>
        <mat-form-field><mat-label>Vencen en (días)</mat-label><input matInput type="number" [(ngModel)]="f.expiring_in_days" (keyup.enter)="load(0)" /></mat-form-field>
        <button mat-stroked-button (click)="load(0)">Filtrar</button>
        <button mat-button (click)="clear()">Limpiar</button>
      </div>
      @if (loaded() && rows().length === 0) {
        <div class="empty"><mat-icon>verified</mat-icon><p>No hay garantías con estos filtros.</p></div>
      } @else {
        <div class="table-wrap">
          <table mat-table [dataSource]="rows()">
            <ng-container matColumnDef="model"><th mat-header-cell *matHeaderCellDef>Producto</th>
              <td mat-cell *matCellDef="let w">{{ w.product_model?.name }}<div class="muted small"><code>{{ w.serial }}</code></div></td></ng-container>
            <ng-container matColumnDef="buyer"><th mat-header-cell *matHeaderCellDef>Comprador</th>
              <td mat-cell *matCellDef="let w">{{ w.buyer?.name ?? 'Anónimo' }}<div class="muted small">{{ w.buyer?.province }}</div></td></ng-container>
            <ng-container matColumnDef="purchase"><th mat-header-cell *matHeaderCellDef>Compra</th><td mat-cell *matCellDef="let w">{{ w.purchase_date | dmy }}</td></ng-container>
            <ng-container matColumnDef="end"><th mat-header-cell *matHeaderCellDef>Vence</th><td mat-cell *matCellDef="let w">{{ w.warranty_end | dmy }}</td></ng-container>
            <ng-container matColumnDef="registered"><th mat-header-cell *matHeaderCellDef>Registrada</th><td mat-cell *matCellDef="let w">{{ w.registered_at | dmy }}</td></ng-container>
            <ng-container matColumnDef="status"><th mat-header-cell *matHeaderCellDef>Estado</th>
              <td mat-cell *matCellDef="let w"><span class="chip {{ st(w).css }}">{{ st(w).label }}</span></td></ng-container>
            <tr mat-header-row *matHeaderRowDef="cols"></tr>
            <tr mat-row *matRowDef="let row; columns: cols" class="clickable-row" (click)="open(row)"></tr>
          </table>
          <mat-paginator [length]="total()" [pageSize]="25" [pageIndex]="page()" (page)="onPage($event)" [hidePageSize]="true" />
        </div>
      }
    </div>
  `,
})
export class AdminWarrantiesPage implements OnInit {
  private http = inject(HttpClient);
  private router = inject(Router);
  private route = inject(ActivatedRoute);
  status = WARRANTY_STATUS;
  statuses = Object.entries(WARRANTY_STATUS);
  provinces = PROVINCES;
  cols = ['model', 'buyer', 'purchase', 'end', 'registered', 'status'];
  rows = signal<Warranty[]>([]);
  models = signal<ProductModel[]>([]);
  total = signal(0);
  page = signal(0);
  loaded = signal(false);
  f = { q: '', status: '', model: '', province: '', from: '', to: '', expiring_in_days: '' };

  ngOnInit(): void {
    const qp = this.route.snapshot.queryParamMap;
    for (const k of Object.keys(this.f) as (keyof typeof this.f)[]) this.f[k] = qp.get(k) ?? '';
    this.http.get<ProductModel[]>(`${API}/models`).subscribe((m) => this.models.set(m));
    this.load(0);
  }

  load(page: number): void {
    this.page.set(page);
    let params = new HttpParams().set('page', page + 1).set('per_page', 25);
    for (const [k, v] of Object.entries(this.f)) if (v !== '' && v !== null && v !== undefined) params = params.set(k, String(v));
    this.http.get<Paginated<Warranty>>(`${API}/warranties`, { params }).subscribe((r) => {
      this.rows.set(r.data);
      this.total.set((r as unknown as { meta: { total: number } }).meta?.total ?? r.total);
      this.loaded.set(true);
    });
  }

  clear(): void {
    for (const k of Object.keys(this.f) as (keyof typeof this.f)[]) this.f[k] = '';
    this.load(0);
  }

  onPage(e: PageEvent): void {
    this.load(e.pageIndex);
  }

  st(w: Warranty) {
    return WARRANTY_STATUS[w.status];
  }

  open(w: Warranty): void {
    this.router.navigate(['/admin/garantias', w.id]);
  }
}
