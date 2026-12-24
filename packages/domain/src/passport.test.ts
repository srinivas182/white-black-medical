import { describe, expect, it } from 'vitest';
import { byMonth, missingWords, setsOf, sourceOf, type Entry, type PassportPage } from './passport';

const entry = (more: Partial<Entry>): Entry => ({ id: 'a', kind: 'visit', at: '2027-01-05 09:00', title: 'Doctor visit', text: null, values: null, items: [], centre: 'Sunrise', by: 'Dr Mokoena', corrected: false, visit: null, ended: null, ...more });
const page = (more: Partial<PassportPage>): PassportPage => ({ family: [], person: { id: 'p', name: 'Amo', private: false, adult: false }, centres: [], medicines: [], allergies: [], entries: [], more: false, papers: 0, room: 60, ...more });

describe('passport', () => {
    it('names the source of each line', () => {
        expect(sourceOf(entry({}))).toBe('Dr Mokoena, Sunrise');
        expect(sourceOf(entry({ centre: null, by: null }))).toBe('Written by you');
    });

    it('puts a heading above each month and keeps the order', () => {
        expect(byMonth([entry({}), entry({ at: '2027-01-01' }), entry({ at: '2026-12-31' })]).map((m) => [m.month, m.entries.length])).toEqual([['January 2027', 2], ['December 2026', 1]]);
    });

    it('takes measurements of all centres for the trend', () => {
        expect(setsOf([entry({}), entry({ kind: 'vitals', values: { pulse: 70 }, centre: 'Hill' })])).toMatchObject([{ values: { pulse: 70 }, by: 'Dr Mokoena, Hill' }]);
    });

    it('says why something is missing', () => {
        expect(missingWords(page({}))).toContain('No centre is connected');
        expect(missingWords(page({ centres: [{ name: 'Hill', all: false }] }))).toContain('From Hill you see only what you booked');
        expect(missingWords(page({ person: { id: 'p', name: 'Tumi', private: true, adult: false } }))).toContain('Tumi is 12 years or older');
    });
});
