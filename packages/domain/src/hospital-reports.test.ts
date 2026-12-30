import { describe, expect, it } from 'vitest';
import { against, differs, gaps, hospitalHead, known, long, type HospitalMonth, type HospitalPage, type HospitalRow } from './hospital-reports';

const row = (more: Partial<HospitalRow> = {}): HospitalRow => ({ few: false, people: 40, nights: 200, beds: 80, counted: 30, bed: { middle: 50, nine: 120 }, going: null, stay: 3, unplanned: 40, older: 30, infections: 0, rate: 0, chance: null, ...more });
const month = (name: string, bed: number | null): HospitalMonth => ({ month: name, beds: null, counted: 0, days: 30, bed, going: null, infections: 0 });
const page = (more: Partial<HospitalPage> = {}): HospitalPage => ({ period: 'month', from: '', to: '', beforeFrom: '', beforeTo: '', nights: 30, made: '', all: row(), before: { few: false, beds: null, bed: null, going: null, stay: null }, wards: [], writes: true, unknown: 0, outside: 0, emergency: null, months: [], goals: { bed: null, going: null }, safe: 10, ...more });

describe('the hospital report', () => {
    it('says a time as people say it', () => {
        expect([long(45), long(60), long(95), long(4000)]).toEqual(['45 min', '1 h', '1 h 35 min', '3 days']);
        expect([against(null, 1, String), against(1, null, String), against(1, 1, String), against(2, 1, String)]).toEqual(['', 'No number from the time before', 'Same as before', 'Before: 1']);
    });
    it('says what is different about a ward, and nothing about a small one', () => {
        expect(differs(row({ unplanned: 80, older: 35, stay: 5 }), row())).toEqual(['More people without a plan: 80%, whole hospital 40%', 'They stay longer: 5 nights, whole hospital 3 nights']);
        expect(differs(row({ few: true }), row())).toEqual([]);
    });
    it('names every gap', () => {
        expect(gaps(page())).toEqual([]);
        const g = gaps(page({ all: row({ counted: 12 }), unknown: null, outside: 15, wards: [{ id: 'a', name: 'A', kind: '', now: row({ few: true }), before: page().before }], months: [month('Jan 2027', null), month('Feb 2027', 3)] }));
        expect(g).toHaveLength(5);
        expect(g[0]).toContain('12 of 30 nights');
        expect(g[1]).toContain('A few infections');
        expect(g[4]).toContain('in Jan 2027.');
        expect(gaps(page({ writes: false }))[0]).toContain('does not mean that there are none');
    });
    it('leaves a month without a number out of the chart', () => {
        expect(known([month('Jan 2027', null), month('Feb 2027', 3)], 'bed')).toEqual({ labels: ['Feb'], values: [3], missing: ['Jan 2027'] });
    });
    it('judges only by the goal of the hospital', () => {
        expect(hospitalHead(page()).text).toContain('We propose none');
        expect(hospitalHead(page({ goals: { bed: 40, going: null } })).title).toBe('People wait longer than your goal for a bed');
        expect(hospitalHead(page({ goals: { bed: 60, going: null } })).text).toContain('inside your goals');
        expect(hospitalHead(page({ all: row({ few: true }) })).title).toBe('Too few patients to count');
    });
});
