import { describe, expect, it } from 'vitest';
import { boardHead, byAge, byKind, dayHead, forToday, openDays, sideWords, type MoneyDayRow, type MoneyJob } from './money-day';

const job = (more: Partial<MoneyJob> = {}): MoneyJob => ({ kind: 'write', id: 'x', title: 'A', days: 2, cents: null, note: null, who: null, again: null, path: null, ...more });
const row = (day: string, state: MoneyDayRow['state']): MoneyDayRow => ({ day, state, off: null, count: 1 });
const money = (c: number) => `R${(c / 100).toFixed(2)}`;

describe('money today', () => {
    it('leaves out what somebody put off, until that day', () => {
        const jobs = [job({ again: '2027-10-06' }), job({ again: '2027-10-05' }), job({ kind: 'refused', again: '2027-12-01' })];
        expect(forToday(jobs, '2027-10-05')).toHaveLength(2);
    });
    it('never calls the day of today late', () => {
        const days = [row('2027-10-05', 'open'), row('2027-10-04', 'open'), row('2027-10-03', 'closed'), row('2027-10-02', 'new'), row('2027-10-01', 'empty')];
        expect(openDays(days, '2027-10-05').map((d) => d.day)).toEqual(['2027-10-04', '2027-10-02']);
    });
    it('counts by age and by kind, without a limit', () => {
        const jobs = [job({ days: 0 }), job({ days: 4 }), job({ days: 40 }), job({ kind: 'refused', days: 40 })];
        expect(byAge(jobs).map((r) => r.value)).toEqual([1, 1, 0, 1]);
        expect(byKind(jobs)).toEqual([{ name: 'No bill yet', value: 3 }, { name: 'The medical aid said no', value: 1 }]);
    });
    it('says one thing on top', () => {
        const base = { today: '2027-10-05', begun: true, days: [], jobs: [] as MoneyJob[] };
        expect(boardHead({ ...base, begun: false }).title).toBe('No real bill of a stay yet');
        expect(boardHead(base).title).toBe('Nothing waits for you');
        expect(boardHead({ ...base, jobs: [job({ days: 1 })], days: [row('2027-10-04', 'open')] })).toEqual({ title: 'One thing to do', text: 'The oldest stay without a bill ended yesterday. One day is not closed.' });
    });
    it('compares a day to the cent, and shows ours only after a reading', () => {
        expect(sideWords({ read: null, ours: null, waits: true }, money)).toBe('Not read yet');
        expect(sideWords({ read: 10_001, ours: 10_000, waits: false }, money)).toBe('R0.01 more there than here');
        expect(sideWords({ read: 9_000, ours: 10_000, waits: false }, money)).toBe('R10.00 less there than here');
        expect(dayHead({ state: 'open', waits: [], off: 0, said: null }, money).title).toBe('Everything agrees');
        expect(dayHead({ state: 'open', waits: [], off: 1, said: null }, money).title).toBe('R0.01 does not agree');
        expect(dayHead({ state: 'new', waits: ['card'], off: null, said: null }, money).text).toContain('something is new since');
    });
});
