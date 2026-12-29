import { describe, expect, it } from 'vitest';
import { boardTitle, freeBays, mixUps, timeWords, waitOrder, type BoardRow, type GivenColour } from './emergency-board';

const colour = (place: number, more: Partial<GivenColour> = {}): GivenColour => ({ key: String(place + 1), form: 'f', colour: 'yellow', name: 'x', place, old: false, by: '', at: '', words: '', see: 10, again: null, ...more });
const row = (number: number, more: Partial<BoardRow> = {}): BoardRow => ({ id: String(number), number, minutes: 10, bay: null, unknown: false, mustNot: false, late: 0, colour: null, doctor: null, name: `Name ${number}`, age: '', sex: 'unknown', what: '', with: '', found: null, ...more });
const form = { id: 'f', lines: [] };

describe('the order of the board', () => {
    it('puts somebody without a colour first, then the order of the hospital, then who is over the time, then the longest wait', () => {
        const rows = [row(1, { colour: colour(1), minutes: 90 }), row(2, { colour: colour(1, { see: -3 }), minutes: 30 }), row(3, { colour: colour(0), minutes: 1 }), row(4), row(5, { colour: colour(0, { old: true }), minutes: 20 }), row(6, { colour: colour(1), minutes: 95 })];
        expect(waitOrder(rows).map((r) => r.number)).toEqual([5, 4, 3, 2, 6, 1]);
    });
    it('says a time only when the hospital has written one', () => {
        expect(timeWords(row(1))).toBeNull();
        expect(timeWords(row(1, { colour: colour(0, { see: null }) }))).toBeNull();
        expect(timeWords(row(1, { colour: colour(0, { see: 0, again: 5 }) }))!.words).toBe('A doctor now, look again in 5 min');
        expect(timeWords(row(1, { colour: colour(0, { see: 5, again: -1 }) }))).toEqual({ words: 'Look again, since 1 min', bad: true });
        expect(timeWords(row(1, { colour: colour(0, { see: null }), doctor: { name: 'Dr A', at: '2027-01-01 10:12' } }))!.words).toBe('A doctor is there since 10:12');
    });
    it('never says that all is well while somebody has no colour', () => {
        expect(boardTitle({ form, rows: [row(1), row(2, { colour: colour(0) })] }).title).toBe('One patient has no colour');
        // The one thing never hides the other.
        expect(boardTitle({ form, rows: [row(1), row(2, { colour: colour(0, { see: -1 }) })] }).text).toContain('the time of one patient is over');
        expect(boardTitle({ form: null, rows: [row(1)] }).text).toContain('signed no colours');
        expect(boardTitle({ form, rows: [row(1, { colour: colour(0) })] }).state).toBe('good');
    });
});

describe('people who can be mixed up', () => {
    it('warns about two without a name and two with the same one', () => {
        expect(mixUps([row(1, { unknown: true }), row(2)])).toEqual([]);
        const all = mixUps([row(1, { unknown: true }), row(2, { unknown: true }), row(3, { name: 'Anna Cele' }), row(4, { name: 'anna cele ' })]);
        expect(all[0]).toContain('number 1 and number 2');
        expect(all[1]).toContain('Anna Cele: number 3 and number 4');
    });
});

it('counts a bay as free only when it is empty and ready', () => {
    const bay = (id: string, more = {}) => ({ id, name: id, many: false, dirty: null, since: null, ...more });
    expect(freeBays({ rows: [row(1, { bay: 'a' })], bays: [bay('a'), bay('b'), bay('c', { dirty: 4 }), bay('d', { many: true })] })).toBe(1);
});
