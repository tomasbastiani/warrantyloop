import { HttpClient } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatTableModule } from '@angular/material/table';
import { Router, RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { ProductModel } from '../../core/models';

export const VALIDATION_LABEL: Record<string, string> = { none: 'Sin validación', pattern: 'Formato (regex)', list: 'Lista de series' };

@Component({
  selector: 'app-models',
  standalone: true,
  imports: [MatTableModule, MatButtonModule, MatIconModule, RouterLink],
  template: `
    <div class="page">
      <div class="row">
        <h1 class="page-title">Modelos y series</h1>
        <span class="spacer"></span>
        <a mat-stroked-button routerLink="/admin/modelos/importaciones"><mat-icon>upload_file</mat-icon> Importar series</a>
        <a mat-flat-button color="primary" routerLink="/admin/modelos/nuevo"><mat-icon>add</mat-icon> Nuevo modelo</a>
      </div>
      @if (loaded() && models().length === 0) {
        <div class="empty"><mat-icon>inventory_2</mat-icon><p>Todavía no cargaste modelos. Creá el primero para generar su QR.</p></div>
      } @else {
        <div class="table-wrap">
          <table mat-table [dataSource]="models()">
            <ng-container matColumnDef="img"><th mat-header-cell *matHeaderCellDef></th>
              <td mat-cell *matCellDef="let m">@if (m.image_url) { <img [src]="m.image_url" alt="" class="thumb" /> }</td></ng-container>
            <ng-container matColumnDef="name"><th mat-header-cell *matHeaderCellDef>Modelo</th>
              <td mat-cell *matCellDef="let m"><strong>{{ m.name }}</strong><div class="muted small">{{ m.sku }} · {{ m.category }}</div></td></ng-container>
            <ng-container matColumnDef="months"><th mat-header-cell *matHeaderCellDef>Garantía</th><td mat-cell *matCellDef="let m">{{ m.warranty_months }} meses</td></ng-container>
            <ng-container matColumnDef="validation"><th mat-header-cell *matHeaderCellDef>Validación</th><td mat-cell *matCellDef="let m">{{ label[m.serial_validation] }}</td></ng-container>
            <ng-container matColumnDef="serials"><th mat-header-cell *matHeaderCellDef>Series</th><td mat-cell *matCellDef="let m">{{ m.serial_numbers_count }}</td></ng-container>
            <ng-container matColumnDef="warranties"><th mat-header-cell *matHeaderCellDef>Garantías</th><td mat-cell *matCellDef="let m">{{ m.warranties_count }}</td></ng-container>
            <ng-container matColumnDef="status"><th mat-header-cell *matHeaderCellDef>Estado</th>
              <td mat-cell *matCellDef="let m">
                @if (!m.is_active) { <span class="chip muted">Inactivo</span> }
                @else if (!m.is_registrable) { <span class="chip warn">No registrable</span> }
                @else { <span class="chip ok">Activo</span> }
              </td></ng-container>
            <tr mat-header-row *matHeaderRowDef="cols"></tr>
            <tr mat-row *matRowDef="let row; columns: cols" class="clickable-row" (click)="open(row)"></tr>
          </table>
        </div>
      }
    </div>
  `,
  styles: ['.thumb { width: 44px; height: 44px; object-fit: cover; border-radius: 6px; }'],
})
export class ModelsPage implements OnInit {
  private http = inject(HttpClient);
  private router = inject(Router);
  label = VALIDATION_LABEL;
  cols = ['img', 'name', 'months', 'validation', 'serials', 'warranties', 'status'];
  models = signal<ProductModel[]>([]);
  loaded = signal(false);

  ngOnInit(): void {
    this.http.get<ProductModel[]>(`${API}/models`).subscribe((m) => { this.models.set(m); this.loaded.set(true); });
  }

  open(m: ProductModel): void {
    this.router.navigate(['/admin/modelos', m.id]);
  }
}
