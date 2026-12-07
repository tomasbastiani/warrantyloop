import { HttpClient } from '@angular/common/http';
import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatTableModule } from '@angular/material/table';
import { RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { apiFieldErrors } from '../../core/errors';
import { ProductModel } from '../../core/models';
import { Notify } from '../../shared/notify';

interface Reward { id: number; name: string; months: number; points_cost: number; applicable_categories: string[] | null; is_active: boolean; redemptions_count: number }

@Component({
  selector: 'app-rewards',
  standalone: true,
  imports: [FormsModule, RouterLink, MatTableModule, MatCardModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatSlideToggleModule, MatButtonModule, MatIconModule],
  template: `
    <div class="page">
      <h1 class="page-title">Recompensas</h1>
      <p class="muted small">Los compradores suman puntos al registrar productos y los canjean por extensiones de garantía. Los puntos por registro y su vencimiento se configuran en <a routerLink="/admin/configuracion">Configuración</a>.</p>

      <mat-card><mat-card-content class="form">
        <h3>{{ editing() ? 'Editar recompensa' : 'Nueva recompensa' }}</h3>
        <mat-form-field><mat-label>Nombre</mat-label><input matInput [(ngModel)]="f.name" placeholder="Extensión de 6 meses" />@if (err['name']) { <mat-error>{{ err['name'] }}</mat-error> }</mat-form-field>
        <mat-form-field><mat-label>Meses de extensión</mat-label><input matInput type="number" min="1" [(ngModel)]="f.months" /></mat-form-field>
        <mat-form-field><mat-label>Costo en puntos</mat-label><input matInput type="number" min="1" [(ngModel)]="f.points_cost" /></mat-form-field>
        <mat-form-field><mat-label>Categorías (vacío = todas)</mat-label>
          <mat-select multiple [(ngModel)]="f.applicable_categories">
            @for (c of categories(); track c) { <mat-option [value]="c">{{ c }}</mat-option> }
          </mat-select></mat-form-field>
        <div class="row">
          @if (editing()) { <button mat-button (click)="reset()">Cancelar</button> }
          <span class="spacer"></span>
          <button mat-flat-button color="primary" (click)="save()" [disabled]="!f.name || !f.months || !f.points_cost">{{ editing() ? 'Guardar' : 'Crear' }}</button>
        </div>
      </mat-card-content></mat-card>

      <div class="table-wrap">
        <table mat-table [dataSource]="items()">
          <ng-container matColumnDef="name"><th mat-header-cell *matHeaderCellDef>Recompensa</th><td mat-cell *matCellDef="let r"><strong>{{ r.name }}</strong><div class="small muted">{{ r.applicable_categories?.join(', ') || 'Todas las categorías' }}</div></td></ng-container>
          <ng-container matColumnDef="months"><th mat-header-cell *matHeaderCellDef>Meses</th><td mat-cell *matCellDef="let r">+{{ r.months }}</td></ng-container>
          <ng-container matColumnDef="cost"><th mat-header-cell *matHeaderCellDef>Puntos</th><td mat-cell *matCellDef="let r">{{ r.points_cost }}</td></ng-container>
          <ng-container matColumnDef="used"><th mat-header-cell *matHeaderCellDef>Canjes</th><td mat-cell *matCellDef="let r">{{ r.redemptions_count }}</td></ng-container>
          <ng-container matColumnDef="active"><th mat-header-cell *matHeaderCellDef>Activa</th><td mat-cell *matCellDef="let r"><mat-slide-toggle [checked]="r.is_active" (change)="toggle(r, $event.checked)" aria-label="Activa"></mat-slide-toggle></td></ng-container>
          <ng-container matColumnDef="actions"><th mat-header-cell *matHeaderCellDef></th>
            <td mat-cell *matCellDef="let r"><button mat-icon-button (click)="edit(r)" aria-label="Editar"><mat-icon>edit</mat-icon></button><button mat-icon-button (click)="remove(r)" aria-label="Eliminar"><mat-icon>delete</mat-icon></button></td></ng-container>
          <tr mat-header-row *matHeaderRowDef="cols"></tr>
          <tr mat-row *matRowDef="let row; columns: cols"></tr>
        </table>
        @if (loaded() && items().length === 0) { <div class="empty"><mat-icon>redeem</mat-icon><p>No hay recompensas. Creá la primera para que los compradores puedan canjear puntos.</p></div> }
      </div>
    </div>
  `,
  styles: [`
    .form { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 0 12px; align-items: start; }
    .form h3, .form .row { grid-column: 1 / -1; }
    h3 { margin: 0 0 8px; }
    mat-card { margin-bottom: 16px; }
  `],
})
export class RewardsPage implements OnInit {
  private http = inject(HttpClient);
  private notify = inject(Notify);
  cols = ['name', 'months', 'cost', 'used', 'active', 'actions'];
  items = signal<Reward[]>([]);
  loaded = signal(false);
  models = signal<ProductModel[]>([]);
  categories = computed(() => [...new Set(this.models().map((m) => m.category).filter((c): c is string => !!c))].sort());
  editing = signal<number | null>(null);
  f: { name: string; months: number | null; points_cost: number | null; applicable_categories: string[] } = { name: '', months: 6, points_cost: 200, applicable_categories: [] };
  err: Record<string, string> = {};

  ngOnInit(): void {
    this.http.get<ProductModel[]>(`${API}/models`).subscribe((m) => this.models.set(m));
    this.load();
  }

  load(): void {
    this.http.get<{ data: Reward[] }>(`${API}/rewards`).subscribe((r) => { this.items.set(r.data); this.loaded.set(true); });
  }

  reset(): void {
    this.editing.set(null);
    this.f = { name: '', months: 6, points_cost: 200, applicable_categories: [] };
    this.err = {};
  }

  edit(r: Reward): void {
    this.editing.set(r.id);
    this.f = { name: r.name, months: r.months, points_cost: r.points_cost, applicable_categories: r.applicable_categories ?? [] };
  }

  save(): void {
    const id = this.editing();
    const req = id ? this.http.put(`${API}/rewards/${id}`, this.f) : this.http.post(`${API}/rewards`, this.f);
    req.subscribe({
      next: () => { this.notify.ok(id ? 'Recompensa actualizada' : 'Recompensa creada'); this.reset(); this.load(); },
      error: (e) => { this.err = apiFieldErrors(e); this.notify.error(e); },
    });
  }

  toggle(r: Reward, active: boolean): void {
    this.http.put(`${API}/rewards/${r.id}`, { is_active: active }).subscribe({ next: () => this.load(), error: (e) => this.notify.error(e) });
  }

  remove(r: Reward): void {
    this.http.delete<{ deactivated?: boolean } | null>(`${API}/rewards/${r.id}`).subscribe({
      next: (res) => { this.notify.ok(res?.deactivated ? 'Tenía canjes: se desactivó en lugar de eliminarse' : 'Recompensa eliminada'); this.load(); },
      error: (e) => this.notify.error(e),
    });
  }
}
