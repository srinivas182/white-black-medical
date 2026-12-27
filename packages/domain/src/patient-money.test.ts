import { describe, expect, it } from 'vitest';
import { costFor, costWords, moneyHead, moneyRules, moneyStates, moneySteps, type Cost } from './patient-money';

const rand = (c: number) => `R${c / 100}`;
const cost = (now: Partial<Cost>): Cost => ({ payer: 'medical_aid', kind: 'ask', price: 52000, least: 0, most: 52000, said: null, left: null, ...now });

describe('the likely cost', () => {
    it('takes the newest day that has a price, never a later one', () => {
        const costs = { '2027-09-06': { cash: { a: cost({ most: 1 }) } }, '2027-09-09': { cash: { a: cost({ most: 2 }) } } };
        expect(costFor(costs, '2027-09-08', 'cash', 'a')?.most).toBe(1);
        expect(costFor(costs, '2027-09-09', 'cash', 'a')?.most).toBe(2);
        expect(costFor(costs, '2027-09-05', 'cash', 'a')).toBeUndefined();
        expect(costFor(null, '2027-09-05', 'cash', 'a')).toBeUndefined();
    });
    it('says the most, also when the medical aid has enough left', () => {
        const w = costWords(cost({ kind: 'enough', said: '2027-09-06' }), rand, (d) => d);
        expect(w.amount).toBe('Most likely nothing');
        expect(w.why).toContain('2027-09-06');
        expect(w.why).toContain('R520');
        expect(costWords(cost({}), rand, (d) => d).amount).toBe('Up to R520');
        expect(costWords(cost({ kind: 'part', least: 22000, left: 30000, said: 'today' }), rand, (d) => d)).toEqual({ amount: 'About R220, at most R520', why: 'Your medical aid said on today that R300 is left.' });
        expect(costWords(cost({ kind: 'cash', payer: 'cash', least: 45000, most: 45000 }), rand, (d) => d).amount).toBe('About R450');
    });
});

describe('the bills', () => {
    it('has a step and a text for every state', () => {
        for (const s of Object.values(moneyStates)) { expect(s.step).toBeLessThan(moneySteps.length); expect(s.text.length).toBeGreaterThan(10); }
        expect(moneyRules.sureDays).toBeLessThanOrEqual(7);
        // While the medical aid looks, every text says that there is nothing to pay.
        for (const k of ['prepare', 'back', 'way', 'with', 'yes'] as const) expect(moneyStates[k].text).toContain('pay nothing now');
    });
    it('says on top what to do', () => {
        expect(moneyHead([{ due: 100, state: 'own' }, { due: 200, state: 'pay' }], rand).title).toBe('R3 to pay');
        expect(moneyHead([{ due: 0, state: 'with' }, { due: 0, state: 'yes' }], rand).title).toBe('The centre needs your yes');
        expect(moneyHead([{ due: 0, state: 'with' }], rand).title).toBe('You pay nothing now');
        expect(moneyHead([{ due: 0, state: 'paid' }], rand).title).toBe('Everything is settled');
    });
});
