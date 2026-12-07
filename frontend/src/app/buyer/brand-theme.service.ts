import { HttpClient } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Observable, of, tap } from 'rxjs';
import { API, DEFAULT_BRAND_SLUG } from '../core/config';
import { Brand } from '../core/models';

const KEY = 'wl_brand_slug';

/** Public data of the brand the buyer is using; applies its color to the app. */
@Injectable({ providedIn: 'root' })
export class BrandThemeService {
  private http = inject(HttpClient);
  readonly brand = signal<Brand | null>(null);

  currentSlug(): string {
    return localStorage.getItem(KEY) || DEFAULT_BRAND_SLUG;
  }

  load(slug: string = this.currentSlug()): Observable<Brand> {
    const current = this.brand();
    if (current && current.slug === slug) return of(current);
    return this.http.get<Brand>(`${API}/public/brands/${encodeURIComponent(slug)}`).pipe(tap((b) => this.apply(b)));
  }

  apply(b: Brand): void {
    localStorage.setItem(KEY, b.slug);
    this.brand.set(b);
    document.documentElement.style.setProperty('--brand-color', b.primary_color || '#C2410C');
    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', b.primary_color || '#C2410C');
    document.title = b.name;
  }
}
