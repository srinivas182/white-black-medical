import { expect, it } from 'vitest';
import { day, money } from './money';

it('writes money and days for people', () => {
    expect(money(152050)).toBe('R1 520,50');
    expect(money(52000)).toBe('R520');
    expect(money(100000000)).toBe('R1 000 000');
    expect(money(5)).toBe('R0,05');
    expect(day('2027-02-01')).toBe('1 Feb 2027');
});
