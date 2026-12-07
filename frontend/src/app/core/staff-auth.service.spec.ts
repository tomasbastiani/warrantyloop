import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { StaffAuthService } from './staff-auth.service';

describe('StaffAuthService', () => {
  let service: StaffAuthService;
  let ctrl: HttpTestingController;

  beforeEach(() => {
    localStorage.clear();
    TestBed.configureTestingModule({ providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()] });
    service = TestBed.inject(StaffAuthService);
    ctrl = TestBed.inject(HttpTestingController);
  });

  afterEach(() => localStorage.clear());

  it('stores the session after login and checks roles', () => {
    service.login('soporte@demo.test', 'x').subscribe();
    ctrl.expectOne('/api/v1/auth/login').flush({ token: 'T', user: { id: 1, name: 'S', email: 's', role: 'support' }, brand: { id: 1, name: 'B' } });

    expect(service.token()).toBe('T');
    expect(service.hasRole('owner', 'support')).toBeTrue();
    expect(service.hasRole('owner')).toBeFalse();
    expect(JSON.parse(localStorage.getItem('wl_staff_session') ?? '{}').token).toBe('T');
  });

  it('clears the session', () => {
    service.login('a', 'b').subscribe();
    ctrl.expectOne('/api/v1/auth/login').flush({ token: 'T', user: { id: 1, role: 'owner' }, brand: { id: 1 } });
    service.clear();
    expect(service.token()).toBeNull();
    expect(localStorage.getItem('wl_staff_session')).toBeNull();
  });
});
