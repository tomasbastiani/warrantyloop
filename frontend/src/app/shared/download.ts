import { HttpClient, HttpResponse } from '@angular/common/http';
import { Observable, map } from 'rxjs';

function filenameFrom(res: HttpResponse<Blob>, fallback: string): string {
  const cd = res.headers.get('Content-Disposition') ?? '';
  const m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd);
  return m ? decodeURIComponent(m[1]) : fallback;
}

export function saveBlob(blob: Blob, filename: string): void {
  const url = URL.createObjectURL(blob);
  const a = document.createElement('a');
  a.href = url;
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/** Downloads an authenticated file (the token is added by the interceptor). */
export function downloadFile(http: HttpClient, url: string, fallbackName: string, method: 'GET' | 'POST' = 'GET', body: unknown = {}): Observable<void> {
  const req = method === 'GET'
    ? http.get(url, { responseType: 'blob', observe: 'response' })
    : http.post(url, body, { responseType: 'blob', observe: 'response' });
  return req.pipe(map((res) => saveBlob(res.body as Blob, filenameFrom(res, fallbackName))));
}

/** Loads an authenticated image as an object URL (for <img src>). */
export function blobUrl(http: HttpClient, url: string): Observable<string> {
  return http.get(url, { responseType: 'blob' }).pipe(map((b) => URL.createObjectURL(b)));
}
