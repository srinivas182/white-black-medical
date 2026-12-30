import { describe, expect, it } from 'vitest';
import { dayState, keeps, moneyHero, percent, vendorAll, vendorLeft, type LocalMoneyPage } from './local-money';

const page: LocalMoneyPage = { country: 'Testland', today: '2027-06-01', maySet: true, mayWrite: true, mayAgree: true, mayPrices: true, registered: true, rate: 800, next: null, standard: 3, ways: [], chart: { labels: [], series: [] } };
const way = { id: 'a', title: 'Testpay', numberName: 'Number', numberHint: '', codeName: 'Code', now: null, coming: null, days: [] };
const day = (iso: string) => iso;

describe('money of a country', () => {
    it('says what stays with the centre when the tax changes', () => {
        expect([percent(1500), percent(1550), percent(0)]).toEqual(['15%', '15.5%', '0%']);
        expect([keeps(115_00, 1500), keeps(115_00, 1550), keeps(100_00, 0)]).toEqual([100_00, 99_57, 100_00]);
    });
    it('puts the most important thing on top', () => {
        expect(moneyHero(page, day).title).toBe('No other way to pay yet');
        expect(moneyHero({ ...page, ways: [way] }, day).title).toBe('Take payments the way people pay here');
        expect(moneyHero({ ...page, ways: [{ ...way, days: [{ day: '2027-05-31', here: 100, count: 1, there: null, by: null, words: null }] }] }, day).title).toBe('Compare one day');
        const next = { rate: 950, from: '2027-07-01' };
        expect(moneyHero({ ...page, next }, day).text).toContain('From 8% to 9.5%');
        expect(moneyHero({ ...page, next, registered: false }, day).title).not.toContain('tax');
        expect(moneyHero({ ...page, next, ways: [{ ...way, coming: { id: 'x', number: '1', name: 'A', state: 'waiting', asker: 'B', starts: null, mayAgree: true } }] }, day).title).toContain('waits for your yes');
    });
    it('compares a day, and counts what is missing for the first vendor', () => {
        expect([dayState({ here: 5, there: null }), dayState({ here: 5, there: 5 }), dayState({ here: 5, there: 4 })]).toEqual(['open', 'same', 'other']);
        const v = { id: 'v', name: 'V', town: 'T', by: 'B', facts: [{ key: 'open' as const, ok: true }, { key: 'pay' as const, ok: false }], asks: [{ key: 'repair', title: '', ask: '', last: null }] };
        expect([vendorLeft(v), vendorAll(v)]).toEqual([2, 3]);
    });
});
