import { HttpErrorResponse } from '@angular/common/http';

/** Human readable message (Spanish) from an API error. */
export function apiErrorMessage(err: unknown, fallback = 'Ocurrió un error. Probá de nuevo.'): string {
  if (err instanceof HttpErrorResponse) {
    if (err.status === 0) return 'Sin conexión. Revisá tu internet y probá de nuevo.';
    const body = err.error as { message?: string; errors?: Record<string, string[]> } | null;
    if (body?.errors) {
      const first = Object.values(body.errors)[0];
      if (first?.length) return first[0];
    }
    if (body?.message) return body.message;
    if (err.status === 403) return 'No tenés permiso para esta acción.';
    if (err.status === 404) return 'No encontramos lo que buscás.';
    if (err.status === 429) return 'Demasiados intentos. Esperá un momento.';
  }
  return fallback;
}

export function apiFieldErrors(err: unknown): Record<string, string> {
  const out: Record<string, string> = {};
  if (err instanceof HttpErrorResponse && err.error?.errors) {
    for (const [k, v] of Object.entries(err.error.errors as Record<string, string[]>)) out[k] = v[0];
  }
  return out;
}
