import { describe, expect, it } from 'vitest';
import { matchRules, monthsLater, planParts, planTimes, remitSays } from './matching';

describe('matching', () => {
    it('makes parts that add up to the last cent', () => {
        for (const [cents, times] of [[14_500, 2], [10_000, 3], [99_999, 7]] as const) {
            const parts = planParts(cents, times, '2027-09-20');
            expect(parts.reduce((a, p) => a + p.cents, 0)).toBe(cents);
            expect(Math.max(...parts.map((p) => p.cents)) - Math.min(...parts.map((p) => p.cents))).toBeLessThan(2);
        }
        expect(planParts(300, 3, '2027-01-31').map((p) => p.due)).toEqual(['2027-01-31', '2027-02-28', '2027-03-31']);
        expect(monthsLater('2027-11-30', 3)).toBe('2028-02-29');
    });
    it('offers no parts that are too small', () => {
        expect(planTimes(14_500)).toEqual([1, 2]);
        expect(planTimes(100)).toEqual([1]);
        expect(planTimes(10_000_000)).toHaveLength(matchRules.plan.mostTimes);
    });
    it('says first that the money is missing', () => {
        expect(remitSays({ atBank: false, open: 3, aside: 1 }).words).toBe('Not seen at the bank yet');
        expect(remitSays({ atBank: true, open: 1, aside: 1 }).words).toBe('1 claim needs you');
        expect(remitSays({ atBank: true, open: 0, aside: 0 }).area).toBe('money');
    });
    it('knows each column by one name only', () => {
        const names = Object.values(matchRules.columns).flatMap((c) => c.names);
        expect(new Set(names).size).toBe(names.length);
    });
});
