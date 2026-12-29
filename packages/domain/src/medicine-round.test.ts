import { describe, expect, it } from 'vitest';
import { closedWords, dueTime, giveSays, givingHead, givingNeeds, lineOrder, needWords, nextSlot, paperSlots, roundHours, roundNow, ruleSays, sinceWords, slotLook, whyNot, whyWords, type GiveLine, type GiveRow, type GiveSlot, type RoundRow, type RoundRule, type RoundSlot } from './medicine-round';

const slot = (due: string, state: GiveSlot['state'], minutes = 0): RoundSlot => ({ medicine: 'm', title: 'Exampril 10 mg', how: '1 tablet', due, state, minutes, later: null });
const row = (id: string, slots: RoundSlot[]): RoundRow => ({ id, name: id, place: null, ward: 'A', nurse: null, mine: false, nothing: false, slots });
const line = (x: Partial<GiveLine>): GiveLine => ({ id: 'l', name: 'x', strength: '', form: 'tablet', amount: '1', spelled: '', way: 'mouth', schedule: '3', hours: { kind: 'times', at: [], why: '', most: null, gap: null }, words: '', two: false, inTheWay: [], closed: null, last: null, need: null, slots: [], ...x } as GiveLine);
const give = (x: Partial<GiveRow>): GiveRow => ({ id: 'g', title: '', how: '', kind: 'given', why: null, words: null, amount: null, due: null, at: '', written: '', by: '', made: '', mine: true, two: false, second: null, scanned: true, batch: '', taken: false, reasons: {}, undone: null, ...x });
const rule: RoundRule = { id: 'r', source: 'x', early: 30, late: 60, missed: null, schedules: ['5'], words: ['insulin'], by: '', made: '', at: '', signed: null };

describe('the medicine round', () => {
    it('never says right, safe or correct', () => {
        const words = JSON.stringify([slotLook, whyNot, needWords, closedWords, givingHead([], [])]);
        expect(words).not.toMatch(/\b(right|safe|correct)\b/i);
    });
    it('says how long ago, and not that it is late', () => {
        expect([0, 35, 60, 95, -20, -120].map(sinceWords)).toEqual(['now', '35 min ago', '1 h ago', '1 h 35 min ago', 'in 20 min', 'in 2 h']);
        expect([dueTime('2027-01-02T08:00', '2027-01-02 09:00'), dueTime('2027-01-01T20:00', '2027-01-02 09:00'), dueTime('2027-01-03T01:00', '2027-01-02 23:00')]).toEqual(['08:00', 'yesterday 20:00', 'tomorrow 01:00']);
    });
    it('puts the longest wait first, and the rest by the hour', () => {
        const rows = [row('a', [slot('2027-01-02T08:00', 'due', 10), slot('2027-01-02T14:30', 'soon', -380)]), row('b', [slot('2027-01-02T07:00', 'late', 70)]), row('c', [slot('2027-01-02T14:00', 'soon', -350), slot('2027-01-02T20:00', 'soon', -700)])];
        expect(roundNow(rows).map((r) => r.id)).toEqual(['b', 'a']);
        expect(roundHours(rows).map((h) => [h.hour, h.people.map((p) => p.row.id)])).toEqual([['2027-01-02T14', ['a', 'c']], ['2027-01-02T20', ['c']]]);
        expect(givingHead(rows, [])).toEqual({ title: '2 to give now, 2 patients', text: '1 is late.' });
        const ready = { id: '1', stay: 'a', name: 'a', place: null, medicine: 'x', by: 'x', mine: false, at: '', second: null };
        expect(givingHead([], [ready]).title).toBe('A colleague needs a second pair of eyes');
        expect(givingHead([], [{ ...ready, mine: true }]).title).toBe('Nothing to give now');
    });
    it('asks for words only where something is in the way', () => {
        const fine = { scans: true, scanned: true, after: false };
        expect(givingNeeds(line({}), { minutes: 5 }, fine, rule)).toEqual([]);
        expect(givingNeeds(line({}), { minutes: -30 }, fine, rule)).toEqual([]);
        expect(givingNeeds(line({}), { minutes: -31 }, fine, rule)).toEqual(['early']);
        expect(givingNeeds(line({}), { minutes: -1 }, fine, null)).toEqual(['early']);
        expect(givingNeeds(line({ inTheWay: ['allergy'] }), null, { ...fine, scanned: false }, rule)).toEqual(['allergy', 'scan']);
        expect(givingNeeds(line({}), { minutes: -300 }, { scans: false, scanned: false, after: true }, rule)).toEqual(['after']);
    });
    it('means the oldest open time, then the next one', () => {
        expect(nextSlot([slot('a', 'given'), slot('b', 'late'), slot('c', 'due')])?.due).toBe('b');
        expect(nextSlot([slot('a', 'given'), slot('c', 'soon')])?.due).toBe('c');
        expect(nextSlot([slot('a', 'ready')])).toBeNull();
        expect(lineOrder([line({ id: 'need', need: { given: 0, most: 1, last: null, next: null } }), line({ id: 'asked', closed: 'asked', slots: [slot('a', 'due')] }), line({ id: 'soon', slots: [slot('a', 'soon')] }), line({ id: 'due', slots: [slot('a', 'due')] })]).map((l) => l.id)).toEqual(['due', 'soon', 'need', 'asked']);
        expect(paperSlots({ slots: [slot('a', 'given'), slot('b', 'ready'), slot('c', 'soon')] }).map((s) => s.due)).toEqual(['b', 'c']);
    });
    it('says what happened in one line', () => {
        expect(giveSays(give({ amount: 'half a tablet' }))).toBe('Given, half a tablet');
        expect(giveSays(give({ kind: 'not', why: 'doctor', words: 'Dr Zulu' }))).toBe('Not given: A doctor said no. Dr Zulu');
        expect(giveSays(give({ kind: 'refused' }))).toBe('Refused');
        expect((Object.keys(whyNot) as (keyof typeof whyNot)[]).filter(whyWords)).toEqual(['doctor', 'other']);
        expect(ruleSays(rule)).toEqual(['Up to 30 minutes before needs no reason', 'Late after 60 minutes', 'Nothing is called missed', 'A second person for: Schedule 5, insulin']);
    });
});
