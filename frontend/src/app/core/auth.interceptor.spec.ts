import { HttpClient, HttpErrorResponse, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { apiArea, authInterceptor } from './auth.interceptor';
import { BuyerAuthService } from './buyer-auth.service';
import { StaffAuthService } from './staff-auth.service';

describe('authInterceptor', () => {
  let http: HttpClient;
  let ctrl: HttpTestingController;

  beforeEach(() => {
    localStorage.setItem('wl_staff_session', JSON.stringify({ token: 'STAFF', user: { id: 1, name: 'O', role: 'owner' }, brand: { id: 1 } }));
    localStorage.setItem('wl_buyer_session', JSON.stringify({ token: 'BUYER', buyer: { id: 2 }, brandSlug: 'acme' }));
    TestBed.configureTestingModule({
      providers: [provideRouter([{ path: '**', children: [] }]), provideHttpClient(withInterceptors([authInterceptor])), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpClient);
    ctrl = TestBed.inject(HttpTestingController);
  });

  afterEach(() => {
    ctrl.verify();
    localStorage.clear();
  });

  it('classifies URLs by area', () => {
    expect(apiArea('/api/v1/public/brands/acme')).toBe('public');
    expect(apiArea('/api/v1/buyer/warranties')).toBe('buyer');
    expect(apiArea('/api/v1/claims/1')).toBe('staff');
    expect(apiArea('https://example.com/x')).toBe('none');
  });

  it('sends the buyer token only to buyer endpoints', () => {
    http.get('/api/v1/buyer/warranties').subscribe();
    expect(ctrl.expectOne('/api/v1/buyer/warranties').request.headers.get('Authorization')).toBe('Bearer BUYER');
  });

  it('sends the staff token to panel endpoints', () => {
    http.get('/api/v1/warranties').subscribe();
    expect(ctrl.expectOne('/api/v1/warranties').request.headers.get('Authorization')).toBe('Bearer STAFF');
  });

  it('sends no token to public endpoints', () => {
    http.get('/api/v1/public/brands/acme').subscribe();
    expect(ctrl.expectOne('/api/v1/public/brands/acme').request.headers.has('Authorization')).toBeFalse();
  });

  it('clears only the buyer session on a buyer 401', () => {
    const buyer = TestBed.inject(BuyerAuthService);
    const staff = TestBed.inject(StaffAuthService);
    http.get('/api/v1/buyer/me').subscribe({ error: (e: HttpErrorResponse) => expect(e.status).toBe(401) });
    ctrl.expectOne('/api/v1/buyer/me').flush({ message: 'No autenticado.' }, { status: 401, statusText: 'Unauthorized' });
    expect(buyer.token()).toBeNull();
    expect(staff.token()).toBe('STAFF');
  });
});
