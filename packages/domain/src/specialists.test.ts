import { expect, test } from 'vitest';
import { cornerTeeth, isFor, isTooth, middle, otherForm, otherNumbers, power, signed, toothWords, wayDone, withDone, type MyTherapy } from './specialists';

test('each tooth has one name in three ways of writing', () => {
    expect([16, 26, 36, 46].map((n) => otherNumbers(n).letters)).toEqual(['UR6', 'UL6', 'LL6', 'LR6']);
    expect([18, 11, 21, 28, 38, 31, 41, 48].map((n) => otherNumbers(n).american)).toEqual(['1', '8', '9', '16', '17', '24', '25', '32']);
    expect([55, 51, 61, 65, 75, 71, 81, 85].map((n) => otherNumbers(n).american)).toEqual(['A', 'E', 'F', 'J', 'K', 'O', 'P', 'T']);
    expect(toothWords(36)).toBe('lower left, first big back tooth');
    expect(toothWords(64)).toBe('upper left, milk tooth, first back tooth');
    expect([11, 48, 55, 85].every(isTooth)).toBe(true);
    expect([10, 19, 49, 56, 86, 91, 0, 3.6].some(isTooth)).toBe(false);
    const all = [false, true].flatMap((milk) => [1, 2, 3, 4].flatMap((q) => cornerTeeth(q, milk)));
    expect(new Set(all).size).toBe(52);
    expect(new Set(all.map((n) => otherNumbers(n).american)).size).toBe(52);
    expect(cornerTeeth(1, false)).toEqual([18, 17, 16, 15, 14, 13, 12, 11]);
});

test('a power always shows its sign, and the other form is the same lens', () => {
    expect([power('+1.5'), power('-0.25'), power('0'), power('')]).toEqual(['+1.50', '−0.25', '0.00', '']);
    expect([signed('-', '1,5'), signed('+', '0'), signed('', '2')]).toEqual(['-1.50', '0.00', '2.00']);
    const e = { sphere: '-2.00', cylinder: '-1.00', axis: '180' };
    expect(otherForm(e)).toEqual({ sphere: '-3.00', cylinder: '+1.00', axis: '90' });
    expect(otherForm(otherForm(e)!)).toEqual(e);
    expect(otherForm({ sphere: '+1.00', cylinder: '-1.00', axis: '45' })).toEqual({ sphere: '0.00', cylinder: '+1.00', axis: '135' });
    expect(otherForm({ sphere: '+1.00', cylinder: '', axis: '' })).toBeNull();
    expect(middle(e)).toBe(middle(otherForm(e)!));
});

test('progress goes both ways, and pain on the phone stops at once', () => {
    expect([wayDone({ start: 60, target: 120 }, 90), wayDone({ start: 8, target: 2 }, 5), wayDone({ start: 8, target: 2 }, 9), wayDone({ start: 60, target: 120 }, null)]).toEqual([50, 50, 0, 0]);
    expect(isFor({ days: [1], until: null }, '2027-06-07')).toBe(true);
    expect(isFor({ days: [1], until: '2027-06-06' }, '2027-06-07')).toBe(false);
    const t = { stopAt: 6, stopped: false, ticks: [{ exercise: 'a', day: '2027-06-07', state: 'done', pain: 2, note: '', key: '1', at: '' }] } as unknown as MyTherapy;
    const now = withDone(t, [{ exercise: 'a', day: '2027-06-07', state: 'part', pain: 6, note: '', key: '2', at: '' }]);
    expect(now.ticks.length).toBe(1);
    expect(now.stopped).toBe(true);
});
