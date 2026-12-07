import { HttpClient } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { Claim } from '../../core/models';
import { DmyPipe } from '../../shared/pipes';
import { CLAIM_STATUS } from '../claim-status';

@Component({
  selector: 'app-claims',
  standalone: true,
  imports: [RouterLink, MatCardModule, MatButtonModule, MatIconModule, DmyPipe],
  template: `
    <div class="page-narrow">
      <div class="row">
        <h1 class="page-title">Mis reclamos</h1>
        <span class="spacer"></span>
        <a mat-stroked-button routerLink="/reclamos/nuevo"><mat-icon>add</mat-icon> Nuevo</a>
      </div>
      @if (loaded() && items().length === 0) {
        <div class="empty"><mat-icon>build</mat-icon><p>No tenés reclamos. Si algo falla, iniciá uno desde tu garantía.</p></div>
      }
      <div class="stack">
        @for (c of items(); track c.id) {
          <mat-card>
            <a class="link" [routerLink]="['/reclamos', c.id]">
              <div class="row">
                <strong>{{ c.number }}</strong>
                <span class="spacer"></span>
                <span class="chip {{ st(c).css }}">{{ st(c).label }}</span>
              </div>
              <div>{{ c.warranty?.product_model?.name }} · {{ c.problem_category?.label }}</div>
              <div class="muted small">Iniciado el {{ c.created_at | dmy }}@if (c.service_center) { · {{ c.service_center.name }} }</div>
            </a>
          </mat-card>
        }
      </div>
    </div>
  `,
  styles: ['.link { color: inherit; text-decoration: none; display: flex; flex-direction: column; gap: 4px; padding: 12px; }'],
})
export class ClaimsPage implements OnInit {
  private http = inject(HttpClient);
  items = signal<Claim[]>([]);
  loaded = signal(false);

  ngOnInit(): void {
    this.http.get<{ data: Claim[] }>(`${API}/buyer/claims`).subscribe((r) => { this.items.set(r.data); this.loaded.set(true); });
  }

  st(c: Claim) {
    return CLAIM_STATUS[c.status] ?? { label: c.status, css: '' };
  }
}
