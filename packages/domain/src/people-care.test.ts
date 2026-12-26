import { describe, expect, it } from 'vitest';
import data from '../people-care.json' with { type: 'json' };
import { answerLacks, checkLists, isNow, moments, openVisits, packIsOver, signWords, type RoundPack } from './people-care';

const pack: RoundPack = { centre: { id: 'c', name: 'Sunrise', phone: '' }, me: 'Sipho', meId: 'm', day: '2027-07-05', until: '2027-07-05T20:00:00+02:00', emergency: [], visits: [{ id: 'a', name: 'L', age: 40, phone: null, address: '', why: '', careful: '', day: '2027-07-05', tasks: [{ key: 'talk', title: 'Ask' }] }] };

describe('home visits', () => {
    it('throws the list away in time, also when the clock of the phone goes back', () => {
        expect(packIsOver(pack, new Date('2027-07-05T19:59:00+02:00'))).toBe(false);
        expect(packIsOver(pack, new Date('2027-07-05T20:00:00+02:00'))).toBe(true);
        expect(packIsOver(pack, new Date('2027-07-01T10:00:00+02:00'))).toBe(true);
    });
    it('hides who was seen, and asks for what is missing', () => {
        expect(openVisits(pack, [{ visit: 'a' }])).toEqual([]);
        const a = { visit: 'a', name: 'L', state: 'done' as const, tasks: {}, words: '', need: 'none' as const };
        expect(answerLacks(a, pack.visits[0]!.tasks)).toContain('each task');
        expect(answerLacks({ ...a, tasks: { talk: 'not' } }, pack.visits[0]!.tasks)).toBeNull();
        expect(answerLacks({ ...a, state: 'away', need: 'now' }, pack.visits[0]!.tasks)).toContain('few words');
    });
});

describe('checks after a birth', () => {
    it('never has one sign in both lists', () => {
        for (const l of [checkLists.mother, checkLists.baby]) expect(Object.keys(l.now).filter((k) => k in l.soon)).toEqual([]);
        expect(isNow('baby', ['yellow'])).toBe(false);
        expect(isNow('baby', ['yellow', 'none'])).toBe(true);
        expect(signWords('mother', 'fits')).toBe('Fits');
    });
    it('has times that do not overlap', () => { moments.forEach((m, i) => { expect(m.until).toBeGreaterThanOrEqual(m.from); if (i) expect(m.from).toBeGreaterThan(moments[i - 1]!.until); }); });
});

it('names where the help numbers come from', () => { expect(data.counsel.helpFrom).toContain('https://'); expect(data.counsel.helpLines.every((l) => /^[0-9 ]{3,}$/.test(l.number))).toBe(true); });
