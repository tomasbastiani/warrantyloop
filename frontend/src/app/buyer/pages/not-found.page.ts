import { Component } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { RouterLink } from '@angular/router';

@Component({
  selector: 'app-not-found',
  standalone: true,
  imports: [RouterLink, MatIconModule, MatButtonModule],
  template: `
    <div class="page-narrow empty">
      <mat-icon>search_off</mat-icon>
      <h2>No encontramos esta página</h2>
      <a mat-flat-button class="brand-btn" routerLink="/">Ir al inicio</a>
    </div>
  `,
})
export class NotFoundPage {}
