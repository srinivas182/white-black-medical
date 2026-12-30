import { describe, expect, it } from 'vitest';
import { balance, decisionWords, hourHead, hourTrend, lastNext, type HourSlot, type SheetLine } from './close-care';

const lines: SheetLine[] = [{ key: 'a', title: 'Drink', kind: 'in', unit: 'ml' }, { key: 'b', title: 'Drip', kind: 'in', unit: 'ml' }, { key: 'c', title: 'Urine', kind: 'out', unit: 'ml' }, { key: 'd', title: 'Pressure', kind: 'number', unit: 'cm' }];
const slot = (at: string, values: Record<string, string> | null, now = false): HourSlot => ({ at: `2027-01-01 ${at}`, now, line: values && { id: at, values, note: '', by: 'A', written: '', late: false }, before: [], measured: [] });

describe('chart by the hour', () => {
    const c = { lines, every: 60, slots: [slot('12:00', null, true), slot('11:00', { a: '0.1', b: '0.2', c: '1' }), slot('10:00', null), slot('09:00', { a: '100', d: '7' })] };
    it('adds only what was written, and says which hours are missing', () => {
        expect(balance(c)).toEqual({ in: 100.3, out: 1, more: 99.3, missing: 1, unit: 'ml', mixed: false });
        expect(balance({ ...c, lines: [lines[3]!] })).toBeNull();
        expect(balance({ ...c, lines: [lines[0]!, { ...lines[2]!, unit: 'g' }] })?.mixed).toBe(true);
    });
    it('leaves an hour without a number out of the line', () => {
        expect(hourTrend(c, 'a')).toEqual({ labels: ['09:00', '11:00'], values: [100, 0.1] });
    });
    it('never says that somebody is well', () => {
        const row = { id: '1', name: 'A', place: 'Ward A, bed 1', sheet: 'S', every: 60, last: null, missing: 0, due: false };
        expect(hourHead({ rows: [row], sheets: 1 }).text).toBe('It says only that somebody wrote. Look at the person.');
        expect(hourHead({ rows: [{ ...row, missing: 2 }], sheets: 1 }).title).toBe('One person has an hour without a line');
    });
});

describe('the last days', () => {
    it('says that a decision of one doctor does not count', () => { expect(decisionWords('waits').title).toContain('Does not count yet'); });
    it('shows one thing at a time', () => {
        const r = { id: '1', name: 'A', number: 1, day: '', time: false, next: 'Call the family', open: 2, hand: false, ready: false };
        expect(lastNext(r)).toBe('Write the time');
        expect(lastNext({ ...r, time: true })).toBe('Call the family');
        expect(lastNext({ ...r, time: true, next: null, open: 0 })).toBe('Nobody has taken over yet');
    });
});
