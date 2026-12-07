import { HttpClient } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { Router } from '@angular/router';
import { API } from '../../core/config';
import { DmyHmPipe } from '../../shared/pipes';

interface InboxMessage {
  id: number;
  type: 'expiry_reminder' | 'recall' | 'claim_update' | 'points' | string;
  title: string;
  body: string;
  link: string | null;
  read_at: string | null;
  created_at: string;
}

const ICON: Record<string, string | undefined> = { expiry_reminder: 'event', recall: 'warning', claim_update: 'build', points: 'stars' };

@Component({
  selector: 'app-inbox',
  standalone: true,
  imports: [MatButtonModule, MatIconModule, DmyHmPipe],
  template: `
    <div class="page-narrow">
      <div class="row">
        <h1 class="page-title">Bandeja</h1>
        <span class="spacer"></span>
        @if (unread() > 0) { <button mat-button (click)="readAll()">Marcar todo como leído</button> }
      </div>
      @for (m of items(); track m.id) {
        <button type="button" class="msg" [class.unread]="!m.read_at" [class.recall]="m.type === 'recall'" (click)="open(m)">
          <mat-icon>{{ icon(m.type) }}</mat-icon>
          <div class="txt">
            <div class="title">{{ m.title }}</div>
            <div class="body pre">{{ m.body }}</div>
            <div class="small muted">{{ m.created_at | dmyhm }}</div>
          </div>
          @if (!m.read_at) { <span class="dot" aria-label="Sin leer"></span> }
        </button>
      } @empty {
        @if (loaded()) { <div class="empty"><mat-icon>inbox</mat-icon><p>No tenés mensajes. Acá vas a ver los avisos de vencimiento, recalls y novedades de tus reclamos.</p></div> }
      }
      @if (page() < lastPage()) { <button mat-stroked-button class="full" (click)="load(page() + 1)">Ver más</button> }
    </div>
  `,
  styles: [`
    .msg { display: flex; gap: 12px; align-items: flex-start; width: 100%; text-align: left; background: #fff; border: 1px solid var(--wl-border); border-radius: 10px; padding: 12px; margin-bottom: 8px; cursor: pointer; font: inherit; color: inherit; }
    .msg.unread { border-left: 4px solid var(--brand-color); }
    .msg.recall mat-icon { color: #b91c1c; }
    .msg mat-icon { color: var(--brand-color); flex: none; }
    .txt { flex: 1; min-width: 0; }
    .title { font-weight: 500; }
    .unread .title { font-weight: 700; }
    .body { font-size: 14px; margin: 4px 0; display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; overflow: hidden; }
    .dot { width: 10px; height: 10px; border-radius: 50%; background: var(--brand-color); flex: none; margin-top: 6px; }
    .full { width: 100%; }
  `],
})
export class InboxPage implements OnInit {
  private http = inject(HttpClient);
  private router = inject(Router);
  items = signal<InboxMessage[]>([]);
  unread = signal(0);
  page = signal(1);
  lastPage = signal(1);
  loaded = signal(false);

  ngOnInit(): void {
    this.load(1);
  }

  load(page: number): void {
    this.http.get<{ data: InboxMessage[]; unread: number; meta: { current_page: number; last_page: number } }>(`${API}/buyer/inbox`, { params: { page } })
      .subscribe((r) => {
        this.items.set(page === 1 ? r.data : [...this.items(), ...r.data]);
        this.unread.set(r.unread);
        this.page.set(r.meta.current_page);
        this.lastPage.set(r.meta.last_page);
        this.loaded.set(true);
      });
  }

  icon(type: string): string {
    return ICON[type] ?? 'mail';
  }

  open(m: InboxMessage): void {
    if (!m.read_at) {
      this.http.post(`${API}/buyer/inbox/${m.id}/read`, {}).subscribe();
      this.items.update((list) => list.map((x) => (x.id === m.id ? { ...x, read_at: new Date().toISOString() } : x)));
      this.unread.update((n) => Math.max(0, n - 1));
    }
    if (m.link) this.router.navigateByUrl(m.link);
  }

  readAll(): void {
    this.http.post(`${API}/buyer/inbox/read-all`, {}).subscribe(() => this.load(1));
  }
}
