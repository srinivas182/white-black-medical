import { describe, expect, it } from 'vitest';
import { firstNow, type CaseMake } from './stay-cases';
import { amountWords, canUse, cupboardHead, earlier, findStock, levelWords, tap, useDays, type CupboardRow, type CupboardStock, type StockUseRow } from './ward-stock';

const stock = (x: Partial<CupboardStock>): CupboardStock => ({ id: 'a', item: 'i', name: 'Dripset', unit: 'pieces', book: false, medicine: false, batch: 'B1', ends: '2027-12-01', count: 3, state: 'good', ...x });
const row = (x: Partial<CupboardRow>): CupboardRow => ({ id: 'c', name: 'A', ward: 'W', locked: false, things: 1, low: [], soon: 0, bad: 0, coming: 0, counted: null, ...x });

describe('cupboards of the wards', () => {
    it('never takes more than what lies there, and forgets a zero', () => {
        const s = stock({ count: 2 });
        expect(tap(tap(tap({}, s, 1), s, 1), s, 1)).toEqual({ a: 2 });
        expect(tap({ a: 1 }, s, -1)).toEqual({});
        expect(tap({}, s, -1)).toEqual({});
    });
    it('points to the batch that ends first', () => {
        const [a, b] = [stock({ id: 'a' }), stock({ id: 'b', ends: '2028-12-01' })];
        expect(earlier([a, b], b)?.id).toBe('a');
        expect(earlier([a, b], a)).toBeNull();
        expect(earlier([{ ...a, state: 'pulled' }, b], b)).toBeNull();
        expect(earlier([a, b], stock({ id: 'c', ends: null }))?.id).toBe('a');
    });
    it('uses nothing that has ended or was pulled back', () => {
        expect((['good', 'soon', 'ended', 'pulled'] as const).map((state) => canUse(stock({ state })))).toEqual([true, true, false, false]);
    });
    it('says one piece, not one pieces', () => expect([amountWords(1, 'pieces'), amountWords(2, 'pieces'), amountWords(1, 'ml')]).toEqual(['1 piece', '2 pieces', '1 ml']));
    it('finds by words and by batch', () => {
        expect(findStock([stock({}), stock({ id: 'b', name: 'Gloves' })], 'glo b1').map((s) => s.id)).toEqual(['b']);
    });
    it('says first what waits', () => {
        expect(cupboardHead({ cupboards: [], receive: [], missing: [], seconds: [] }).title).toBe('No cupboard yet');
        expect(cupboardHead({ cupboards: [row({})], receive: [], missing: [], seconds: [] })).toEqual({ title: 'Nothing waits for you', text: 'Every cupboard has enough.' });
        expect(cupboardHead({ cupboards: [row({ bad: 1 })], receive: [{} as never], missing: [], seconds: [] })).toEqual({ title: '1 thing waits for you', text: '1 batch has to go back.' });
    });
    it('says the level, and what comes', () => {
        expect(levelWords({ left: 1, unit: 'pieces', least: 5, full: 20, coming: 3 })).toBe('At least 5, filled up to 20. 3 on the way');
        expect(levelWords({ left: 1, unit: 'pieces', least: null, full: null, coming: 0 })).toBe('No lowest number written yet');
    });
    it('sorts by day, the newest first', () => {
        const u = (day: string) => ({ day }) as StockUseRow;
        expect(useDays([u('2027-01-01'), u('2027-01-02'), u('2027-01-01')]).map((d) => [d.day, d.rows.length])).toEqual([['2027-01-02', 1], ['2027-01-01', 2]]);
    });
    it('hands what was taken to the count of the costs, and never to nights', () => {
        const m: CaseMake = { fits: null, lists: [], items: [{ id: 'd', name: 'Drip', unit: 'once', ward: null }, { id: 'e', name: 'Scan', unit: 'once', ward: null }, { id: 'n', name: 'Night', unit: 'night', ward: 'w' }], ward: 'w', nights: { w: 2 }, days: {}, known: { Drip: 1, Scan: 4 }, used: { d: 5, n: 9 } };
        expect(firstNow(m)).toEqual({ d: '5', e: '4', n: '2' });
        expect(firstNow({ ...m, used: null })).toEqual({ d: '1', e: '4', n: '2' });
    });
});
