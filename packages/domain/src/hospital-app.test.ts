import { describe, expect, it } from 'vitest';
import { appHead, askOrder, changeWords, did, hospitalButton, hospitalHead, nextPart, stops, type AppCount, type PartLine } from './hospital-app';

const part = (key: PartLine['key'], when: PartLine['when'], open = 0): PartLine => ({ key, when, open });
const count = (key: string, of: number, done: number, hidden = false): AppCount => ({ key, of, done, waits: [], hidden });

describe('my hospital', () => {
    it('shows one thing to do, and never a bill before care', () => {
        const parts = [part('stay', 'before', 1), part('family', 'before'), part('money', 'after', 2), part('home', 'after', 1)];
        expect(nextPart({ now: 'before', parts })?.key).toBe('stay');
        expect(nextPart({ now: 'after', parts })?.key).toBe('home');
        expect(nextPart({ now: 'after', parts: [part('money', 'after', 2), part('home', 'after')] })?.key).toBe('money');
        expect(nextPart({ now: 'inside', parts: [part('family', 'inside', 1), part('day', 'inside')] })?.key).toBe('day');
        expect(nextPart({ now: null, parts: [] })).toBeNull();
    });
    it('says where the person is', () => {
        const next = { who: null, centre: 'Sunrise', day: '2027-01-12', time: '07:00' };
        const spoken = () => 'Tue 12 Jan';
        expect(hospitalHead({ now: 'before', next, here: null, parts: [part('stay', 'before', 1)] }, spoken)).toEqual({ title: 'Tue 12 Jan, 07:00', text: 'One thing is still open.' });
        expect(hospitalHead({ now: 'inside', next, here: { who: 'Amo', centre: 'Sunrise' }, parts: [] }, spoken).title).toBe('Amo is in hospital');
        expect(hospitalHead({ now: 'after', next: null, here: null, parts: [part('home', 'after')] }, spoken).text).toBe('Nothing waits for you.');
        expect(hospitalHead({ now: null, next: null, here: null, parts: [] }, spoken).title).toBe('Nothing is planned');
        expect([hospitalButton({ now: 'before', open: 2, answers: 0 }), hospitalButton({ now: 'inside', open: 2, answers: 1 }), hospitalButton({ now: 'before', open: 1, answers: 1 }), hospitalButton({ now: 'after', open: 0, answers: 0 })]).toEqual(['My hospital: 2 things are open', 'My hospital: my day', 'My hospital: there is an answer', 'My hospital']);
    });
    it('puts the newest answer on top', () => {
        const a = (at: string, answer: string | null) => ({ at, answer: answer === null ? null : { words: 'x', by: null, at: answer } });
        expect(askOrder([a('2027-01-01', null), a('2026-12-01', '2027-01-03'), a('2027-01-02', null)]).map((x) => x.at)).toEqual(['2026-12-01', '2027-01-02', '2027-01-01']);
    });
    it('finds where people stop, and stays silent about a few', () => {
        const steps = [count('form', 40, 36), count('pack', 40, 12), count('read', 4, 0, true), count('home', 0, 0)];
        expect(stops(steps).map((s) => s.key)).toEqual(['pack', 'form']);
        expect([did(steps[1]!), did(steps[2]!), did(steps[3]!), did(count('x', 1000, 999))]).toEqual([30, null, null, 99]);
        expect(appHead({ steps, asks: [count('pain', 12, 12)] })).toEqual({ title: 'Most stop at: tick what is in the bag', text: '28 of 40 did not do it. Asked most: “I have pain”, 12 times.' });
        expect(appHead({ steps: [], asks: [] }).title).toBe('Too few patients to say anything');
    });
    it('does not claim that a change did it', () => {
        expect(changeWords({ before: 30, since: 55 })).toContain('does not prove');
        expect(changeWords({ before: null, since: 55 })).toContain('Too early');
    });
});
