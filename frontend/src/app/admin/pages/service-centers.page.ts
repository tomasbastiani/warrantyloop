import { HttpClient } from '@angular/common/http';
import { Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatTableModule } from '@angular/material/table';
import { API } from '../../core/config';
import { PROVINCES, ServiceCenter } from '../../core/models';
import { Notify } from '../../shared/notify';

@Component({
  selector: 'app-service-centers',
  standalone: true,
  imports: [ReactiveFormsModule, MatTableModule, MatButtonModule, MatIconModule, MatFormFieldModule, MatInputModule, MatSelectModule, MatCardModule],
  template: `
    <div class="page">
      <div class="row">
        <h1 class="page-title">Service técnicos</h1>
        <span class="spacer"></span>
        <button mat-flat-button color="primary" (click)="edit(null)"><mat-icon>add</mat-icon> Nuevo service</button>
      </div>
      @if (editing() !== undefined) {
        <mat-card class="mb">
          <mat-card-content>
            <form [formGroup]="form" (ngSubmit)="save()" class="grid-2">
              <mat-form-field><mat-label>Nombre</mat-label><input matInput formControlName="name" /></mat-form-field>
              <mat-form-field><mat-label>Dirección</mat-label><input matInput formControlName="address" /></mat-form-field>
              <mat-form-field><mat-label>Localidad</mat-label><input matInput formControlName="city" /></mat-form-field>
              <mat-form-field><mat-label>Provincia</mat-label>
                <mat-select formControlName="province">@for (p of provinces; track p) { <mat-option [value]="p">{{ p }}</mat-option> }</mat-select>
              </mat-form-field>
              <mat-form-field><mat-label>Teléfono</mat-label><input matInput formControlName="phone" /></mat-form-field>
              <mat-form-field><mat-label>Mail</mat-label><input matInput type="email" formControlName="email" /></mat-form-field>
              <div class="row">
                <button mat-flat-button color="primary" type="submit" [disabled]="form.invalid">Guardar</button>
                <button mat-button type="button" (click)="editing.set(undefined)">Cancelar</button>
              </div>
            </form>
          </mat-card-content>
        </mat-card>
      }
      @if (centers().length === 0) {
        <div class="empty"><mat-icon>store</mat-icon><p>Todavía no cargaste service técnicos.</p></div>
      } @else {
        <div class="table-wrap">
          <table mat-table [dataSource]="centers()">
            <ng-container matColumnDef="name"><th mat-header-cell *matHeaderCellDef>Nombre</th><td mat-cell *matCellDef="let c">{{ c.name }}</td></ng-container>
            <ng-container matColumnDef="place"><th mat-header-cell *matHeaderCellDef>Ubicación</th><td mat-cell *matCellDef="let c">{{ c.city }}, {{ c.province }}</td></ng-container>
            <ng-container matColumnDef="contact"><th mat-header-cell *matHeaderCellDef>Contacto</th><td mat-cell *matCellDef="let c">{{ c.phone }} {{ c.email }}</td></ng-container>
            <ng-container matColumnDef="techs"><th mat-header-cell *matHeaderCellDef>Técnicos</th><td mat-cell *matCellDef="let c">{{ c.technicians_count }}</td></ng-container>
            <ng-container matColumnDef="active"><th mat-header-cell *matHeaderCellDef>Estado</th>
              <td mat-cell *matCellDef="let c"><span class="chip" [class.ok]="c.is_active">{{ c.is_active ? 'Activo' : 'Inactivo' }}</span></td></ng-container>
            <ng-container matColumnDef="actions"><th mat-header-cell *matHeaderCellDef></th>
              <td mat-cell *matCellDef="let c">
                <button mat-icon-button (click)="edit(c)" aria-label="Editar"><mat-icon>edit</mat-icon></button>
                <button mat-icon-button (click)="toggle(c)" [attr.aria-label]="c.is_active ? 'Desactivar' : 'Activar'"><mat-icon>{{ c.is_active ? 'block' : 'check_circle' }}</mat-icon></button>
              </td></ng-container>
            <tr mat-header-row *matHeaderRowDef="cols"></tr>
            <tr mat-row *matRowDef="let row; columns: cols"></tr>
          </table>
        </div>
      }
    </div>
  `,
})
export class ServiceCentersPage implements OnInit {
  private http = inject(HttpClient);
  private fb = inject(FormBuilder);
  private notify = inject(Notify);
  provinces = PROVINCES;
  cols = ['name', 'place', 'contact', 'techs', 'active', 'actions'];
  centers = signal<ServiceCenter[]>([]);
  editing = signal<ServiceCenter | null | undefined>(undefined);
  form = this.fb.group({
    name: ['', Validators.required], address: [''], city: [''], province: [''], phone: [''], email: ['', Validators.email],
  });

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.http.get<ServiceCenter[]>(`${API}/service-centers`).subscribe((c) => this.centers.set(c));
  }

  edit(c: ServiceCenter | null): void {
    this.editing.set(c);
    this.form.reset({ name: c?.name ?? '', address: c?.address ?? '', city: c?.city ?? '', province: c?.province ?? '', phone: c?.phone ?? '', email: c?.email ?? '' });
  }

  save(): void {
    const c = this.editing();
    const req = c ? this.http.put(`${API}/service-centers/${c.id}`, this.form.value) : this.http.post(`${API}/service-centers`, this.form.value);
    req.subscribe({
      next: () => {
        this.notify.ok('Service guardado');
        this.editing.set(undefined);
        this.load();
      },
      error: (e) => this.notify.error(e),
    });
  }

  toggle(c: ServiceCenter): void {
    this.http.put(`${API}/service-centers/${c.id}`, { is_active: !c.is_active }).subscribe({ next: () => this.load(), error: (e) => this.notify.error(e) });
  }
}
