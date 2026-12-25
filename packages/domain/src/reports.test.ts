import { describe, expect, it } from 'vitest';
import data from '../reports.json' with { type: 'json' };
import { change, filtersFor, periodsFor, repair, reportPath, shortName, type ReportBlocks } from './reports';

const blocks: ReportBlocks = {
    measures: data.measures as ReportBlocks['measures'], splits: data.splits, periods: data.periods, every: [],
    filters: { how: [{ value: 'online', name: 'Online' }], service: [], age: [{ value: '40', name: '40 to 64' }], sex: [{ value: 'female', name: 'Women' }], payer: [{ value: 'cash', name: 'Patient' }] },
};

describe('building a report', () => {
    it('knows every word that a ready report uses', () => {
        for (const r of data.ready) {
            const q = { measure: r.measure, split: r.split, period: r.period, filters: {} };
            expect(repair(q, blocks), r.key).toEqual(q);
        }
        for (const m of data.measures) for (const s of m.splits) expect(data.splits.some((x) => x.key === s), `${m.key} ${s}`).toBe(true);
    });
    it('never offers unfinished days for a question about who the patients are', () => {
        expect(periodsFor({ split: 'weekday', filters: {} }, blocks).map((p) => p.key)).toContain('now');
        expect(periodsFor({ split: 'age', filters: {} }, blocks).map((p) => p.key)).not.toContain('now');
        expect(periodsFor({ split: 'weekday', filters: { sex: 'female' } }, blocks).map((p) => p.key)).not.toContain('now');
    });
    it('moves what does not fit any more', () => {
        expect(repair({ measure: 'messages', split: 'age', period: 'week', filters: { sex: 'female' } }, blocks)).toEqual({ measure: 'messages', split: 'month', period: 'year', filters: {} });
        expect(repair({ measure: 'visits', split: 'sex', period: 'now', filters: { sex: 'female', age: '40', payer: 'cash', how: 'online' } }, blocks)).toMatchObject({ split: 'sex', period: 'year', filters: { age: '40', payer: 'cash' } });
        expect(filtersFor({ measure: 'visits', split: 'age', period: 'month', filters: {} }, blocks)).toEqual(['how', 'sex', 'payer']);
    });
    it('compares only what is shown', () => {
        expect(change(null, 5)).toBeNull();
        expect(change(60, 50)).toEqual({ way: 'more', percent: 20 });
        expect(change(5, 0)).toEqual({ way: 'more', percent: null });
        expect(change(0, 0)).toEqual({ way: 'same', percent: null });
    });
    it('keeps names short under a column, and different from each other', () => {
        const ages = Object.values(data.words.age).map((n) => shortName(n, 'age'));
        expect(ages).toEqual(['0–4', '5–17', '18–39', '40–64', '65+']);
        expect(shortName('Wednesday', 'weekday')).toBe('Wed');
        expect(shortName('Nov 2026', 'month')).toBe('Nov');
    });
    it('makes an address', () => {
        expect(reportPath({ measure: 'visits', split: 'age', period: 'month', filters: { sex: 'female' } }, 'file')).toBe('/centre/reports/file?measure=visits&split=age&period=month&filters%5Bsex%5D=female');
    });
});
