import { HttpErrorResponse } from '@angular/common/http';
import { apiErrorMessage, apiFieldErrors } from './errors';
import { fmtDate, fmtDateTime } from './format';

describe('format helpers', () => {
  it('formats date-only strings as dd/mm/aaaa without time zone shifts', () => {
    expect(fmtDate('2027-03-15')).toBe('15/03/2027');
    expect(fmtDate('2024-02-29')).toBe('29/02/2024');
    expect(fmtDate(null)).toBe('—');
  });

  it('formats datetimes in Argentina time', () => {
    expect(fmtDate('2026-12-01T02:00:00Z')).toBe('30/11/2026');
    expect(fmtDateTime('2026-12-01T15:30:00-03:00')).toContain('01/12/2026');
  });
});

describe('error helpers', () => {
  it('extracts the first message of each field from a 422', () => {
    const err = new HttpErrorResponse({ status: 422, error: { message: 'x', errors: { email: ['El campo mail es obligatorio.', 'otro'] } } });
    expect(apiFieldErrors(err)).toEqual({ email: 'El campo mail es obligatorio.' });
  });

  it('returns the API message when present', () => {
    const err = new HttpErrorResponse({ status: 409, error: { message: 'Ya hay otra garantía vigente para este número de serie.' } });
    expect(apiErrorMessage(err)).toContain('Ya hay otra garantía');
  });
});
