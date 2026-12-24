import { expect, it } from 'vitest';
import { readIdNumber } from './id-number';

const today = new Date('2026-12-24T12:00:00Z');

it('reads the birth date and the sex', () => {
    expect(readIdNumber('7503305044089', today)).toEqual({ birthDate: '1975-03-30', sex: 'male' });
    expect(readIdNumber('750330 5044 08 9', today)?.birthDate).toBe('1975-03-30');
});

it('refuses a typing mistake, a wrong length and a day that does not exist', () => {
    for (const wrong of ['7503305044098', '750330504408', '', 'abcdefghijklm', '7513305044086']) expect(readIdNumber(wrong, today)).toBeNull();
});
