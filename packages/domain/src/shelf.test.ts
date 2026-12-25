import { describe, expect, it } from 'vitest';
import { amountOf, endWords, findItems, signed, toOrder } from './shelf';

describe('shelf', () => {
    it('says how soon something ends', () => {
        expect([null, -1, 0, 1, 45, 90].map(endWords)).toEqual(['No end date', 'Has ended', 'Ends today', '1 day left', '45 days left', '3 months left']);
    });
    it('proposes twice the least amount, and never less than nothing', () => {
        expect(toOrder({ least: 50, left: 20 })).toBe(80);
        expect(toOrder({ least: 10, left: 90 })).toBe(0);
    });
    it('says one or many', () => {
        expect([amountOf(1, 'pieces'), amountOf(1, 'patches'), amountOf(1, 'ml'), amountOf(0, 'tablets')]).toEqual(['1 piece', '1 patch', '1 ml', '0 tablets']);
    });
    it('finds words in any order', () => {
        expect(findItems([{ title: 'Exampril 10 mg' }, { title: 'Gauze' }], '10 exam')).toHaveLength(1);
        expect(signed(-5)).toBe('−5');
    });
});
