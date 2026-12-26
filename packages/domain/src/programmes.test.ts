import { describe, expect, it } from 'vitest';
import data from '../programmes.json' with { type: 'json' };
import { daysFor, doneOf, whenWords, withTicks, type HomeList } from './home-care';
import { everyWords, lateWords, myStateWords, planRows, type PlanRow } from './programmes';

describe('care programmes', () => {
    it('are not approved by a computer', () => expect(data.approved).toBeNull());
    it('know each vaccine, and the one before it', () => {
        const all = data.doses as Record<string, { after?: string; gap?: number }>;
        const used = data.kinds.flatMap((k) => ('steps' in k ? k.steps! : [])).flatMap((s) => ('doses' in s ? (s.doses as string[]) : []));
        expect(new Set(used).size).toBe(used.length);
        expect(used.toSorted()).toEqual(Object.keys(all).toSorted());
        for (const d of Object.values(all)) if (d.after) expect(all[d.after]).toBeTruthy();
    });
    it('name a public paper for every programme', () => { for (const k of data.kinds) expect(k.sources[0]!.url).toMatch(/^https:/); });
    it('never blame', () => {
        expect(lateWords(0)).toBe('In time');
        expect(lateWords(1)).toBe('1 day over');
        expect(lateWords(30)).toBe('4 weeks over');
        expect(lateWords(90)).toBe('3 months over');
        expect(myStateWords('late')).toBe('You can still come');
        expect(everyWords(3)).toBe('Every 3 months');
    });
    it('filter the list', () => {
        const row = (state: PlanRow['state'], kind: string, booked: string | null = null) => ({ state, kind, booked }) as PlanRow;
        const rows = [row('late', 'sugar'), row('late', 'sugar', '2027-01-01'), row('due', 'vaccines')];
        expect(planRows(rows, 'call', '')).toHaveLength(1);
        expect(planRows(rows, 'late', '')).toHaveLength(2);
        expect(planRows(rows, 'all', 'vaccines')).toHaveLength(1);
    });
});

describe('help at home', () => {
    const list: HomeList = { id: 'h', person: 'Gogo', state: 'on', until: '2027-06-30', call: null, tasks: [{ id: 'a', what: 'Tablet', medicine: true, times: ['morning', 'evening'], days: [] }, { id: 'b', what: 'Walk', medicine: false, times: ['noon'], days: [1] }],
        days: [{ day: '2027-06-07', rows: [{ task: 'a', what: 'Tablet', medicine: true, time: 'morning', state: null, note: null, at: null }] }] };
    it('shows a tap at once', () => {
        const t = { task: 'a', day: '2027-06-07', time: 'morning' as const, key: 'k', at: '', note: '' };
        expect(doneOf(withTicks(list, [{ ...t, state: 'done' }]).days[0])).toEqual({ done: 1, all: 1 });
        expect(doneOf(withTicks(list, [{ ...t, state: 'done' }, { ...t, state: 'not' }]).days[0]).done).toBe(0);
    });
    it('makes the list of a new day without internet', () => {
        expect(daysFor(list, '2027-06-07')).toHaveLength(1);
        const next = daysFor(list, '2027-06-08');
        expect(next[0]!.rows.map((r) => r.time)).toEqual(['morning', 'evening']);
        expect(daysFor(list, '2027-06-14')[0]!.rows.map((r) => r.what)).toEqual(['Tablet', 'Walk', 'Tablet']);
        expect(daysFor(list, '2027-07-01')[0]!.day).toBe('2027-06-07');
        expect(whenWords(list.tasks[1]!)).toBe('Midday. Mon');
    });
});
