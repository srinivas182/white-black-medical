import { expect, it } from 'vitest';
import { addDays } from './visit';

it('counts days over the end of a month and a year', () => {
    expect(addDays('2026-12-30', 3)).toBe('2027-01-02');
    expect(addDays('2028-03-01', -1)).toBe('2028-02-29');
});
