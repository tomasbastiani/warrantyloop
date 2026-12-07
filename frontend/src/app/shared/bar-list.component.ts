import { Component, Input, computed, signal } from '@angular/core';

export interface BarItem {
  label: string;
  value: number;
  /** Optional text shown instead of the raw value. */
  display?: string;
}

/**
 * Horizontal single-series bar list: one hue, thin bars, value as text in the
 * text ink, hover title per bar. Accessible as a list (label + value).
 */
@Component({
  selector: 'app-bar-list',
  standalone: true,
  template: `
    <ul class="bars" [attr.aria-label]="label">
      @for (b of rows(); track b.label) {
        <li [title]="b.label + ': ' + (b.display ?? b.value)">
          <span class="lbl">{{ b.label }}</span>
          <span class="track"><span class="fill" [style.width.%]="b.pct"></span></span>
          <span class="val">{{ b.display ?? b.value }}</span>
        </li>
      } @empty { <li class="muted small">Sin datos para este período.</li> }
    </ul>
  `,
  styles: [`
    .bars { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
    li { display: grid; grid-template-columns: minmax(90px, 38%) 1fr auto; align-items: center; gap: 8px; font-size: 13px; }
    .lbl { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .track { height: 10px; background: #f1f0ee; border-radius: 0 4px 4px 0; }
    .fill { display: block; height: 100%; background: var(--chart-color, #c2410c); border-radius: 0 4px 4px 0; min-width: 2px; }
    li:hover .fill { filter: brightness(0.85); }
    .val { font-variant-numeric: tabular-nums; min-width: 32px; text-align: right; }
  `],
})
export class BarListComponent {
  @Input() label = '';
  private data = signal<BarItem[]>([]);
  @Input() set items(v: BarItem[] | null | undefined) {
    this.data.set(v ?? []);
  }
  rows = computed(() => {
    const max = Math.max(1, ...this.data().map((d) => d.value));
    return this.data().map((d) => ({ ...d, pct: (d.value / max) * 100 }));
  });
}
