import { HttpClient } from '@angular/common/http';
import { Component, Input, OnChanges, OnDestroy, inject, signal } from '@angular/core';

/** <img> for files behind an authenticated endpoint (token added by the interceptor). */
@Component({
  selector: 'app-auth-img',
  standalone: true,
  template: `
    @if (src()) {
      <a [href]="src()" target="_blank" rel="noopener"><img [src]="src()" [alt]="alt" [class]="cls" /></a>
    } @else {
      <span [class]="cls + ' ph'"></span>
    }
  `,
  styles: ['.ph { display: inline-block; background: #f5f5f4; }'],
})
export class AuthImgComponent implements OnChanges, OnDestroy {
  @Input({ required: true }) url = '';
  @Input() alt = 'Foto';
  @Input() cls = '';
  private http = inject(HttpClient);
  src = signal<string | null>(null);

  ngOnChanges(): void {
    this.revoke();
    this.http.get(this.url, { responseType: 'blob' }).subscribe({ next: (b) => this.src.set(URL.createObjectURL(b)), error: () => undefined });
  }

  ngOnDestroy(): void {
    this.revoke();
  }

  private revoke(): void {
    const s = this.src();
    if (s) URL.revokeObjectURL(s);
    this.src.set(null);
  }
}
