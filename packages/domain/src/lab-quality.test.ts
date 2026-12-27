import { describe, expect, it } from 'vitest';
import { compare, methodSays, stepNames, stepWords, weekday } from './lab-quality';

describe('quality of the laboratory', () => {
    it('never calls a few cases a proof', () => {
        const before = { value: 6, of: 40 };
        expect(compare({ what: 'late', before, after: null })).toBe('In the 30 days before: 6 of 40 results late.');
        expect(compare({ what: 'late', before, after: { value: 0, of: 3, days: 2 } })).toContain('too few to be sure');
        expect(compare({ what: 'sample', before, after: { value: 0, of: 0, days: 0 } })).toContain('nothing to compare yet');
        expect(compare({ what: 'machine', before, after: { value: 1, of: 30, days: 30 } })).not.toContain('too few');
    });
    it('says the most important thing about a method', () => {
        const m = { number: 2, days: 300, mustRead: true, read: true, readers: 3, people: 3, draft: false };
        expect(methodSays(m, true).words).toBe('In order');
        expect(methodSays({ ...m, number: null }, true).words).toBe('Nobody has approved it');
        expect(methodSays({ ...m, days: -1, read: false }, false).words).toBe('Its last day has passed');
        expect(methodSays({ ...m, read: false }, false).words).toBe('Read it');
        expect(methodSays({ ...m, readers: 1 }, true).words).toBe('2 have not read it');
        expect(methodSays({ ...m, readers: 1 }, false).words).toBe('In order');
        expect(methodSays({ ...m, days: 1 }, false).words).toBe('Ends in 1 day');
    });
    it('has a step for each name', () => {
        expect(Object.values(stepWords).map((s) => s.at)).toEqual(stepNames.map((_, i) => i));
        expect([weekday(1), weekday(7), weekday(9)]).toEqual(['Mon', 'Sun', '']);
    });
});
