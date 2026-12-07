import { HttpClient } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog } from '@angular/material/dialog';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTableModule } from '@angular/material/table';
import { RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { confirmDialog } from '../../shared/confirm.dialog';
import { downloadFile } from '../../shared/download';
import { Notify } from '../../shared/notify';
import { DmyHmPipe } from '../../shared/pipes';

interface SerialImport {
  id: number;
  status: 'preview' | 'applied' | 'rolled_back' | 'failed';
  rows_total: number;
  rows_ok: number;
  rows_error: number;
  errors: { row: number; error: string }[] | null;
  created_at: string;
}

const STATUS: Record<string, string> = { preview: 'Vista previa', applied: 'Aplicada', rolled_back: 'Deshecha', failed: 'Con errores' };

@Component({
  selector: 'app-serial-imports',
  standalone: true,
  imports: [RouterLink, MatCardModule, MatButtonModule, MatIconModule, MatTableModule, MatProgressBarModule, DmyHmPipe],
  template: `
    <div class="page">
      <a mat-button routerLink="/admin/modelos"><mat-icon>arrow_back</mat-icon> Modelos</a>
      <h1 class="page-title">Importar números de serie</h1>
      <mat-card class="mb">
        <mat-card-content class="stack">
          <p>Subí un CSV con las columnas <code>sku, serial, batch, manufactured_at</code> (fecha dd/mm/aaaa). Primero vas a ver una vista previa; nada se guarda hasta que la apliques.</p>
          <div class="row">
            <button mat-stroked-button (click)="template()"><mat-icon>download</mat-icon> Descargar plantilla</button>
            <button mat-flat-button color="primary" (click)="file.click()" [disabled]="busy()"><mat-icon>upload_file</mat-icon> Subir CSV</button>
            <input #file type="file" accept=".csv,text/csv" hidden (change)="upload($event)" />
          </div>
          @if (busy()) { <mat-progress-bar mode="indeterminate" /> }
        </mat-card-content>
      </mat-card>

      @if (current(); as c) {
        <mat-card class="mb">
          <mat-card-content class="stack">
            <h3>Resultado · {{ statusLabel[c.status] }}</h3>
            <div class="row">
              <span class="chip">{{ c.rows_total }} filas</span>
              <span class="chip ok">{{ c.rows_ok }} válidas</span>
              <span class="chip danger">{{ c.rows_error }} con error</span>
            </div>
            @if (c.errors?.length) {
              <div class="errors">
                @for (e of c.errors; track $index) { <div class="small"><strong>Fila {{ e.row }}:</strong> {{ e.error }}</div> }
                @if (c.rows_error > (c.errors?.length ?? 0)) { <div class="small muted">… y {{ c.rows_error - (c.errors?.length ?? 0) }} errores más</div> }
              </div>
            }
            @if (c.status === 'preview' && c.rows_ok > 0) {
              <div class="row">
                <button mat-flat-button color="primary" (click)="apply(c)" [disabled]="busy()">Aplicar {{ c.rows_ok }} series válidas</button>
                <span class="small muted">Las filas con error se ignoran.</span>
              </div>
            }
          </mat-card-content>
        </mat-card>
      }

      <h3>Historial</h3>
      <div class="table-wrap">
        <table mat-table [dataSource]="imports()">
          <ng-container matColumnDef="date"><th mat-header-cell *matHeaderCellDef>Fecha</th><td mat-cell *matCellDef="let i">{{ i.created_at | dmyhm }}</td></ng-container>
          <ng-container matColumnDef="status"><th mat-header-cell *matHeaderCellDef>Estado</th><td mat-cell *matCellDef="let i">{{ statusLabel[i.status] }}</td></ng-container>
          <ng-container matColumnDef="rows"><th mat-header-cell *matHeaderCellDef>Filas</th><td mat-cell *matCellDef="let i">{{ i.rows_ok }} ok / {{ i.rows_error }} error</td></ng-container>
          <ng-container matColumnDef="actions"><th mat-header-cell *matHeaderCellDef></th>
            <td mat-cell *matCellDef="let i">
              @if (i.status === 'preview') { <button mat-button (click)="current.set(i)">Ver</button> }
              @if (i.status === 'applied') { <button mat-button color="warn" (click)="rollback(i)">Deshacer</button> }
            </td></ng-container>
          <tr mat-header-row *matHeaderRowDef="cols"></tr>
          <tr mat-row *matRowDef="let row; columns: cols"></tr>
        </table>
      </div>
    </div>
  `,
  styles: ['.errors { max-height: 260px; overflow: auto; background: #fef2f2; padding: 8px 12px; border-radius: 6px; } h3 { margin: 0; }'],
})
export class SerialImportsPage implements OnInit {
  private http = inject(HttpClient);
  private notify = inject(Notify);
  private dialog = inject(MatDialog);
  statusLabel = STATUS;
  cols = ['date', 'status', 'rows', 'actions'];
  imports = signal<SerialImport[]>([]);
  current = signal<SerialImport | null>(null);
  busy = signal(false);

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.http.get<SerialImport[]>(`${API}/serial-imports`).subscribe((i) => this.imports.set(i));
  }

  template(): void {
    downloadFile(this.http, `${API}/serial-imports/template`, 'plantilla-series.csv').subscribe();
  }

  upload(ev: Event): void {
    const input = ev.target as HTMLInputElement;
    const f = input.files?.[0];
    if (!f) return;
    const fd = new FormData();
    fd.append('file', f);
    this.busy.set(true);
    this.http.post<SerialImport>(`${API}/serial-imports`, fd).subscribe({
      next: (i) => { this.busy.set(false); this.current.set(i); this.load(); input.value = ''; },
      error: (e) => { this.busy.set(false); this.notify.error(e); input.value = ''; },
    });
  }

  apply(i: SerialImport): void {
    this.busy.set(true);
    this.http.post<SerialImport>(`${API}/serial-imports/${i.id}/apply`, {}).subscribe({
      next: (r) => { this.busy.set(false); this.current.set(r); this.load(); this.notify.ok('Series importados'); },
      error: (e) => { this.busy.set(false); this.notify.error(e); },
    });
  }

  rollback(i: SerialImport): void {
    confirmDialog(this.dialog, { title: 'Deshacer importación', message: 'Se eliminan los series de esta importación que no fueron registrados por compradores.', danger: true, confirmText: 'Deshacer' }).subscribe((ok) => {
      if (!ok) return;
      this.http.post<{ message: string }>(`${API}/serial-imports/${i.id}/rollback`, {}).subscribe({
        next: (r) => { this.notify.ok(r.message); this.load(); },
        error: (e) => this.notify.error(e),
      });
    });
  }
}
