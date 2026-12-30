import { describe, expect, it } from 'vitest';
import { callHead, clock, failHead, failKeys, failKinds, pace, type FailBoard, type NightCallView, type PracticeStep } from './failures';

const step = (more: Partial<PracticeStep>): PracticeStep => ({ key: 'a', words: 'A', who: 'Night nurse', minutes: 10, state: 'open', after: null, said: null, by: null, ...more });
const kinds = (more: Partial<FailBoard['kinds'][number]> = {}): FailBoard['kinds'] => failKeys.map((kind) => ({ kind, plan: null, waits: null, last: null, next: null, due: false, ...more }));
const call: NightCallView = { id: 'c', real: false, at: '', words: '', phone: '011', by: '', taken: null, takenAfter: null, back: null, ended: null, lesson: null, minutes: 0 };

describe('practising a failure', () => {
    it('asks questions, and gives no answers and no minutes', () => {
        for (const k of failKeys) for (const q of failKinds[k].questions) {
            expect(q.words).toMatch(/\?$/);
            expect(q.words).not.toMatch(/\d/);
        }
        for (const k of failKeys) expect(new Set(failKinds[k].questions.map((q) => q.key)).size).toBe(failKinds[k].questions.length);
    });
    it('says what was slower than the plan, also while the clock runs', () => {
        expect(pace(step({}), 10, true).late).toBe(false);
        expect(pace(step({}), 11, true)).toEqual({ late: true, words: 'Your plan says 10 minutes. This time is over' });
        expect(pace(step({}), 11, false).late).toBe(false);
        expect(pace(step({ state: 'done', after: 14 }), 99, true)).toEqual({ late: true, words: 'After 14 minutes. Your plan says 10 minutes' });
        expect(pace(step({ state: 'done', after: 0, minutes: null }), 0, true)).toEqual({ late: false, words: 'After less than a minute' });
        expect(pace(step({ minutes: null }), 500, true).late).toBe(false);
    });
    it('shows the most important thing on top', () => {
        expect(failHead({ running: null, kinds: kinds(), open: 0, call: null }).title).toBe('What if the power goes tonight?');
        expect(failHead({ running: { id: 'x', kind: 'power', places: 'Ward A', lead: 'Grace' }, kinds: kinds(), open: 3, call: null }).title).toBe('A practice is running');
        const plan = { id: 'p' } as FailBoard['kinds'][number]['plan'];
        expect(failHead({ running: null, kinds: kinds({ plan }), open: 2, call: null }).title).toBe('2 things did not work');
        expect(failHead({ running: null, kinds: kinds({ plan, due: true }), open: 0, call: null }).title).toBe('It is time to practise');
        expect(failHead({ running: null, kinds: kinds({ plan }), open: 0, call: null }).title).toBe('Every plan was practised');
    });
    it('writes the clock, and never a minus', () => {
        expect([clock(-4), clock(65), clock(3725)]).toEqual(['00:00', '01:05', '1:02:05']);
    });
    it('says how far a call to the support has come', () => {
        expect(callHead(call).title).toBe('Somebody is being called');
        expect(callHead({ ...call, taken: 'Naledi', takenAfter: 3 }).title).toBe('Naledi has it');
        expect(callHead({ ...call, taken: 'Naledi', takenAfter: 3, back: 6 }).text).toBe('Naledi called back after 6 minutes.');
        expect(callHead({ ...call, ended: 'x', lesson: 'A cable' }).text).toBe('A cable');
    });
});
