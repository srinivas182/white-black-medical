import { describe, expect, it } from 'vitest';
import { finalHead, finalNext, finalShown, finalSum, firstLines, myStayWords, myUnit, needsWhy, ownWhole, unitCount, type FinalFile, type FinalRow } from './stay-final';

const row = (more: Partial<FinalRow>): FinalRow => ({ id: 'a', number: 1, name: 'A', gone: '2027-09-20', days: 0, aid: false, died: false, state: 'write', open: 0, total: null, bill: null, due: null, money: null, held: 0, ...more });
const line = { item: 'a', name: 'A', unit: 'night' as const, count: 2, cents: 100, found: 2, why: '' };
const r = (cents: number) => `R${cents / 100}`;

describe('the bill of a stay', () => {
    it('counts what waits, the oldest first in the words', () => {
        expect(finalHead([]).title).toBe('Every stay has its bill');
        expect(finalHead([row({}), row({ days: 3, state: 'draft' }), row({ state: 'closed', days: 9 })])).toEqual({ title: '2 stays have no bill yet', text: 'The oldest has waited 3 days.' });
        expect(finalShown([row({ state: 'here' }), row({})], 'open')).toHaveLength(1);
    });
    it('takes the number of today where nobody has changed it, and keeps what a person wrote', () => {
        const f = { found: { counts: { a: 3, b: 5, c: 1 }, holes: [], typed: [] }, draft: { lines: [line, { ...line, item: 'b', count: 4, found: 5, why: 'one was broken' }] } } as unknown as FinalFile;
        expect(firstLines(f)).toEqual([{ item: 'a', count: '3', why: '' }, { item: 'b', count: '4', why: 'one was broken' }, { item: 'c', count: '1', why: '' }]);
        expect(needsWhy({ item: 'b', count: '4', why: '' }, f.found.counts)).toBe(true);
        expect(needsWhy({ item: 'x', count: '0', why: '' }, f.found.counts)).toBe(false);
    });
    it('says what has no price', () => {
        expect(finalSum([{ item: 'a', count: '2', why: '' }, { item: 'b', count: '1', why: '' }, { item: 'c', count: '0', why: '' }], { a: 100 })).toEqual({ total: 200, missing: ['b'] });
    });
    it('says one next thing', () => {
        const f = (due: number, held: number, died = false, open = due, aid: string | null = null) => finalNext({ closed: { due, open } as FinalFile['closed'], held, died, aid });
        expect(f(100, 50)).toContain('deposit');
        expect(f(100, 0)).toContain('in parts');
        expect(f(100, 50, true)).toContain('family');
        expect(f(0, 50, false, 100, 'Aid')).toContain('claim');
        expect(f(0, 0)).toBe('Everything is settled.');
        expect(ownWhole({ total: 1000, open: 600, aid: 100, due: 200 })).toBe(500);
    });
    it('tells the patient honestly when it is more than was said', () => {
        const s = { from: '2027-09-17', until: '2027-09-20', nights: 3, words: null, told: { least: 0, most: 10_000 } };
        expect(myStayWords(s, 5_000, r, (d) => d)).toEqual({ stay: 'Your stay from 2027-09-17 to 2027-09-20, 3 nights.', told: 'We told you before: between R0 and R100 for you to pay.' });
        expect(myStayWords(s, 20_000, r, (d) => d).told).toContain('It is more now');
        expect(myStayWords({ ...s, told: null, nights: 0 }, 0, r, (d) => d)).toEqual({ stay: 'Your stay on 2027-09-17.', told: null });
        expect([myUnit(3, 'night', 'R1'), myUnit(1, 'once', 'R1'), myUnit(2, null, 'R1')]).toEqual(['3 nights, R1 each', null, '2 times, R1 each']);
        expect(unitCount(1, 'minute')).toBe('1 minute');
    });
});
