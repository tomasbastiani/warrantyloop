import { Pipe, PipeTransform } from '@angular/core';
import { fmtDate, fmtDateTime } from '../core/format';

@Pipe({ name: 'dmy', standalone: true })
export class DmyPipe implements PipeTransform {
  transform(value: string | null | undefined): string {
    return fmtDate(value);
  }
}

@Pipe({ name: 'dmyhm', standalone: true })
export class DmyHmPipe implements PipeTransform {
  transform(value: string | null | undefined): string {
    return fmtDateTime(value);
  }
}
