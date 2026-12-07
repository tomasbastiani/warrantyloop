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
import { MatTableModule } from '@angular/material/table';
import { API } from '../../core/config';
import { ServiceCenter, StaffUser } from '../../core/models';
import { StaffAuthService } from '../../core/staff-auth.service';
import { confirmDialog } from '../../shared/confirm.dialog';
import { Notify } from '../../shared/notify';

const ROLES = [
  { value: 'owner', label: 'Owner (todo)' },
  { value: 'support', label: 'Atención' },
  { value: 'technician', label: 'Service técnico' },
];

@Component({
  selector: 'app-staff-users',
  standalone: true,
  imports: [ReactiveFormsModule, MatTableModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatCardModule, MatSlideToggleModule],
  template: `
    <div class="page">
      <div class="row">
        <h1 class="page-title">Usuarios del panel</h1>
        <span class="spacer"></span>
        <button mat-flat-button color="primary" (click)="edit(null)"><mat-icon>person_add</mat-icon> Nuevo usuario</button>
      </div>

      @if (editing() !== undefined) {
        <mat-card class="mb">
          <mat-card-content>
            <h3>{{ editing() ? 'Editar usuario' : 'Nuevo usuario' }}</h3>
            <form [formGroup]="form" (ngSubmit)="save()" class="grid-2">
              <mat-form-field><mat-label>Nombre</mat-label><input matInput formControlName="name" /></mat-form-field>
              <mat-form-field><mat-label>Mail</mat-label><input matInput type="email" formControlName="email" /></mat-form-field>
              <mat-form-field>
                <mat-label>{{ editing() ? 'Nueva contraseña (opcional)' : 'Contraseña' }}</mat-label>
                <input matInput type="password" formControlName="password" autocomplete="new-password" />
                <mat-hint>Mínimo 8 caracteres</mat-hint>
              </mat-form-field>
              <mat-form-field>
                <mat-label>Rol</mat-label>
                <mat-select formControlName="role">
                  @for (r of roles; track r.value) { <mat-option [value]="r.value">{{ r.label }}</mat-option> }
                </mat-select>
              </mat-form-field>
              @if (form.value.role === 'technician') {
                <mat-form-field>
                  <mat-label>Service técnico</mat-label>
                  <mat-select formControlName="service_center_id">
                    @for (c of centers(); track c.id) { <mat-option [value]="c.id">{{ c.name }}</mat-option> }
                  </mat-select>
                </mat-form-field>
              }
              <div class="row">
                <button mat-flat-button color="primary" type="submit" [disabled]="form.invalid || saving()">Guardar</button>
                <button mat-button type="button" (click)="editing.set(undefined)">Cancelar</button>
              </div>
            </form>
          </mat-card-content>
        </mat-card>
      }

      <div class="table-wrap">
        <table mat-table [dataSource]="users()">
          <ng-container matColumnDef="name"><th mat-header-cell *matHeaderCellDef>Nombre</th><td mat-cell *matCellDef="let u">{{ u.name }}</td></ng-container>
          <ng-container matColumnDef="email"><th mat-header-cell *matHeaderCellDef>Mail</th><td mat-cell *matCellDef="let u">{{ u.email }}</td></ng-container>
          <ng-container matColumnDef="role"><th mat-header-cell *matHeaderCellDef>Rol</th>
            <td mat-cell *matCellDef="let u">{{ roleLabel(u.role) }}@if (u.service_center) { · {{ u.service_center.name }} }</td></ng-container>
          <ng-container matColumnDef="active"><th mat-header-cell *matHeaderCellDef>Estado</th>
            <td mat-cell *matCellDef="let u"><span class="chip" [class.ok]="u.is_active" [class.muted]="!u.is_active">{{ u.is_active ? 'Activo' : 'Inactivo' }}</span></td></ng-container>
          <ng-container matColumnDef="actions"><th mat-header-cell *matHeaderCellDef></th>
            <td mat-cell *matCellDef="let u">
              <button mat-icon-button (click)="edit(u)" aria-label="Editar"><mat-icon>edit</mat-icon></button>
              @if (u.id !== auth.user()?.id) {
                @if (u.is_active) {
                  <button mat-icon-button (click)="deactivate(u)" aria-label="Desactivar"><mat-icon>block</mat-icon></button>
                } @else {
                  <button mat-icon-button (click)="activate(u)" aria-label="Activar"><mat-icon>check_circle</mat-icon></button>
                }
              }
            </td></ng-container>
          <tr mat-header-row *matHeaderRowDef="cols"></tr>
          <tr mat-row *matRowDef="let row; columns: cols"></tr>
        </table>
      </div>
    </div>
  `,
})
export class StaffUsersPage implements OnInit {
  private http = inject(HttpClient);
  private fb = inject(FormBuilder);
  private notify = inject(Notify);
  private dialog = inject(MatDialog);
  auth = inject(StaffAuthService);
  roles = ROLES;
  cols = ['name', 'email', 'role', 'active', 'actions'];
  users = signal<StaffUser[]>([]);
  centers = signal<ServiceCenter[]>([]);
  editing = signal<StaffUser | null | undefined>(undefined);
  saving = signal(false);
  form = this.fb.group({
    name: ['', Validators.required],
    email: ['', [Validators.required, Validators.email]],
    password: [''],
    role: ['support', Validators.required],
    service_center_id: [null as number | null],
  });

  ngOnInit(): void {
    this.load();
    this.http.get<ServiceCenter[]>(`${API}/service-centers`).subscribe((c) => this.centers.set(c.filter((x) => x.is_active)));
  }

  load(): void {
    this.http.get<StaffUser[]>(`${API}/staff-users`).subscribe((u) => this.users.set(u));
  }

  roleLabel(role: string): string {
    return ROLES.find((r) => r.value === role)?.label ?? role;
  }

  edit(u: StaffUser | null): void {
    this.editing.set(u);
    this.form.reset({ name: u?.name ?? '', email: u?.email ?? '', password: '', role: u?.role ?? 'support', service_center_id: u?.service_center_id ?? null });
    this.form.controls.password.setValidators(u ? [Validators.minLength(8)] : [Validators.required, Validators.minLength(8)]);
    this.form.controls.password.updateValueAndValidity();
  }

  save(): void {
    const u = this.editing();
    this.saving.set(true);
    const body = this.form.getRawValue();
    const req = u ? this.http.put(`${API}/staff-users/${u.id}`, body) : this.http.post(`${API}/staff-users`, body);
    req.subscribe({
      next: () => {
        this.notify.ok('Usuario guardado');
        this.editing.set(undefined);
        this.saving.set(false);
        this.load();
      },
      error: (e) => {
        this.notify.error(e);
        this.saving.set(false);
      },
    });
  }

  deactivate(u: StaffUser): void {
    confirmDialog(this.dialog, { title: 'Desactivar usuario', message: `${u.name} no podrá ingresar al panel.`, confirmText: 'Desactivar', danger: true }).subscribe((ok) => {
      if (ok) this.http.delete(`${API}/staff-users/${u.id}`).subscribe({ next: () => this.load(), error: (e) => this.notify.error(e) });
    });
  }

  activate(u: StaffUser): void {
    this.http.put(`${API}/staff-users/${u.id}`, { is_active: true }).subscribe({ next: () => this.load(), error: (e) => this.notify.error(e) });
  }
}
