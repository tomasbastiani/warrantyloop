import { HttpClient } from '@angular/common/http';
import { Component, Input, OnChanges, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { WARRANTY_STATUS } from '../../core/models';
import { DmyHmPipe, DmyPipe } from '../../shared/pipes';

interface BuyerDetail {
  id: number; name: string | null; email: string | null; phone: string | null; city: string | null; province: string | null;
  anonymized: boolean; marketing_consent: boolean; privacy_consent_at: string | null; marketing_consent_at: string | null;
  last_login_at: string | null; created_at: string;
  warranties: { id: number; model: string; serial: string; status: string; purchase_date: string; warranty_end: string | null }[];
  claims: { id: number; number: string; status: string; status_label: string; created_at: string }[];
}

@Component({
  selector: 'app-buyer-detail',
  standalone: true,
  imports: [RouterLink, MatCardModule, MatButtonModule, MatIconModule, DmyPipe, DmyHmPipe],
  template: `
    <div class="page">
      <a mat-button routerLink="/admin/compradores"><mat-icon>arrow_back</mat-icon> Compradores</a>
      @if (b(); as b) {
        <h1 class="page-title">{{ b.anonymized ? 'Cuenta eliminada' : b.name }}</h1>
        <mat-card><mat-card-content class="grid">
          @if (!b.anonymized) {
            <div><div class="muted small">Mail</div>{{ b.email }}</div>
            <div><div class="muted small">Teléfono</div>{{ b.phone ?? '—' }}</div>
            <div><div class="muted small">Localidad</div>{{ b.city ?? '—' }}</div>
          } @else { <div class="banner info">El comprador eliminó su cuenta: sus datos personales fueron anonimizados.</div> }
          <div><div class="muted small">Provincia</div>{{ b.province ?? '—' }}</div>
          <div><div class="muted small">Alta</div>{{ b.created_at | dmy }}</div>
          <div><div class="muted small">Último ingreso</div>{{ b.last_login_at | dmyhm }}</div>
          <div><div class="muted small">Consentimiento de datos</div>{{ b.privacy_consent_at ? 'Aceptado el ' + (b.privacy_consent_at | dmy) : '—' }}</div>
          <div><div class="muted small">Consentimiento de marketing</div>{{ b.marketing_consent ? 'Aceptado el ' + (b.marketing_consent_at | dmy) : 'No' }}</div>
        </mat-card-content></mat-card>

        <h2>Garantías</h2>
        @for (w of b.warranties; track w.id) {
          <a class="item" [routerLink]="['/admin/garantias', w.id]">
            <strong>{{ w.model }}</strong> <code>{{ w.serial }}</code>
            <span class="spacer"></span>
            <span class="small">compra {{ w.purchase_date | dmy }} · vence {{ w.warranty_end | dmy }}</span>
            <span class="chip {{ ws(w.status).css }}">{{ ws(w.status).label }}</span>
          </a>
        } @empty { <div class="muted small">Sin garantías.</div> }

        <h2>Reclamos</h2>
        @for (c of b.claims; track c.id) {
          <a class="item" [routerLink]="['/admin/reclamos', c.id]"><strong>{{ c.number }}</strong><span class="spacer"></span><span class="small">{{ c.created_at | dmy }}</span><span class="chip">{{ c.status_label }}</span></a>
        } @empty { <div class="muted small">Sin reclamos.</div> }
      }
    </div>
  `,
  styles: [`
    .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
    .item { display: flex; gap: 8px; align-items: center; padding: 10px 12px; background: #fff; border: 1px solid var(--wl-border); border-radius: 8px; margin-bottom: 6px; color: inherit; text-decoration: none; flex-wrap: wrap; }
    .item:hover { border-color: var(--brand-color); }
  `],
})
export class BuyerDetailPage implements OnChanges {
  @Input() id = '';
  private http = inject(HttpClient);
  b = signal<BuyerDetail | null>(null);

  ngOnChanges(): void {
    this.http.get<{ data: BuyerDetail }>(`${API}/buyers/${this.id}`).subscribe((r) => this.b.set(r.data));
  }

  ws(s: string) {
    return (WARRANTY_STATUS as Record<string, { label: string; css: string } | undefined>)[s] ?? { label: s, css: '' };
  }
}
