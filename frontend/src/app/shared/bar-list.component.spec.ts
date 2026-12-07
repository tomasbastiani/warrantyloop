import { TestBed } from '@angular/core/testing';
import { BarListComponent } from './bar-list.component';

describe('BarListComponent', () => {
  it('scales bars to the largest value and shows labels', () => {
    const fixture = TestBed.createComponent(BarListComponent);
    fixture.componentInstance.items = [{ label: 'Córdoba', value: 10 }, { label: 'Salta', value: 5 }];
    fixture.detectChanges();
    const fills = fixture.nativeElement.querySelectorAll('.fill') as NodeListOf<HTMLElement>;
    expect(fills.length).toBe(2);
    expect(fills[0].style.width).toBe('100%');
    expect(fills[1].style.width).toBe('50%');
    expect(fixture.nativeElement.textContent).toContain('Córdoba');
  });

  it('shows an empty state', () => {
    const fixture = TestBed.createComponent(BarListComponent);
    fixture.componentInstance.items = [];
    fixture.detectChanges();
    expect(fixture.nativeElement.textContent).toContain('Sin datos');
  });
});
