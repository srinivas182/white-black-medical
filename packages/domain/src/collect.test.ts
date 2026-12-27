import { describe, expect, it } from 'vitest';
import { collectHead, degreesWords, hoursWords, limitWords, nextSteps, plainDegrees, type CollectBoard } from './collect';

const board = (more: Partial<CollectBoard>): CollectBoard => ({ now: '', today: '2027-09-08', me: 'a', may: { plan: true, go: true, see: true, type: true, setUp: true, decide: true }, visits: [], toPlan: [], team: [], bags: [], results: [], numbers: { today: 0, inTime: 0, visits: 0, watch: 0, late: 0 }, months: { labels: [], a: [], b: [] }, labs: [], limits: [], people: [], ...more });

describe('samples from outside', () => {
    it('reads degrees as people type them', () => {
        expect([plainDegrees('4,5'), plainDegrees(' -18 '), plainDegrees('4.55'), plainDegrees('warm'), plainDegrees('')]).toEqual(['4.5', '-18', null, null, null]);
        expect([degreesWords(4), degreesWords(-18.5), limitWords(2, 8), limitWords(null, 8)]).toEqual(['4 °C', '-18.5 °C', '2 to 8 °C', '']);
    });
    it('says hours, and days when it is long', () => { expect([hoursWords(0.2), hoursWords(5.4), hoursWords(30), hoursWords(48)]).toEqual(['1 hour', '5 hours', '1.3 days', '2 days']); });
    it('puts a warm bag before everything else', () => {
        expect(collectHead(board({ numbers: { today: 1, inTime: 0, visits: 0, watch: 1, late: 3 } })).title).toBe('One bag was too warm or too cold');
        expect(collectHead(board({ numbers: { today: 1, inTime: 0, visits: 0, watch: 0, late: 3 } })).title).toBe('3 results do not come');
        expect(collectHead(board({})).title).toBe('Everything is on its way');
    });
    it('ends a visit only at the door', () => { expect(nextSteps({ state: 'plan' })).toEqual(['way', 'door']); expect(nextSteps({ state: 'door' })).toContain('done'); expect(nextSteps({ state: 'done' })).toEqual([]); });
});
