import { Injectable, signal } from '@angular/core';
import { ProductModel } from '../core/models';

export interface Draft {
  model: ProductModel;
  serial: string | null;
  source: 'qr_model' | 'qr_unit' | 'web';
}

const KEY = 'wl_registration_draft';

/** Product chosen on the landing page, kept across the login step. */
@Injectable({ providedIn: 'root' })
export class RegistrationDraft {
  readonly draft = signal<Draft | null>(this.restore());

  set(d: Draft): void {
    sessionStorage.setItem(KEY, JSON.stringify(d));
    this.draft.set(d);
  }

  clear(): void {
    sessionStorage.removeItem(KEY);
    this.draft.set(null);
  }

  private restore(): Draft | null {
    try {
      const raw = sessionStorage.getItem(KEY);
      return raw ? (JSON.parse(raw) as Draft) : null;
    } catch {
      return null;
    }
  }
}
