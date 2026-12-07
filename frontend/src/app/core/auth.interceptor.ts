import { HttpErrorResponse, HttpInterceptorFn } from '@angular/common/http';
import { inject } from '@angular/core';
import { catchError, throwError } from 'rxjs';
import { API } from './config';
import { BuyerAuthService } from './buyer-auth.service';
import { StaffAuthService } from './staff-auth.service';

/** Which area (and so which token) an API URL belongs to. */
export function apiArea(url: string): 'public' | 'buyer' | 'staff' | 'none' {
  if (!url.startsWith(API)) return 'none';
  const path = url.substring(API.length);
  if (path.startsWith('/public/') || path === '/health') return 'public';
  if (path.startsWith('/buyer/')) return 'buyer';
  return 'staff';
}

/** Adds the token of the right area (buyer or staff) and handles expired sessions. */
export const authInterceptor: HttpInterceptorFn = (req, next) => {
  const buyerAuth = inject(BuyerAuthService);
  const staffAuth = inject(StaffAuthService);
  const area = apiArea(req.url);
  const token = area === 'buyer' ? buyerAuth.token() : area === 'staff' ? staffAuth.token() : null;
  const authReq = token ? req.clone({ setHeaders: { Authorization: `Bearer ${token}` } }) : req;
  const isAuthCall = /\/auth\/(login|register|request-code|verify)$/.test(req.url);

  return next(authReq).pipe(
    catchError((err: HttpErrorResponse) => {
      if (err.status === 401 && token && !isAuthCall) {
        if (area === 'buyer') buyerAuth.logout(false);
        if (area === 'staff') staffAuth.logout(false);
      }
      return throwError(() => err);
    }),
  );
};
