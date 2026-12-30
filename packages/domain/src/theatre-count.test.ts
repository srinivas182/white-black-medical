import { describe, expect, it } from 'vitest';
import { countHead, hoursOf, lengthOf, nextFree, offWords, placeOf, planHead, sampleLook, type PlanRow, type Place } from './theatre-count';
import { theatreLook } from './theatre';

const row = (from: string, till: string, more: Partial<PlanRow> = {}): PlanRow => ({ id: from, slot: '', open: true, name: '', what: '', side: 'left', urgent: false, room: 'a', from: `2027-09-09 ${from}`, till: `2027-09-09 ${till}`, surgeon: '', team: [], tools: [], anyway: null, by: '', began: null, ended: null, state: 'planned', clashes: [], ...more });
const room: Place = { id: 'a', kind: 'room', name: 'A', minutes: 20 };

describe('count and samples', () => {
    it('says what is missing in plain words', () => {
        expect(offWords({ name: 'Swabs', found: 19, want: 20 })).toBe('Swabs: 19 counted, 20 put in. One is missing');
        expect(offWords({ name: 'Swabs', found: 23, want: 20 })).toBe('Swabs: 23 counted, 20 put in. 3 too many');
        expect(countHead({ state: 'right', signed: false, list: null, want: [] }).text).toContain('does not prove');
        expect(countHead({ state: 'open', signed: false, list: { items: [], times: [] }, want: [{ name: 'x', n: 1 }] }).title).toBe('The last count is missing');
    });
    it('puts a wrong count in front of everything but a no', () => {
        const base = { said: 'yes', marked: 'done', checks: ['done', 'open', 'none'], written: 'note' } as const;
        expect(theatreLook({ ...base, checks: [...base.checks], count: 'wrong' }).words).toBe('Stop: the count is wrong');
        expect(theatreLook({ ...base, checks: [...base.checks], count: { state: 'wrong' } }).words).toBe('Stop: the count is wrong');
        expect(theatreLook({ ...base, checks: [...base.checks], said: 'back', count: 'wrong' }).words).toBe('Stop: this person says no');
    });
    it('knows where a sample is', () => {
        const none = { gone: null, here: null, off: null, late: false };
        const gone = { who: '', to: '', by: '', at: '' };
        expect([none, { ...none, late: true }, { ...none, gone }, { ...none, gone, late: true }, { ...none, gone, here: { number: null, by: '', at: '' } }, { ...none, off: 'x' }].map((s) => sampleLook(s).words)).toEqual(['In the theatre', 'Still in the theatre', 'On the way', 'Nobody has said that it arrived', 'The laboratory has it', 'Taken back']);
    });
});

describe('the plan', () => {
    it('puts an emergency without a room first', () => {
        const wait = { id: '', name: '', what: '', side: 'left' as const, urgent: true, day: '', at: null, surgeon: '', told: false };
        expect([planHead({ rows: [], waits: [], places: [] }).state, planHead({ rows: [row('08:00', '09:00', { clashes: ['x'] })], waits: [wait], places: [room] }).title, planHead({ rows: [row('08:00', '09:00', { clashes: ['x'] })], waits: [], places: [room] }).title, planHead({ rows: [row('08:00', '09:00')], waits: [], places: [room] }).title]).toEqual(['look', 'One emergency has no room', 'One operation does not fit', 'Everything fits']);
    });
    it('draws a day, also over midnight', () => {
        const h = hoursOf('2027-09-09', [row('06:30', '08:00'), { from: '2027-09-09 22:00', till: '2027-09-10 02:00' }]);
        expect(h).toEqual({ first: 6, last: 24 });
        expect(placeOf('2027-09-09', { from: '2027-09-09 15:00', till: '2027-09-10 02:00' }, h)).toEqual({ left: 50, width: 50 });
        expect(lengthOf({ from: '2027-09-09 22:00', till: '2027-09-10 02:00' })).toBe(240);
    });
    it('offers the next free time, with the time for cleaning', () => {
        const p = { day: '2027-09-09', today: '2027-09-09', now: '2027-09-09 07:03', places: [room], rows: [row('09:00', '10:12')] };
        expect([nextFree(p, 'a'), nextFree(p, 'b'), nextFree({ ...p, now: '2027-09-09 13:01' }, 'a'), nextFree({ ...p, rows: [row('09:00', '10:12', { state: 'out' })] }, 'a')]).toEqual(['10:35', '08:00', '13:05', '08:00']);
    });
});
