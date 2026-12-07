import { HttpClient } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTableModule } from '@angular/material/table';
import { Router, RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { StaffAuthService } from '../../core/staff-auth.service';
import { DmyPipe } from '../../shared/pipes';
import { RECALL_STATUS, Recall, SEVERITY } from '../recall-types';

@Component({
  selector: 'app-recalls',
  standalone: true,
  imports: [RouterLink, MatTableModule, MatButtonModule, MatIconModule, MatProgressBarModule, DmyPipe],
  template: `
    <div class="page">
      <div class="row">
        <h1 class="page-title">Recalls</h1>
        <span class="spacer"></span>
        @if (auth.hasRole('owner')) { <a mat-flat-button color="primary" routerLink="/admin/recalls/nuevo"><mat-icon>add</mat-icon> Nuevo recall</a> }
      </div>
      @if (loaded() && items().length === 0) {
        <div class="empty"><mat-icon>campaign</mat-icon><p>Todavía no hay recalls. Creá uno para avisar a los compradores afectados.</p></div>
      } @else {
        <div class="table-wrap">
          <table mat-table [dataSource]="items()">
            <ng-container matColumnDef="title"><th mat-header-cell *matHeaderCellDef>Recall</th><td mat-cell *matCellDef="let r"><strong>{{ r.title }}</strong></td></ng-container>
            <ng-container matColumnDef="severity"><th mat-header-cell *matHeaderCellDef>Severidad</th><td mat-cell *matCellDef="let r"><span class="chip {{ sev(r.severity).css }}">{{ sev(r.severity).label }}</span></td></ng-container>
            <ng-container matColumnDef="status"><th mat-header-cell *matHeaderCellDef>Estado</th><td mat-cell *matCellDef="let r"><span class="chip {{ stat(r.status).css }}">{{ stat(r.status).label }}</span></td></ng-container>
            <ng-container matColumnDef="published"><th mat-header-cell *matHeaderCellDef>Publicado</th><td mat-cell *matCellDef="let r">{{ r.published_at | dmy }}</td></ng-container>
            <ng-container matColumnDef="progress"><th mat-header-cell *matHeaderCellDef>Avance (confirmados / resueltos)</th>
              <td mat-cell *matCellDef="let r">
                @if (r.stats; as s) {
                  <div class="small">{{ s.total }} avisos · {{ s.acknowledged }} confirmados · {{ s.resolved }} resueltos</div>
                  <mat-progress-bar mode="determinate" [value]="s.total ? (s.resolved / s.total) * 100 : 0"></mat-progress-bar>
                } @else { <span class="muted small">—</span> }
              </td></ng-container>
            <tr mat-header-row *matHeaderRowDef="cols"></tr>
            <tr mat-row *matRowDef="let row; columns: cols" class="clickable-row" (click)="router.navigate(['/admin/recalls', row.id])"></tr>
          </table>
        </div>
      }
    </div>
  `,
})
export class RecallsPage implements OnInit {
  private http = inject(HttpClient);
  router = inject(Router);
  auth = inject(StaffAuthService);
  cols = ['title', 'severity', 'status', 'published', 'progress'];
  items = signal<Recall[]>([]);
  loaded = signal(false);

  ngOnInit(): void {
    this.http.get<{ data: Recall[] }>(`${API}/recalls`).subscribe((r) => { this.items.set(r.data); this.loaded.set(true); });
  }

  sev(s: string) {
    return SEVERITY[s] ?? { label: s, css: '' };
  }

  stat(s: string) {
    return RECALL_STATUS[s] ?? { label: s, css: '' };
  }
}
