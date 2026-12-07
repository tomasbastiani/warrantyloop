import { HttpClient } from '@angular/common/http';
import { Component, Input, OnChanges, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatButtonToggleModule } from '@angular/material/button-toggle';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { RouterLink } from '@angular/router';
import { CLAIM_STATUS, RESOLUTION_LABEL } from '../../buyer/claim-status';
import { API } from '../../core/config';
import { Claim, ServiceCenter } from '../../core/models';
import { StaffAuthService } from '../../core/staff-auth.service';
import { AuthImgComponent } from '../../shared/auth-img.component';
import { Notify } from '../../shared/notify';
import { DmyHmPipe, DmyPipe } from '../../shared/pipes';

@Component({
  selector: 'app-admin-claim-detail',
  standalone: true,
  imports: [FormsModule, RouterLink, MatCardModule, MatButtonModule, MatButtonToggleModule, MatIconModule, MatFormFieldModule, MatInputModule, MatSelectModule, DmyPipe, DmyHmPipe, AuthImgComponent],
  template: `
    <div class="page">
      <a mat-button routerLink="/admin/reclamos"><mat-icon>arrow_back</mat-icon> Reclamos</a>
      @if (c(); as c) {
        <div class="row">
          <h1 class="page-title">Reclamo {{ c.number }}</h1>
          <span class="chip {{ st(c.status).css }}">{{ st(c.status).label }}</span>
          @if (!c.in_warranty) { <span class="chip warn">Fuera de garantía</span> }
          @if (c.resolution) { <span class="chip">{{ resolution[c.resolution] }}</span> }
        </div>
        <div class="cols">
          <div class="stack">
            <mat-card><mat-card-content class="stack">
              <div class="row">
                <strong>{{ c.warranty?.product_model?.name }}</strong> <code>{{ c.warranty?.serial }}</code>
                @if (!auth.hasRole('technician')) { <a mat-button [routerLink]="['/admin/garantias', c.warranty?.id]">Ver garantía</a> }
              </div>
              <div class="small">Garantía: {{ c.warranty?.warranty_start | dmy }} → {{ c.warranty?.warranty_end | dmy }} · compra {{ c.warranty?.purchase_date | dmy }}</div>
              <div class="small"><strong>{{ c.problem_category?.label }}</strong> · falla desde el {{ c.failure_date | dmy }} · iniciado {{ c.created_at | dmyhm }}</div>
              <p class="pre">{{ c.description }}</p>
              <div class="photo-grid">
                @for (a of c.attachments ?? []; track a.id) { <app-auth-img [url]="api + '/claims/' + c.id + '/attachments/' + a.id" cls="thumb" /> }
              </div>
              @if (c.warranty?.has_receipt) {
                <div class="small muted">Ticket de compra:</div>
                <app-auth-img [url]="api + '/claims/' + c.id + '/receipt'" cls="thumb" alt="Ticket" />
              }
            </mat-card-content></mat-card>

            <mat-card><mat-card-content class="stack">
              <h3>Mensajes</h3>
              @for (m of c.messages ?? []; track m.id) {
                <div class="msg" [class.internal]="m.visibility === 'internal'" [class.buyer]="m.author_type === 'buyer'">
                  <div class="meta">
                    {{ m.author_name }} · {{ m.created_at | dmyhm }}
                    @if (m.visibility === 'internal') { <span class="chip warn">Interno · no lo ve el comprador</span> }
                  </div>
                  <div class="pre">{{ m.body }}</div>
                  <div class="photo-grid">@for (a of photosOf(c, m.id); track a.id) { <app-auth-img [url]="api + '/claims/' + c.id + '/attachments/' + a.id" cls="thumb" /> }</div>
                </div>
              } @empty { <div class="muted small">Sin mensajes.</div> }
              <mat-button-toggle-group [(ngModel)]="visibility" aria-label="Visibilidad">
                <mat-button-toggle value="public">Público (lo ve el comprador)</mat-button-toggle>
                <mat-button-toggle value="internal">Nota interna</mat-button-toggle>
              </mat-button-toggle-group>
              <mat-form-field [class.internal-field]="visibility === 'internal'"><mat-label>{{ visibility === 'public' ? 'Mensaje al comprador' : 'Nota interna' }}</mat-label><textarea matInput rows="3" [(ngModel)]="body"></textarea></mat-form-field>
              <div class="row">
                <button mat-stroked-button (click)="pic.click()"><mat-icon>add_a_photo</mat-icon> {{ photo ? 'Foto lista' : 'Adjuntar foto' }}</button>
                <input #pic type="file" accept="image/*" hidden (change)="photo = $any($event.target).files?.[0] ?? null" />
                <span class="spacer"></span>
                <button mat-flat-button color="primary" (click)="send()" [disabled]="!body.trim()">Enviar</button>
              </div>
            </mat-card-content></mat-card>
          </div>

          <div class="stack">
            <mat-card><mat-card-content class="stack">
              <h3>Estado</h3>
              @if (c.allowed_transitions?.length) {
                <mat-form-field><mat-label>Pasar a</mat-label>
                  <mat-select [(ngModel)]="next">
                    @for (t of c.allowed_transitions; track t) { <mat-option [value]="t">{{ st(t).label }}</mat-option> }
                  </mat-select></mat-form-field>
                @if (needsResolution()) {
                  <mat-form-field><mat-label>Resolución</mat-label>
                    <mat-select [(ngModel)]="resolutionValue">
                      @for (r of resolutions; track r[0]) { <mat-option [value]="r[0]">{{ r[1] }}</mat-option> }
                    </mat-select></mat-form-field>
                  <mat-form-field><mat-label>Mensaje al comprador (obligatorio)</mat-label><textarea matInput rows="3" [(ngModel)]="statusMessage"></textarea></mat-form-field>
                } @else if (next) {
                  <mat-form-field><mat-label>Mensaje al comprador (opcional)</mat-label><textarea matInput rows="2" [(ngModel)]="statusMessage"></textarea></mat-form-field>
                }
                <button mat-flat-button color="primary" (click)="changeStatus()" [disabled]="!next || (needsResolution() && (!resolutionValue || !statusMessage.trim()))">Cambiar estado</button>
              } @else { <div class="muted small">No hay cambios de estado disponibles para tu rol.</div> }
            </mat-card-content></mat-card>

            <mat-card><mat-card-content class="stack">
              <h3>Service técnico</h3>
              <div>{{ c.service_center?.name ?? 'Sin asignar' }}@if (c.assigned_user) { · {{ c.assigned_user.name }} }</div>
              @if (!auth.hasRole('technician')) {
                <mat-form-field><mat-label>Service</mat-label>
                  <mat-select [(ngModel)]="centerId">
                    @for (s of centers(); track s.id) { <mat-option [value]="s.id">{{ s.name }}@if (s.id === c.suggested_service_center_id) { (sugerido) }</mat-option> }
                  </mat-select></mat-form-field>
                <mat-form-field><mat-label>Técnico (opcional)</mat-label>
                  <mat-select [(ngModel)]="techId">
                    <mat-option [value]="null">Sin técnico</mat-option>
                    @for (t of techsOfCenter(); track t.id) { <mat-option [value]="t.id">{{ t.name }}</mat-option> }
                  </mat-select></mat-form-field>
                <button mat-stroked-button (click)="assign()" [disabled]="!centerId">Asignar</button>
              }
            </mat-card-content></mat-card>

            @if (c.buyer) {
              <mat-card><mat-card-content>
                <h3>Comprador</h3>
                <div>{{ c.buyer.name }}</div>
                <div class="small">{{ c.buyer.email }} @if (c.buyer.phone) { · {{ c.buyer.phone }} }</div>
                <div class="small muted">{{ c.buyer.city }} {{ c.buyer.province }}</div>
              </mat-card-content></mat-card>
            }

            <mat-card><mat-card-content>
              <h3>Historial</h3>
              @for (h of c.history ?? []; track $index) {
                <div class="small hist">{{ h.created_at | dmyhm }} · {{ h.actor_name ?? (h.actor_type === 'buyer' ? 'Comprador' : '') }}:
                  @if (h.from_status !== h.to_status) { {{ st(h.from_status ?? '').label }} → <strong>{{ st(h.to_status).label }}</strong> }
                  @if (h.note) { <span class="muted">{{ h.note }}</span> }
                </div>
              }
            </mat-card-content></mat-card>
          </div>
        </div>
      }
    </div>
  `,
  styles: [`
    .cols { display: grid; grid-template-columns: 2fr 1fr; gap: 16px; } @media (max-width: 1000px) { .cols { grid-template-columns: 1fr; } }
    h3 { margin: 0; }
    mat-form-field { width: 100%; }
    .msg { border: 1px solid var(--wl-border); border-radius: 8px; padding: 8px 12px; background: #fff; }
    .msg.buyer { background: #f8fafc; }
    .msg.internal { background: #fffbeb; border: 1px dashed #f59e0b; }
    .meta { font-size: 12px; color: var(--wl-muted); margin-bottom: 4px; display: flex; gap: 8px; align-items: center; }
    .hist { padding: 2px 0; }
    ::ng-deep app-auth-img .thumb { width: 96px; height: 96px; object-fit: cover; border-radius: 6px; border: 1px solid var(--wl-border); }
    ::ng-deep .internal-field .mdc-notched-outline > * { border-color: #f59e0b !important; }
  `],
})
export class AdminClaimDetailPage implements OnChanges {
  @Input() id = '';
  private http = inject(HttpClient);
  private notify = inject(Notify);
  auth = inject(StaffAuthService);
  api = API;
  resolution = RESOLUTION_LABEL;
  resolutions = Object.entries(RESOLUTION_LABEL);
  c = signal<Claim | null>(null);
  centers = signal<ServiceCenter[]>([]);
  techs = signal<{ id: number; name: string; service_center_id: number }[]>([]);
  centerSel = signal<number | null>(null);
  techsOfCenter = computed(() => this.techs().filter((t) => t.service_center_id === this.centerSel()));
  body = '';
  visibility: 'public' | 'internal' = 'public';
  photo: File | null = null;
  next = '';
  resolutionValue = '';
  statusMessage = '';
  techId: number | null = null;
  get centerId(): number | null { return this.centerSel(); }
  set centerId(v: number | null) { this.centerSel.set(v); this.techId = null; }

