import { Component, OnInit, inject } from '@angular/core';
import { Router } from '@angular/router';
import { StaffAuthService } from '../../core/staff-auth.service';

/** Sends each role to its main screen. */
@Component({ selector: 'app-admin-home', standalone: true, template: '' })
export class AdminHomePage implements OnInit {
  private auth = inject(StaffAuthService);
  private router = inject(Router);

  ngOnInit(): void {
    const role = this.auth.user()?.role;
    const target = role === 'technician' ? '/admin/reclamos' : role === 'owner' ? '/admin/dashboard' : '/admin/revision';
    this.router.navigateByUrl(target, { replaceUrl: true });
  }
}
