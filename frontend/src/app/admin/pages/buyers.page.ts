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
import { Router } from '@angular/router';
import { API } from '../../core/config';
import { PROVINCES, ProductModel } from '../../core/models';
import { StaffAuthService } from '../../core/staff-auth.service';
import { downloadFile } from '../../shared/download';
import { Notify } from '../../shared/notify';
import { DmyPipe } from '../../shared/pipes';

interface BuyerRow { id: number; name: string | null; email: string | null; province: string | null; marketing_consent: boolean; anonymized: boolean; warranties_count: number; claims_count: number; created_at: string }

@Component({
  selector: 'app-buyers',
  standalone: true,
  imports: [FormsModule, MatTableModule, MatPaginatorModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatButtonModule, MatIconModule, DmyPipe],
  template: `
    <div class="page wide">
      <div class="row">
        <h1 class="page-title">Compradores</h1>
        <span class="spacer"></span>
        @if (auth.hasRole('owner')) {
          <button mat-stroked-button (click)="exportCsv()" title="Incluye solo a quienes aceptaron recibir comunicaciones"><mat-icon>download</mat-icon> Exportar (con consentimiento de marketing)</button>
        }
      </div>
      <div class="filters">
        <mat-form-field><mat-label>Nombre o mail</mat-label><input matInput [(ngModel)]="f.q" (keyup.enter)="load()" /></mat-form-field>
        <mat-form-field><mat-label>Provincia</mat-label>
          <mat-select [(ngModel)]="f.province" (selectionChange)="load()"><mat-option value="">Todas</mat-option>@for (p of provinces; track p) { <mat-option [value]="p">{{ p }}</mat-option> }</mat-select></mat-form-field>
        <mat-form-field><mat-label>Modelo</mat-label>
          <mat-select [(ngModel)]="f.model_id" (selectionChange)="load()"><mat-option value="">Todos</mat-option>@for (m of models(); track m.id) { <mat-option [value]="m.id">{{ m.name }}</mat-option> }</mat-select></mat-form-field>
        <mat-form-field><mat-label>Marketing</mat-label>
          <mat-select [(ngModel)]="f.marketing" (selectionChange)="load()"><mat-option value="">Todos</mat-option><mat-option value="1">Aceptó</mat-option><mat-option value="0">No aceptó</mat-option></mat-select></mat-form-field>
      </div>
      <div class="table-wrap">
        <table mat-table [dataSource]="items()">
          <ng-container matColumnDef="name"><th mat-header-cell *matHeaderCellDef>Comprador</th>
            <td mat-cell *matCellDef="let b">@if (b.anonymized) { <span class="muted">Cuenta eliminada</span> } @else { {{ b.name }}<div class="small muted">{{ b.email }}</div> }</td></ng-container>
          <ng-container matColumnDef="province"><th mat-header-cell *matHeaderCellDef>Provincia</th><td mat-cell *matCellDef="let b">{{ b.province ?? '—' }}</td></ng-container>
          <ng-container matColumnDef="warranties"><th mat-header-cell *matHeaderCellDef>Garantías</th><td mat-cell *matCellDef="let b">{{ b.warranties_count }}</td></ng-container>
          <ng-container matColumnDef="claims"><th mat-header-cell *matHeaderCellDef>Reclamos</th><td mat-cell *matCellDef="let b">{{ b.claims_count }}</td></ng-container>
          <ng-container matColumnDef="marketing"><th mat-header-cell *matHeaderCellDef>Marketing</th><td mat-cell *matCellDef="let b">@if (b.marketing_consent) { <span class="chip ok">Sí</span> } @else { <span class="chip muted">No</span> }</td></ng-container>
          <ng-container matColumnDef="created"><th mat-header-cell *matHeaderCellDef>Alta</th><td mat-cell *matCellDef="let b">{{ b.created_at | dmy }}</td></ng-container>
          <tr mat-header-row *matHeaderRowDef="cols"></tr>
          <tr mat-row *matRowDef="let row; columns: cols" class="clickable-row" (click)="router.navigate(['/admin/compradores', row.id])"></tr>
        </table>
        @if (loaded() && items().length === 0) { <div class="empty"><mat-icon>people</mat-icon><p>No hay compradores con estos filtros.</p></div> }
      </div>
      <mat-paginator [length]="total()" [pageSize]="20" (page)="load($event)"></mat-paginator>
    </div>
  `,
  styles: ['.wide { max-width: 1400px; }'],
})
export class BuyersPage implements OnInit {
  private http = inject(HttpClient);
  private notify = inject(Notify);
  router = inject(Router);
  auth = inject(StaffAuthService);
  provinces = PROVINCES;
  cols = ['name', 'province', 'warranties', 'claims', 'marketing', 'created'];
  items = signal<BuyerRow[]>([]);
  total = signal(0);
  loaded = signal(false);
  models = signal<ProductModel[]>([]);
  f = { q: '', province: '', model_id: '' as number | '', marketing: '' };

  ngOnInit(): void {
    this.http.get<ProductModel[]>(`${API}/models`).subscribe((m) => this.models.set(m));
    this.load();
  }

  load(e?: PageEvent): void {
    let params = new HttpParams().set('page', (e?.pageIndex ?? 0) + 1).set('per_page', e?.pageSize ?? 20);
    for (const [k, v] of Object.entries(this.f)) if (v !== '') params = params.set(k, String(v));
    this.http.get<{ data: BuyerRow[]; meta: { total: number } }>(`${API}/buyers`, { params }).subscribe((r) => {
      this.items.set(r.data);
      this.total.set(r.meta.total);
      this.loaded.set(true);
    });
  }

  exportCsv(): void {
    downloadFile(this.http, `${API}/buyers/export`, 'compradores-marketing.csv').subscribe({
      next: () => this.notify.ok('Exportación descargada (solo compradores con consentimiento de marketing)'),
      error: (e) => this.notify.error(e),
    });
  }
}
