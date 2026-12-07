import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { BuyerAuthService } from './buyer-auth.service';
import { StaffRole } from './models';
import { StaffAuthService } from './staff-auth.service';

export const buyerGuard: CanActivateFn = (_route, state) => {
  const auth = inject(BuyerAuthService);
  if (auth.isLoggedIn()) return true;
  auth.returnUrl = state.url;
  return inject(Router).createUrlTree(['/ingresar']);
};

export const staffGuard: CanActivateFn = () => {
  if (inject(StaffAuthService).isLoggedIn()) return true;
  return inject(Router).createUrlTree(['/admin/login']);
};

export function roleGuard(...roles: StaffRole[]): CanActivateFn {
  return () => {
    const auth = inject(StaffAuthService);
    if (auth.hasRole(...roles)) return true;
    return inject(Router).createUrlTree(['/admin']);
  };
}
