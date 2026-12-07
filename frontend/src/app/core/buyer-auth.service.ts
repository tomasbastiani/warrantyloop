import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { Observable, tap } from 'rxjs';
import { API } from './config';
import { Buyer } from './models';

interface BuyerSession {
  token: string;
  buyer: Buyer;
  brandSlug: string;
}

export interface RequestCodeResponse {
  message: string;
  expires_in: number;
  resend_in: number;
  dev_code?: string;
}

export interface VerifyPayload {
  brand_slug: string;
  email: string;
  code: string;
  name?: string;
  privacy_consent?: boolean;
  marketing_consent?: boolean;
  province?: string;
  city?: string;
}

const KEY = 'wl_buyer_session';

@Injectable({ providedIn: 'root' })
export class BuyerAuthService {
  private http = inject(HttpClient);
  private router = inject(Router);
  private session = signal<BuyerSession | null>(this.restore());

  readonly buyer = computed(() => this.session()?.buyer ?? null);
  readonly token = computed(() => this.session()?.token ?? null);
  readonly brandSlug = computed(() => this.session()?.brandSlug ?? null);
  readonly isLoggedIn = computed(() => !!this.session());

  /** Where to go after logging in (set by guards / QR landing). */
  returnUrl: string | null = null;

  requestCode(brandSlug: string, email: string): Observable<RequestCodeResponse> {
    return this.http.post<RequestCodeResponse>(`${API}/buyer/auth/request-code`, { brand_slug: brandSlug, email });
  }

  verify(payload: VerifyPayload): Observable<{ token: string; buyer: Buyer; is_new: boolean }> {
    return this.http
      .post<{ token: string; buyer: Buyer; is_new: boolean }>(`${API}/buyer/auth/verify`, payload)
      .pipe(tap((r) => this.store({ token: r.token, buyer: r.buyer, brandSlug: payload.brand_slug })));
  }

  updateBuyer(buyer: Buyer): void {
    const s = this.session();
    if (s) this.store({ ...s, buyer });
  }

  logout(callApi = true): void {
    if (callApi && this.session()) {
      this.http.post(`${API}/buyer/auth/logout`, {}).subscribe({ error: () => undefined });
    }
    const slug = this.brandSlug();
    this.clear();
    this.router.navigate(slug ? ['/b', slug] : ['/']);
  }

  clear(): void {
    localStorage.removeItem(KEY);
    this.session.set(null);
  }

  private store(s: BuyerSession): void {
    localStorage.setItem(KEY, JSON.stringify(s));
    this.session.set(s);
  }

  private restore(): BuyerSession | null {
    try {
      const raw = localStorage.getItem(KEY);
      return raw ? (JSON.parse(raw) as BuyerSession) : null;
    } catch {
      return null;
    }
  }
}
