import { describe, expect, it } from 'vitest';
import book from '../watch.json' with { type: 'json' };
import { ago, badMinutesAllowed, goodShare, watchHead, type AlarmLine, type DutyWeek } from './watch';

const alarm = (title: string, takenBy: string | null): AlarmLine => ({ id: title, kind: 'errors', title, words: '', level: 'now', todo: [], began: '', minutes: 3, takenBy, mine: false, takenAfter: null, ended: null, lesson: null, calls: [], hospital: null, notes: [] });
const week = (first: string | null): DutyWeek => ({ start: '2027-01-04', first, second: null, firstId: null, secondId: null, now: true });

describe('watch', () => {
    it('never rounds up, and knows how many bad minutes fit into the aim', () => {
        expect([null, 100, 99.999, 99.9, 99.5].map(goodShare)).toEqual(['None yet', '100%', '99.99%', '99.9%', '99.5%']);
        expect(badMinutesAllowed()).toBe(43);
        expect([0, 59, 60, 1500, 4000].map(ago)).toEqual(['now', '59 min', '1 h', '1 day', '2 days']);
    });
    it('says the worst first', () => {
        const page = { open: [] as AlarmLine[], toExplain: [] as AlarmLine[], now: week('Naledi'), checks: [] };
        expect(watchHead({ ...page, open: [alarm('Pages break', null), alarm('The disk is nearly full', 'Sipho')] })).toMatchObject({ title: 'Pages break', state: 'bad' });
        expect(watchHead({ ...page, open: [alarm('Pages break', 'Sipho')] }).title).toBe('Sipho is on it');
        expect(watchHead({ ...page, now: week(null) }).title).toBe('Nobody is on call this week');
        expect(watchHead({ ...page, toExplain: [alarm('Pages break', 'Sipho')] }).title).toBe('It works again');
        expect(watchHead({ ...page, checks: [{ key: 'queue', title: '', ok: false, words: '' }] }).title).toBe('1 check is not fine');
        expect(watchHead(page)).toMatchObject({ title: 'Everything works', state: 'good' });
    });
    it('tells for each alarm what to do, and calls the next person later than the one before', () => {
        for (const k of book.kinds) expect(k.todo.length, k.key).toBeGreaterThan(0);
        for (const steps of Object.values(book.calls)) expect([...steps].sort((a, b) => a - b)).toEqual(steps);
        expect(new Set(book.kinds.map((k) => k.key)).size).toBe(book.kinds.length);
    });
});
