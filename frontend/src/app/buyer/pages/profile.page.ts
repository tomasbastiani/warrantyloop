import { HttpClient } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatDialog } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { BuyerAuthService } from '../../core/buyer-auth.service';
import { API } from '../../core/config';
import { Buyer, PROVINCES } from '../../core/models';
import { confirmDialog } from '../../shared/confirm.dialog';
import { Notify } from '../../shared/notify';
import { DmyPipe } from '../../shared/pipes';
import { BrandThemeService } from '../brand-theme.service';

@Component({
  selector: 'app-profile',
  standalone: true,
  imports: [ReactiveFormsModule, MatCardModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatSlideToggleModule, MatButtonModule, MatIconModule, DmyPipe],
  template: `
    <div class="page-narrow stack">
      <h1 class="page-title">Mi perfil</h1>
      <mat-card>
        <mat-card-content>
          <p class="muted small">Mail: <strong>{{ buyer()?.email }}</strong></p>
          <form [formGroup]="form" (ngSubmit)="save()" class="stack">
            <mat-form-field><mat-label>Nombre y apellido</mat-label><input matInput formControlName="name" /></mat-form-field>
            <mat-form-field><mat-label>Teléfono</mat-label><input matInput formControlName="phone" inputmode="tel" /></mat-form-field>
            <mat-form-field>
              <mat-label>Provincia</mat-label>
              <mat-select formControlName="province">@for (p of provinces; track p) { <mat-option [value]="p">{{ p }}</mat-option> }</mat-select>
            </mat-form-field>
            <mat-form-field><mat-label>Localidad</mat-label><input matInput formControlName="city" /></mat-form-field>
            <button mat-flat-button class="brand-btn" type="submit" [disabled]="form.invalid || saving()">Guardar</button>
          </form>
        </mat-card-content>
      </mat-card>

      <mat-card>
        <mat-card-content>
          <h3>Consentimientos</h3>
          <p class="small">Uso de datos para gestionar tus garantías: aceptado el {{ buyer()?.privacy_consent_at | dmy }}.</p>
          <mat-slide-toggle [checked]="!!buyer()?.marketing_consent" (change)="toggleMarketing($event.checked)">
            {{ theme.brand()?.marketing_consent_text || 'Recibir novedades y promociones' }}
          </mat-slide-toggle>
        </mat-card-content>
      </mat-card>

      <mat-card>
        <mat-card-content>
          <h3>Mis datos</h3>
          <div class="stack">
            <button mat-stroked-button (click)="exportData()" [disabled]="busy()"><mat-icon>download</mat-icon> Descargar mis datos</button>
            <button mat-stroked-button color="warn" (click)="deleteAccount()" [disabled]="busy()"><mat-icon>delete_forever</mat-icon> Eliminar mi cuenta</button>
          </div>
        </mat-card-content>
      </mat-card>

      <button mat-button (click)="auth.logout()"><mat-icon>logout</mat-icon> Cerrar sesión</button>
    </div>
  `,
  styles: ['h3 { margin-top: 0; }'],
})
export class ProfilePage implements OnInit {
  private http = inject(HttpClient);
  private fb = inject(FormBuilder);
  private notify = inject(Notify);
  private dialog = inject(MatDialog);
  auth = inject(BuyerAuthService);
  theme = inject(BrandThemeService);
  provinces = PROVINCES;
  buyer = signal<Buyer | null>(null);
  saving = signal(false);
  busy = signal(false);
  form = this.fb.nonNullable.group({ name: ['', Validators.required], phone: [''], province: [''], city: [''] });

  ngOnInit(): void {
    this.http.get<{ data: Buyer }>(`${API}/buyer/me`).subscribe((r) => this.set(r.data));
  }

  private set(b: Buyer): void {
    this.buyer.set(b);
    this.auth.updateBuyer(b);
    this.form.patchValue({ name: b.name ?? '', phone: b.phone ?? '', province: b.province ?? '', city: b.city ?? '' });
  }

  save(): void {
    this.saving.set(true);
    this.http.put<{ data: Buyer }>(`${API}/buyer/me`, this.form.getRawValue()).subscribe({
      next: (r) => { this.set(r.data); this.saving.set(false); this.notify.ok('Datos guardados'); },
      error: (e) => { this.saving.set(false); this.notify.error(e); },
    });
  }

  toggleMarketing(value: boolean): void {
    this.http.put<{ data: Buyer }>(`${API}/buyer/me`, { marketing_consent: value }).subscribe({
      next: (r) => { this.set(r.data); this.notify.ok(value ? 'Vas a recibir novedades' : 'Ya no vas a recibir novedades'); },
      error: (e) => this.notify.error(e),
    });
  }

  exportData(): void {
    this.busy.set(true);
    this.http.post(`${API}/buyer/me/export`, {}, { responseType: 'blob' }).subscribe({
      next: (blob) => {
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'mis-datos.json';
        a.click();
        URL.revokeObjectURL(url);
        this.busy.set(false);
      },
      error: (e) => { this.busy.set(false); this.notify.error(e); },
    });
  }

  deleteAccount(): void {
    confirmDialog(this.dialog, {
      title: 'Eliminar mi cuenta',
      message: 'Se borran tus datos personales, tickets y fotos. Tus garantías dejarán de estar asociadas a vos y no vas a poder hacer reclamos sobre ellas. Esta acción no se puede deshacer.',
      confirmText: 'Eliminar definitivamente',
      danger: true,
      typeToConfirm: 'ELIMINAR',
    }).subscribe((ok) => {
      if (!ok) return;
      this.busy.set(true);
      this.http.delete(`${API}/buyer/me`, { body: { confirm: 'ELIMINAR' } }).subscribe({
        next: () => { this.notify.ok('Tu cuenta fue eliminada'); this.auth.logout(false); },
        error: (e) => { this.busy.set(false); this.notify.error(e); },
      });
    });
  }
}
