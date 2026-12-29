import { describe, expect, it } from 'vitest';
import { caseHead, firstNow, givenLook, myAidWords, needsAsking, untilEnd, type CaseMake, type CaseRow, type GivenState } from './stay-cases';

const row = (state: GivenState, more: Partial<CaseRow> = {}) => ({ given: { state, until: null, left: null, all: null }, asked: null, next: null, ...more }) as CaseRow;
const make = { items: [{ id: 'a', name: 'Night A', unit: 'night', ward: 'A' }, { id: 'b', name: 'Night B', unit: 'night', ward: 'B' }, { id: 'm', name: 'Theatre', unit: 'minute', ward: null }, { id: 'd', name: 'Day A', unit: 'day', ward: 'A' }], ward: 'A', nights: { A: 2, B: 1 }, days: { A: 3 }, known: { Theatre: 60 } } as unknown as CaseMake;

describe('days of a stay', () => {
    it('says first whose days run out, and leaves out whoever waits for an answer', () => {
        const asked = { at: '', until: '', days: 0 };
        expect(caseHead([row('over'), row('today'), row('today', { asked })])).toEqual({ title: '2 people need more days today', text: '1 question waits for an answer.' });
        expect(caseHead([row('ok')]).title).toBe('No days run out today');
        expect(caseHead([]).title).toBe('Nobody is here now');
        expect([row('tomorrow'), row('none'), row('ok'), row('own'), row('today', { asked })].map(needsAsking)).toEqual([true, true, false, false, false]);
        expect(needsAsking(row('ok', { next: { words: 'x', day: '2027-01-01', due: true } }))).toBe(true);
    });
    it('has words for each state', () => {
        expect(givenLook({ state: 'over', until: 'x', left: -1, all: 3 }).words).toBe('Over since yesterday');
        expect(givenLook({ state: 'ok', until: 'x', left: 4, all: 9 }).words).toBe('4 more days');
    });
    it('counts nights where somebody lay, and the coming ones only in the ward of today', () => {
        const now = firstNow(make);
        expect(now).toEqual({ a: '2', b: '1', m: '60', d: '3' });
        expect(untilEnd(make, now, '2027-09-10', '2027-09-13')).toEqual({ a: '5', b: '1', m: '60', d: '6' });
        expect(untilEnd(make, now, '2027-09-10', '2027-09-10')).toEqual(now);
        expect(untilEnd(make, {}, '2027-09-10', '2027-09-10')).toEqual({});
    });
    it('never tells a patient to go because of money', () => {
        for (const state of ['no', 'over'] as const) expect(myAidWords({ state, until: '2027-09-10' }, (d) => d)).toContain('You stay as long as your doctors say.');
        expect(myAidWords({ state: 'ok', until: '2027-09-10' }, (d) => d)).toBe('Your medical aid said yes until 2027-09-10.');
    });
});
