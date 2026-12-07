import { HttpClient } from '@angular/common/http';
import { Component, Input, OnChanges, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { RouterLink } from '@angular/router';
import { API } from '../../core/config';
import { apiErrorMessage } from '../../core/errors';
import { Claim } from '../../core/models';
import { AuthImgComponent } from '../../shared/auth-img.component';
import { Notify } from '../../shared/notify';
import { DmyHmPipe, DmyPipe } from '../../shared/pipes';
import { CLAIM_FLOW, CLAIM_STATUS, RESOLUTION_LABEL } from '../claim-status';

@Component({
  selector: 'app-claim-detail',
  standalone: true,
  imports: [FormsModule, RouterLink, MatCardModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, DmyPipe, DmyHmPipe, AuthImgComponent],
  template: `
    <div class="page-narrow stack">
      <a mat-button routerLink="/reclamos" class="back"><mat-icon>arrow_back</mat-icon> Mis reclamos</a>
      @if (error()) { <div class="banner danger">{{ error() }}</div> }
      @if (c(); as c) {
        @if (nuevo) { <div class="banner info"><mat-icon>check_circle</mat-icon><span>Recibimos tu reclamo {{ c.number }}. Te avisamos por mail cada vez que cambie su estado.</span></div> }
        <div class="row">
          <h1 class="title">Reclamo {{ c.number }}</h1>
          <span class="spacer"></span>
          <span class="chip {{ st(c.status).css }}">{{ st(c.status).label }}</span>
        </div>
        @if (!c.in_warranty) { <div class="banner warn"><mat-icon>info</mat-icon><span>Fuera de garantía: la marca puede ofrecerte un presupuesto de reparación.</span></div> }

        <mat-card><mat-card-content>
          <div class="timeline">
            @for (s of flow(c); track s) {
              <div class="step" [class.done]="reached(c, s)" [class.current]="c.status === s">
                <span class="dot"></span><span>{{ st(s).label }}</span>
              </div>
            }
          </div>
          @if (c.service_center) {
            <p class="small"><strong>Service técnico:</strong> {{ c.service_center.name }}@if (c.service_center.address) { · {{ c.service_center.address }}, {{ c.service_center.city }} } @if (c.service_center.phone) { · {{ c.service_center.phone }} }</p>
          }
          @if (c.resolution) { <p class="small"><strong>Resolución:</strong> {{ resolution[c.resolution] }}</p> }
        </mat-card-content></mat-card>

        <mat-card><mat-card-content class="stack">
          <div><strong>{{ c.warranty?.product_model?.name }}</strong> · serie {{ c.warranty?.serial }}</div>
          <div class="small">{{ c.problem_category?.label }} · falla desde el {{ c.failure_date | dmy }}</div>
          <p class="pre">{{ c.description }}</p>
          <div class="photo-grid">
            @for (a of c.attachments ?? []; track a.id) {
              <app-auth-img [url]="api + '/buyer/claims/' + c.id + '/attachments/' + a.id" cls="thumb" />
            }
          </div>
        </mat-card-content></mat-card>

        <h2 class="sub">Mensajes</h2>
        @for (m of c.messages ?? []; track m.id) {
          <div class="msg" [class.mine]="m.author_type === 'buyer'">
            <div class="meta">{{ m.author_name }} · {{ m.created_at | dmyhm }}</div>
            <div class="pre">{{ m.body }}</div>
            @for (a of photosOf(c, m.id); track a.id) { <app-auth-img [url]="api + '/buyer/claims/' + c.id + '/attachments/' + a.id" cls="thumb" /> }
          </div>
        } @empty { <div class="muted small">Todavía no hay mensajes.</div> }

        @if (c.status !== 'closed') {
          <div class="stack reply">
            <mat-form-field><mat-label>Escribí un mensaje</mat-label><textarea matInput rows="3" [(ngModel)]="body"></textarea></mat-form-field>
            <div class="row">
              <button mat-stroked-button type="button" (click)="pic.click()"><mat-icon>add_a_photo</mat-icon> {{ photo ? 'Foto lista' : 'Foto' }}</button>
              <input #pic type="file" accept="image/*" capture="environment" hidden (change)="pick($event)" />
              <span class="spacer"></span>
              <button mat-flat-button class="brand-btn" (click)="send()" [disabled]="!body.trim() || sending()">Enviar</button>
            </div>
          </div>
        }

        <h2 class="sub">Historial</h2>
        @for (h of c.history ?? []; track $index) {
          @if (h.from_status !== h.to_status) { <div class="small">{{ h.created_at | dmyhm }} · {{ st(h.to_status).label }}</div> }
        }
      }
    </div>
  `,
  styles: [`
    .back { align-self: flex-start; } .title { font-size: 20px; margin: 0; } .sub { font-size: 16px; margin: 8px 0 0; }
    .timeline { display: flex; flex-wrap: wrap; gap: 4px 12px; margin-bottom: 8px; }
    .step { display: flex; align-items: center; gap: 6px; font-size: 13px; color: var(--wl-muted); }
    .step .dot { width: 10px; height: 10px; border-radius: 50%; background: var(--wl-border); }
    .step.done { color: #1c1917; } .step.done .dot { background: var(--brand-color); }
    .step.current { font-weight: 600; }
    .msg { background: #fff; border: 1px solid var(--wl-border); border-radius: 10px; padding: 10px 12px; margin-right: 32px; }
    .msg.mine { background: #fff7ed; margin-left: 32px; margin-right: 0; }
    .meta { font-size: 12px; color: var(--wl-muted); margin-bottom: 4px; }
    ::ng-deep app-auth-img .thumb { width: 88px; height: 88px; object-fit: cover; border-radius: 6px; }
  `],
})
export class ClaimDetailPage implements OnChanges {
  @Input() id = '';
  @Input() set nuevo(v: string | undefined) { this.isNew = !!v; }
  get nuevo(): boolean { return this.isNew; }
  private isNew = false;
  private http = inject(HttpClient);
  private notify = inject(Notify);
  api = API;
  resolution = RESOLUTION_LABEL;
  c = signal<Claim | null>(null);
  error = signal<string | null>(null);
  sending = signal(false);
  body = '';
  photo: File | null = null;

  ngOnChanges(): void {
    this.load();
  }

  load(): void {
    this.http.get<{ data: Claim }>(`${API}/buyer/claims/${this.id}`).subscribe({
      next: (r) => this.c.set(r.data),
      error: (e) => this.error.set(apiErrorMessage(e)),
    });
  }

  st(s: string) {
    return CLAIM_STATUS[s] ?? { label: s, css: '' };
  }

  flow(c: Claim): string[] {
    return c.status === 'rejected' ? ['submitted', 'in_review', 'rejected'] : CLAIM_FLOW;
  }

  reached(c: Claim, s: string): boolean {
    const visited = new Set((c.history ?? []).map((h) => h.to_status));
    return visited.has(s) || c.status === s;
  }

  photosOf(c: Claim, messageId: number) {
    return (c.attachments ?? []).filter((a) => a.claim_message_id === messageId);
  }

  pick(ev: Event): void {
    this.photo = (ev.target as HTMLInputElement).files?.[0] ?? null;
  }

  send(): void {
    const fd = new FormData();
    fd.append('body', this.body);
    if (this.photo) fd.append('photo', this.photo);
    this.sending.set(true);
    this.http.post<{ data: Claim }>(`${API}/buyer/claims/${this.id}/messages`, fd).subscribe({
      next: (r) => { this.c.set(r.data); this.body = ''; this.photo = null; this.sending.set(false); },
      error: (e) => { this.sending.set(false); this.notify.error(e); },
    });
  }
}
