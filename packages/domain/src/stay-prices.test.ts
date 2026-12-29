import { describe, expect, it } from 'vitest';
import { estimateSum, firstCounts, learnedWords, unitWords, wentUp } from './stay-prices';

const items = [{ id: 'a', name: 'Night A', unit: 'night' as const, ward: 'A' }, { id: 'b', name: 'Day A', unit: 'day' as const, ward: 'A' }, { id: 'c', name: 'Night B', unit: 'night' as const, ward: 'B' }, { id: 'd', name: 'Theatre', unit: 'minute' as const, ward: null }];

describe('prices of a stay', () => {
    it('proposes only nights and days of the planned ward', () => {
        expect(firstCounts({ items, nights: 2, ward: { id: 'A', name: 'A' } })).toEqual({ a: '2', b: '3' });
        expect(firstCounts({ items, nights: 0, ward: { id: 'A', name: 'A' } })).toEqual({ b: '1' });
        expect(firstCounts({ items, nights: null, ward: { id: 'A', name: 'A' } })).toEqual({});
        expect(firstCounts({ items, nights: 2, ward: null })).toEqual({});
    });
    it('gives no sum with a hole in it', () => {
        expect(estimateSum({ a: '2', d: '30' }, { a: 1000, d: 10 })).toEqual({ total: 2300, missing: [], none: false });
        expect(estimateSum({ a: '2', d: '30' }, { a: 1000 })).toEqual({ total: null, missing: ['d'], none: false });
        expect(estimateSum({ a: '0', d: '' }, {}).none).toBe(true);
    });
    it('says how close the estimates were', () => {
        const row = (told: number, billed: number) => ({ plan: '', name: '', day: '', told, billed });
        expect(learnedWords([row(1000, 1100), row(1000, 900), row(2000, 2200)])).toEqual({ higher: 2, all: 3, average: 5 });
        expect(learnedWords([]).average).toBeNull();
        expect([wentUp(105, 100), wentUp(95, 100), wentUp(1, null), wentUp(5, 5)]).toEqual(['+5%', '−5%', '', 'Same']);
        expect([unitWords('night', 1), unitWords('minute', 45), unitWords('once', 2)]).toEqual(['1 night', '45 minutes', '2 times']);
    });
});
