import { HttpClient } from '@angular/common/http';
import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { NavigationEnd, Router, RouterLink } from '@angular/router';
import { Subscription, filter } from 'rxjs';
import { API } from '../core/config';
import { Notify } from '../shared/notify';

interface PendingSafety {
  id: number;
  warranty_id: number;
  recall: { id: number; title: string; severity: string; instructions: string };
}

/** Highlighted banner for safety recalls until the buyer confirms "Leí el aviso". */
@Component({
  selector: 'app-safety-banner',
  standalone: true,
  imports: [RouterLink, MatButtonModule, MatIconModule],
  template: `
    @for (n of items(); track n.id) {
      <div class="safety" role="alert">
        <mat-icon>warning</mat-icon>
        <div class="txt">
          <strong>Aviso de seguridad: {{ n.recall.title }}</strong>
          <div class="pre">{{ n.recall.instructions }}</div>
          <div class="actions">
            <a mat-stroked-button class="light" [routerLink]="['/garantias', n.warranty_id]">Ver detalle</a>
            <button mat-flat-button class="ack" (click)="ack(n)">Leí el aviso</button>
          </div>
        </div>
      </div>
    }
  `,
  styles: [`
    .safety { display: flex; gap: 10px; background: #b91c1c; color: #fff; padding: 12px 16px; }
    .safety mat-icon { flex: none; }
    .txt { flex: 1; font-size: 14px; }
    .actions { display: flex; gap: 8px; margin-top: 8px; flex-wrap: wrap; }
    .light { color: #fff !important; border-color: rgba(255,255,255,.7) !important; }
    .ack { background: #fff !important; color: #b91c1c !important; }
  `],
})
export class SafetyBannerComponent implements OnInit, OnDestroy {
  private http = inject(HttpClient);
  private router = inject(Router);
  private notify = inject(Notify);
  private sub?: Subscription;
  items = signal<PendingSafety[]>([]);
  private onAck = () => this.load();

  ngOnInit(): void {
    this.load();
    // Refresh on navigation (e.g. after acknowledging from the warranty detail).
    this.sub = this.router.events.pipe(filter((e) => e instanceof NavigationEnd)).subscribe(() => this.load());
    window.addEventListener('wl:recall-ack', this.onAck);
  }

  ngOnDestroy(): void {
    this.sub?.unsubscribe();
    window.removeEventListener('wl:recall-ack', this.onAck);
  }

  load(): void {
    this.http.get<{ data: PendingSafety[] }>(`${API}/buyer/recall-notices/pending-safety`).subscribe({ next: (r) => this.items.set(r.data), error: () => undefined });
  }

  ack(n: PendingSafety): void {
    this.http.post(`${API}/buyer/recall-notices/${n.id}/acknowledge`, {}).subscribe({
      next: () => { this.items.update((l) => l.filter((x) => x.id !== n.id)); this.notify.ok('Gracias por confirmar la lectura del aviso'); },
      error: (e) => this.notify.error(e),
    });
  }
}
