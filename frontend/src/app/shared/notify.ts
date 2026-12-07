import { Injectable, inject } from '@angular/core';
import { MatSnackBar } from '@angular/material/snack-bar';
import { apiErrorMessage } from '../core/errors';

@Injectable({ providedIn: 'root' })
export class Notify {
  private snack = inject(MatSnackBar);

  ok(message: string): void {
    this.snack.open(message, 'OK', { duration: 3500 });
  }

  error(err: unknown, fallback?: string): void {
    this.snack.open(apiErrorMessage(err, fallback), 'Cerrar', { duration: 6000 });
  }
}
