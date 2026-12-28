import { describe, expect, it } from 'vitest';
import { bedHead, bedStates, bedArea, dayWords, overnight, shiftWords, sinceWords, type BedState } from './wards';

const counts = { all: 10, free: 3, taken: 5, cleaning: 1, shut: 1 };
const wait = { id: 'a', number: 1, minutes: 5, ward: null, name: null };

describe('beds', () => {
    it('says first who waits', () => {
        expect(bedHead({ counts, asked: [wait] })).toEqual({ title: '1 person waits for a bed', text: '3 beds are free.' });
        expect(bedHead({ counts: { ...counts, free: 0 }, asked: [wait, wait] })).toEqual({ title: '2 people wait for a bed', text: 'No bed is free, and 1 has to be cleaned.' });
        expect(bedHead({ counts, asked: [] })).toEqual({ title: '3 beds are free', text: '5 of 10 are taken, 1 to clean.' });
        expect(bedHead({ counts: { ...counts, free: 1, cleaning: 0 }, asked: [] }).title).toBe('1 bed is free');
        expect(bedHead({ counts: { all: 0, free: 0, taken: 0, cleaning: 0, shut: 0 }, asked: [] }).title).toBe('No beds yet');
    });
    it('gives each state its own colour', () => {
        const all = [...(Object.keys(bedStates) as BedState[]), 'taken' as const];
        expect(new Set(all.map(bedArea)).size).toBe(all.length);
    });
    it('writes times in short words', () => {
        expect([0, 25, 180, 3000].map(sinceWords)).toEqual(['just now', 'since 25 min', 'since 3 h', 'since 2 days']);
        expect([0, 1, 4].map(dayWords)).toEqual(['since today', '1 day', '4 days']);
        expect(overnight({ starts: '19:00', ends: '07:00' })).toBe(true);
        expect(shiftWords({ id: 'a', name: 'Night', starts: '19:00', ends: '07:00', active: true })).toBe('19:00 to 07:00, next day');
    });
});
