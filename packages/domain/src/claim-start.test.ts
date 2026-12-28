import { describe, expect, it } from 'vitest';
import { betterHead, checkSays, checkWhen, liveHead, mustHave, outOf100, startNeeds, type BetterPage, type ClaimsLivePage } from './claim-start';

const live = (more: Partial<ClaimsLivePage> = {}): ClaimsLivePage => ({ counted: '2027-09-08 05:12', decides: true, stops: null, looks: [], most: { value: 10, source: '', by: '' }, aim: 90, days: 30, leastCentres: 5, numbers: { open: 0, ready: 0, known: 0, paid: 0, waits: 0, lost: 0 }, rows: [], more: 0, schemes: { rows: [], hidden: 0 }, weeks: { labels: [], paid: [], back: [], hidden: 0 }, ...more });
const better = (more: Partial<BetterPage> = {}): BetterPage => ({ aim: 90, days: 30, back: 180, few: 5, numbers: { known: 0, paid: 0, waits: 0, all: 0, bad: 0 }, weeks: { labels: [], paid: [], back: [] }, kinds: {}, reasons: [], checks: [], off: [], schemes: [], services: [], ...more });

describe('before the first real claim', () => {
    it('never rounds up to the goal', () => {
        expect(outOf100(899, 1000)).toBe(89);
        expect(outOf100(9, 10)).toBe(90);
        expect(outOf100(0, 0)).toBeNull();
    });
    it('says what comes first', () => {
        const n = live().numbers;
        expect(liveHead(live({ counted: null })).title).toBe('Nothing was counted yet');
        expect(liveHead(live()).title).toBe('No centre sends real claims');
        expect(liveHead(live({ numbers: { ...n, lost: 1 }, stops: 'Wait' })).title).toBe('1 claim has no answer');
        expect(liveHead(live({ numbers: { ...n, ready: 2 } })).title).toBe('2 centres can begin');
        expect(liveHead(live({ numbers: { ...n, ready: 2 }, stops: 'Write a limit' })).text).toBe('Write a limit');
    });
    it('keeps certificate, medical aid and doctor as a must', () => {
        expect(mustHave(['no_certificate', 'no_list', 'no_aid', 'no_side', 'no_doctor'])).toEqual(['no_certificate', 'no_aid', 'no_doctor']);
        for (const n of Object.values(startNeeds)) expect(n.todo.length).toBeGreaterThan(10);
    });
});

describe('own checks', () => {
    it('does not praise a check with few warnings', () => {
        expect(checkSays({ right: 0, wrong: 0 }, 5).words).toBe('It would never have warned');
        expect(checkSays({ right: 4, wrong: 0 }, 5).words).toBe('Too few to say');
        expect(checkSays({ right: 6, wrong: 7 }, 5).words).toBe('Mostly for nothing');
        expect(checkSays({ right: 4, wrong: 4 }, 5).words).toBe('As often wrong as right');
        expect(checkSays({ right: 7, wrong: 6 }, 5).words).toBe('Mostly right');
    });
    it('says in words when it warns', () => {
        const money = (c: number) => `${c / 100}`;
        expect(checkWhen({ scheme: 'Blue', service: null, what: 'days', number: 1 }, money)).toBe('Blue, every service: more than 1 day after the visit');
        expect(checkWhen({ scheme: null, service: 'Visit', what: 'no_referral', number: null }, money)).toBe('Every medical aid, Visit: who sent the patient is missing');
        expect(checkWhen({ scheme: null, service: null, what: 'amount', number: 150000 }, money)).toContain('more than 1500');
    });
    it('begins with what comes back most', () => {
        expect(betterHead(better()).title).toContain('No answer');
        const p = better({ numbers: { known: 10, paid: 7, waits: 0, all: 10, bad: 3 }, reasons: [{ words: 'Not in the plan', scheme: 'Blue', many: 2, result: 'none' }] });
        expect(betterHead(p)).toEqual({ title: '70 of 100 are paid at the first try', text: 'The goal is 90. Begin with what comes back most: Not in the plan' });
        expect(betterHead(better({ numbers: { known: 10, paid: 9, waits: 0, all: 10, bad: 1 } })).text).toContain('Well done');
    });
});
