import { HttpErrorResponse } from '@angular/common/http';
import { Component, OnDestroy, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { Router } from '@angular/router';
import { BuyerAuthService } from '../../core/buyer-auth.service';
import { apiErrorMessage } from '../../core/errors';
import { PROVINCES } from '../../core/models';
import { BrandThemeService } from '../brand-theme.service';

type Step = 'email' | 'code' | 'profile';

@Component({
  selector: 'app-buyer-login',
  standalone: true,
  imports: [ReactiveFormsModule, MatFormFieldModule, MatInputModule, MatButtonModule, MatCheckboxModule, MatSelectModule, MatProgressBarModule, MatIconModule],
  template: `
    <div class="page-narrow">
      @if (loading()) { <mat-progress-bar mode="indeterminate" /> }
      <h1 class="page-title">Ingresá con tu mail</h1>

      @if (step() === 'email') {
        <p class="muted">Te enviamos un código de 6 dígitos. No necesitás contraseña.</p>
        <form [formGroup]="emailForm" (ngSubmit)="sendCode()" class="stack">
          <mat-form-field>
            <mat-label>Tu mail</mat-label>
            <input matInput type="email" formControlName="email" autocomplete="email" inputmode="email" />
          </mat-form-field>
          @if (error()) { <div class="banner danger">{{ error() }}</div> }
          <button mat-flat-button class="brand-btn" type="submit" [disabled]="emailForm.invalid || loading()">Enviarme el código</button>
        </form>
      }

      @if (step() === 'code' || step() === 'profile') {
        <p class="muted">Enviamos el código a <strong>{{ emailForm.value.email }}</strong>.
          <button mat-button type="button" (click)="changeEmail()">Cambiar mail</button></p>
        @if (devCode()) {
          <div class="banner info"><mat-icon>developer_mode</mat-icon><span>Modo desarrollo: tu código es <strong>{{ devCode() }}</strong></span></div>
        }
        <form [formGroup]="codeForm" (ngSubmit)="verify()" class="stack">
          <mat-form-field>
            <mat-label>Código de 6 dígitos</mat-label>
            <input matInput formControlName="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" />
          </mat-form-field>

          @if (step() === 'profile') {
            <h2 class="sub">Es tu primera vez: completá tus datos</h2>
            <mat-form-field><mat-label>Nombre y apellido</mat-label><input matInput formControlName="name" autocomplete="name" /></mat-form-field>
            <mat-form-field>
              <mat-label>Provincia</mat-label>
              <mat-select formControlName="province">@for (p of provinces; track p) { <mat-option [value]="p">{{ p }}</mat-option> }</mat-select>
            </mat-form-field>
            <mat-form-field><mat-label>Localidad</mat-label><input matInput formControlName="city" /></mat-form-field>
            <mat-checkbox formControlName="privacy_consent" class="consent">
              {{ theme.brand()?.privacy_text }} <strong>(obligatorio)</strong>
            </mat-checkbox>
            <mat-checkbox formControlName="marketing_consent" class="consent">
              {{ theme.brand()?.marketing_consent_text }} (opcional)
            </mat-checkbox>
          }

          @if (error()) { <div class="banner danger">{{ error() }}</div> }
          <button mat-flat-button class="brand-btn" type="submit" [disabled]="loading() || !canVerify()">
            {{ step() === 'profile' ? 'Crear mi cuenta' : 'Ingresar' }}
          </button>
          <button mat-button type="button" (click)="sendCode()" [disabled]="countdown() > 0 || loading()">
            {{ countdown() > 0 ? 'Reenviar código en ' + countdown() + ' s' : 'Reenviar código' }}
          </button>
        </form>
      }
    </div>
  `,
  styles: ['.sub { font-size: 16px; margin: 8px 0 0; } .consent { display: block; } ::ng-deep .consent label { white-space: normal; line-height: 1.4; }'],
})
export class BuyerLoginPage implements OnInit, OnDestroy {
  private fb = inject(FormBuilder);
  private auth = inject(BuyerAuthService);
  private router = inject(Router);
  theme = inject(BrandThemeService);
  provinces = PROVINCES;
  step = signal<Step>('email');
  loading = signal(false);
  error = signal<string | null>(null);
  devCode = signal<string | null>(null);
  countdown = signal(0);
  private timer?: ReturnType<typeof setInterval>;

  emailForm = this.fb.nonNullable.group({ email: ['', [Validators.required, Validators.email]] });
  codeForm = this.fb.nonNullable.group({
    code: ['', [Validators.required, Validators.pattern(/^\d{6}$/)]],
    name: [''],
    province: [''],
    city: [''],
    privacy_consent: [false],
    marketing_consent: [false],
  });

  ngOnInit(): void {
    if (this.auth.isLoggedIn()) this.router.navigateByUrl('/garantias');
    this.theme.load().subscribe({ error: () => undefined });
  }

  ngOnDestroy(): void {
    clearInterval(this.timer);
  }

  canVerify(): boolean {
    const v = this.codeForm.getRawValue();
    if (!/^\d{6}$/.test(v.code)) return false;
    if (this.step() === 'profile') return !!v.name.trim() && v.privacy_consent;
    return true;
  }

  sendCode(): void {
    if (this.emailForm.invalid) return;
    this.loading.set(true);
    this.error.set(null);
    this.auth.requestCode(this.theme.currentSlug(), this.emailForm.getRawValue().email).subscribe({
      next: (r) => {
        this.loading.set(false);
        this.devCode.set(r.dev_code ?? null);
        if (this.step() === 'email') this.step.set('code');
        this.startCountdown(r.resend_in);
      },
      error: (e: HttpErrorResponse) => {
        this.loading.set(false);
        this.error.set(apiErrorMessage(e));
        if (e.status === 429 && e.error?.retry_after) {
          if (this.step() === 'email') this.step.set('code');
          this.startCountdown(e.error.retry_after);
        }
      },
    });
  }

  verify(): void {
    if (!this.canVerify()) return;
    const v = this.codeForm.getRawValue();
    this.loading.set(true);
    this.error.set(null);
    this.auth.verify({
      brand_slug: this.theme.currentSlug(),
      email: this.emailForm.getRawValue().email,
      code: v.code,
      ...(this.step() === 'profile'
        ? { name: v.name, province: v.province || undefined, city: v.city || undefined, privacy_consent: v.privacy_consent, marketing_consent: v.marketing_consent }
        : {}),
    }).subscribe({
      next: () => {
        const target = this.auth.returnUrl ?? '/garantias';
        this.auth.returnUrl = null;
        this.router.navigateByUrl(target);
      },
      error: (e: HttpErrorResponse) => {
        this.loading.set(false);
        if (e.status === 422 && e.error?.needs_profile) {
          this.step.set('profile');
          if (this.step() === 'profile' && !this.codeForm.value.name) {
            this.error.set(null);
            return;
          }
        }
        this.error.set(apiErrorMessage(e));
      },
    });
  }

  changeEmail(): void {
    this.step.set('email');
    this.devCode.set(null);
    this.codeForm.reset();
    this.error.set(null);
  }

  private startCountdown(seconds: number): void {
    clearInterval(this.timer);
    this.countdown.set(seconds);
    this.timer = setInterval(() => {
      this.countdown.update((c) => Math.max(0, c - 1));
      if (this.countdown() === 0) clearInterval(this.timer);
    }, 1000);
  }
}
