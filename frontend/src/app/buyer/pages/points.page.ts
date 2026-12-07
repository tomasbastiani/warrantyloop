import { HttpClient } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatSelectModule } from '@angular/material/select';
import { RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { fmtDate } from '../../core/format';
import { confirmDialog } from '../../shared/confirm.dialog';
import { Notify } from '../../shared/notify';
import { DmyPipe } from '../../shared/pipes';

interface PointsData {
  balance: number;
  expirations: { points: number; expires_at: string }[];
  movements: { id: number; delta: number; label: string; created_at: string; expires_at: string | null }[];
  redemptions: { id: number; points: number; reward: string; product: string; warranty_id: number; created_at: string }[];
}
interface RewardOption {
  id: number;
  name: string;
  months: number;
  points_cost: number;
  warranties: { id: number; product: string; serial: string; warranty_end: string }[];
}

@Component({
  selector: 'app-points',
  standalone: true,
  imports: [FormsModule, RouterLink, MatCardModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatSelectModule, DmyPipe],
  template: `
    <div class="page-narrow">
      <h1 class="page-title">Mis puntos</h1>
      @if (data(); as d) {
        <div class="balance">
          <div class="n">{{ d.balance }}</div>
          <div>puntos disponibles</div>
          @if (d.expirations.length) {
            <div class="small exp">{{ d.expirations[0].points }} vencen el {{ d.expirations[0].expires_at | dmy }}</div>
          }
        </div>

        <h2>Extender mi garantía con puntos</h2>
        @for (r of rewards(); track r.id) {
          <mat-card class="reward"><mat-card-content class="stack">
            <div class="row"><mat-icon class="brand">verified_user</mat-icon><strong>{{ r.name }}</strong><span class="spacer"></span><span class="chip info">{{ r.points_cost }} pts</span></div>
            <div class="small muted">Suma {{ r.months }} {{ r.months === 1 ? 'mes' : 'meses' }} a la garantía que elijas.</div>
            @if (r.warranties.length === 0) {
              <div class="small muted">No tenés garantías vigentes a las que aplique.</div>
            } @else {
              <mat-form-field><mat-label>Garantía</mat-label>
                <mat-select [(ngModel)]="selected[r.id]">
                  @for (w of r.warranties; track w.id) { <mat-option [value]="w.id">{{ w.product }} · vence {{ fmt(w.warranty_end) }}</mat-option> }
                </mat-select></mat-form-field>
              <button mat-flat-button class="brand-btn" [disabled]="!selected[r.id] || d.balance < r.points_cost || busy()" (click)="redeem(r)">
                {{ d.balance < r.points_cost ? 'Te faltan ' + (r.points_cost - d.balance) + ' puntos' : 'Canjear' }}
              </button>
            }
          </mat-card-content></mat-card>
        } @empty { <div class="empty small"><mat-icon>redeem</mat-icon><p>Por ahora la marca no tiene recompensas disponibles.</p></div> }

        @if (d.expirations.length > 1) {
          <h2>Próximos vencimientos</h2>
          @for (e of d.expirations; track $index) { <div class="line"><span>{{ e.expires_at | dmy }}</span><span>{{ e.points }} pts</span></div> }
        }

        <h2>Movimientos</h2>
        @for (m of d.movements; track m.id) {
          <div class="line">
            <div><div>{{ m.label }}</div><div class="small muted">{{ m.created_at | dmy }}</div></div>
            <strong [class.neg]="m.delta < 0">{{ m.delta > 0 ? '+' : '' }}{{ m.delta }}</strong>
          </div>
        } @empty { <div class="muted small">Todavía no tenés movimientos. Registrá un producto para sumar puntos.</div> }

        @if (d.redemptions.length) {
          <h2>Canjes</h2>
          @for (x of d.redemptions; track x.id) {
            <a class="line" [routerLink]="['/garantias', x.warranty_id]"><div><div>{{ x.reward }}</div><div class="small muted">{{ x.product }} · {{ x.created_at | dmy }}</div></div><span>-{{ x.points }}</span></a>
          }
        }
      }
    </div>
  `,
  styles: [`
    .balance { background: var(--brand-color); color: #fff; border-radius: 12px; padding: 20px; text-align: center; margin-bottom: 16px; }
    .balance .n { font-size: 44px; font-weight: 600; line-height: 1.1; }
    .balance .exp { margin-top: 6px; opacity: .9; }
    h2 { font-size: 18px; margin: 20px 0 8px; }
    .reward { margin-bottom: 10px; }
    .brand { color: var(--brand-color); }
    mat-form-field { width: 100%; }
    .line { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--wl-border); color: inherit; text-decoration: none; }
    .neg { color: #b91c1c; }
  `],
})
export class PointsPage implements OnInit {
  private http = inject(HttpClient);
  private notify = inject(Notify);
  private dialog = inject(MatDialog);
  data = signal<PointsData | null>(null);
  rewards = signal<RewardOption[]>([]);
  busy = signal(false);
  selected: Record<number, number | undefined> = {};

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.http.get<PointsData>(`${API}/buyer/points`).subscribe((d) => this.data.set(d));
    this.http.get<{ data: RewardOption[] }>(`${API}/buyer/rewards`).subscribe((r) => {
      this.rewards.set(r.data);
      for (const x of r.data) if (x.warranties.length === 1) this.selected[x.id] = x.warranties[0].id;
    });
  }

  fmt(iso: string): string {
    return fmtDate(iso);
  }

  redeem(r: RewardOption): void {
    const w = r.warranties.find((x) => x.id === this.selected[r.id]);
    if (!w) return;
    confirmDialog(this.dialog, {
      title: 'Confirmar canje',
      message: `Vas a usar ${r.points_cost} puntos para sumar ${r.months} meses a la garantía de tu ${w.product}.`,
      confirmText: 'Canjear',
    }).subscribe((ok) => {
      if (!ok) return;
      this.busy.set(true);
      this.http.post<{ data: { warranty_end: string; balance: number } }>(`${API}/buyer/redemptions`, { reward_id: r.id, warranty_id: w.id }).subscribe({
        next: (res) => { this.busy.set(false); this.notify.ok(`¡Listo! Tu garantía ahora vence el ${fmtDate(res.data.warranty_end)}`); this.load(); },
        error: (e) => { this.busy.set(false); this.notify.error(e); },
      });
    });
  }
}
