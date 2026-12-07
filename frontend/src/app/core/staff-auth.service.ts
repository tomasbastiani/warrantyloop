import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { Observable, tap } from 'rxjs';
import { API } from './config';
import { Brand, StaffRole, StaffUser } from './models';

interface StaffSession {
  token: string;
  user: StaffUser;
  brand: Brand;
}

const KEY = 'wl_staff_session';

@Injectable({ providedIn: 'root' })
export class StaffAuthService {
  private http = inject(HttpClient);
  private router = inject(Router);
  private session = signal<StaffSession | null>(this.restore());

  readonly user = computed(() => this.session()?.user ?? null);
  readonly brand = computed(() => this.session()?.brand ?? null);
  readonly token = computed(() => this.session()?.token ?? null);
  readonly isLoggedIn = computed(() => !!this.session());

  login(email: string, password: string): Observable<StaffSession> {
    return this.http.post<StaffSession>(`${API}/auth/login`, { email, password }).pipe(tap((s) => this.store(s)));
  }

  register(data: Record<string, string>): Observable<StaffSession> {
    return this.http.post<StaffSession>(`${API}/auth/register`, data).pipe(tap((s) => this.store(s)));
  }

  refresh(): void {
    if (!this.session()) return;
    this.http.get<{ user: StaffUser; brand: Brand }>(`${API}/auth/me`).subscribe((me) => {
      const current = this.session();
      if (current) this.store({ ...current, user: me.user, brand: me.brand });
    });
  }

  setBrand(brand: Brand): void {
    const current = this.session();
    if (current) this.store({ ...current, brand });
  }

  hasRole(...roles: StaffRole[]): boolean {
    const role = this.user()?.role;
    return !!role && roles.includes(role);
  }

  logout(callApi = true): void {
    if (callApi && this.session()) {
      this.http.post(`${API}/auth/logout`, {}).subscribe({ error: () => undefined });
    }
    this.clear();
    this.router.navigateByUrl('/admin/login');
  }

  clear(): void {
    localStorage.removeItem(KEY);
    this.session.set(null);
  }

  private store(s: StaffSession): void {
    localStorage.setItem(KEY, JSON.stringify(s));
    this.session.set(s);
  }

  private restore(): StaffSession | null {
    try {
      const raw = localStorage.getItem(KEY);
      return raw ? (JSON.parse(raw) as StaffSession) : null;
    } catch {
      return null;
    }
  }
}
