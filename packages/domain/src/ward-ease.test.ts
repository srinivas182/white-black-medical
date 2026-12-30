import { expect, test } from 'vitest';
import { giveWords, leftWords, measureWords, offeredTo, toHandOver } from './ward-ease';
import type { ShiftPerson } from './ward-nurse';

const one = { id: 'a', name: 'Nomvula Dube', place: 'Ward A, bed 2' };
const person = (id: string, nurse: string | null, to: string | null): ShiftPerson => ({ id, name: id, place: null, ward: '', score: null, told: null, nurse: nurse === null ? null : { id: nurse, name: nurse }, offered: to === null ? null : { id: to, name: to, words: 'Sleeps well', by: 'x' } });

test('the next person is named with the hour, and never called more ill', () => {
    expect(measureWords({ ...one, left: 0, at: '2027-09-20 22:00', minutes: -75 })).toBe('Since 22:00, 1 h 15 min ago.');
    expect(measureWords({ ...one, left: 0, at: '2027-09-20 22:00', minutes: 20 })).toBe('At 22:00.');
    expect(giveWords({ ...one, left: 0, medicines: 1, late: false })).toBe('1 medicine to give now.');
    expect(giveWords({ ...one, left: 0, medicines: 3, late: true })).toBe('3 medicines to give now, and it is late.');
    expect([0, 1, 4].map(leftWords)).toEqual(['Then nobody waits.', 'One more waits after that.', '4 more wait after that.']);
});

test('only my people can be offered, and only what was offered to me stands on top', () => {
    const all = [person('a', 'grace', null), person('b', 'grace', 'thabo'), person('c', 'thabo', 'grace'), person('d', null, null)];
    expect(toHandOver(all, 'grace').map((p) => p.id)).toEqual(['a']);
    expect(offeredTo(all, 'grace').map((p) => p.id)).toEqual(['c']);
});