  ngOnChanges(): void {
    if (!this.auth.hasRole('technician')) {
      this.http.get<ServiceCenter[]>(`${API}/service-centers`).subscribe((s) => this.centers.set(s.filter((x) => x.is_active)));
      this.http.get<{ id: number; name: string; service_center_id: number }[]>(`${API}/technicians`).subscribe((t) => this.techs.set(t));
    }
    this.load();
  }

  load(): void {
    this.http.get<{ data: Claim }>(`${API}/claims/${this.id}`).subscribe((r) => this.set(r.data));
  }

  private set(c: Claim): void {
    this.c.set(c);
    this.centerSel.set(c.service_center?.id ?? c.suggested_service_center_id ?? null);
    this.techId = c.assigned_user?.id ?? null;
    this.next = '';
    this.resolutionValue = '';
    this.statusMessage = '';
  }

  st(s: string) {
    return CLAIM_STATUS[s] ?? { label: s || '—', css: '' };
  }

  needsResolution(): boolean {
    return this.next === 'rejected' || this.next === 'closed';
  }

  photosOf(c: Claim, messageId: number) {
    return (c.attachments ?? []).filter((a) => a.claim_message_id === messageId);
  }

  changeStatus(): void {
    this.http.patch<{ data: Claim }>(`${API}/claims/${this.id}/status`, {
      status: this.next, resolution: this.resolutionValue || null, message: this.statusMessage || null,
    }).subscribe({ next: (r) => { this.set(r.data); this.notify.ok('Estado actualizado y comprador notificado'); }, error: (e) => this.notify.error(e) });
  }

  assign(): void {
    this.http.patch<{ data: Claim }>(`${API}/claims/${this.id}/assign`, { service_center_id: this.centerId, assigned_user_id: this.techId })
      .subscribe({ next: (r) => { this.set(r.data); this.notify.ok('Reclamo asignado'); }, error: (e) => this.notify.error(e) });
  }

  send(): void {
    const fd = new FormData();
    fd.append('body', this.body);
    fd.append('visibility', this.visibility);
    if (this.photo) fd.append('photo', this.photo);
    this.http.post<{ data: Claim }>(`${API}/claims/${this.id}/messages`, fd).subscribe({
      next: (r) => { this.set(r.data); this.body = ''; this.photo = null; this.notify.ok(this.visibility === 'public' ? 'Mensaje enviado al comprador' : 'Nota interna guardada'); },
      error: (e) => this.notify.error(e),
    });
  }
}
