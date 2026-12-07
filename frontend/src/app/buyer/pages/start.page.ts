import { Component, OnInit, inject } from '@angular/core';
import { Router } from '@angular/router';
import { BuyerAuthService } from '../../core/buyer-auth.service';
import { BrandThemeService } from '../brand-theme.service';

@Component({ selector: 'app-start', standalone: true, template: '' })
export class StartPage implements OnInit {
  private auth = inject(BuyerAuthService);
  private theme = inject(BrandThemeService);
  private router = inject(Router);

  ngOnInit(): void {
    if (this.auth.isLoggedIn()) {
      this.router.navigateByUrl('/garantias', { replaceUrl: true });
    } else {
      this.router.navigate(['/b', this.theme.currentSlug()], { replaceUrl: true });
    }
  }
}
