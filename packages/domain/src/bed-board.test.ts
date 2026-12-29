import { describe, expect, it } from 'vitest';
import { bedLooks, shortTime, sortBeds, type LiveBed } from './bed-board';

const marks = [{ id: 'o', name: 'Oxygen' }, { id: 's', name: 'Single room' }];
const bed = (more: Partial<LiveBed>): LiveBed => ({ id: '1', name: '1', ward: 'A', wardId: 'a', state: 'open', marks: [], held: null, soon: null, cleaner: false, ...more });

describe('find a bed', () => {
    it('says what is missing in words', () => {
        expect(bedLooks(bed({ marks: ['o', 's'] }), marks, ['o', 's'], 'a')).toEqual({ fit: 'fits', why: [] });
        expect(bedLooks(bed({ marks: ['o'] }), marks, ['o', 's'], 'b')).toEqual({ fit: 'free', why: ['No single room', 'Another ward than asked for'] });
    });
    it('knows a bed that is held, and for whom', () => {
        const held = { day: '2027-09-08', counts: true, mine: false };
        expect(bedLooks(bed({ held }), marks, [], null)).toEqual({ fit: 'free', why: ['Held for 8 Sept'] });
        expect(bedLooks(bed({ held: { ...held, counts: false } }), marks, [], null).why).toEqual(['Free until 8 Sept, then held']);
        expect(bedLooks(bed({ held: { ...held, mine: true } }), marks, [], null).fit).toBe('fits');
    });
    it('never calls a bed free that is not', () => {
        expect(bedLooks(bed({ state: 'cleaning', cleaner: true }), marks, [], null)).toEqual({ fit: 'soon', why: ['Somebody cleans it now'] });
        expect(bedLooks(bed({ state: 'taken', soon: { ready: false, day: '2027-09-07' } }), marks, [], null)).toEqual({ fit: 'soon', why: ['Free most likely on 7 Sept'] });
    });
    it('puts the best first and keeps the order of the wards', () => {
        const all = [bed({ id: 'dirty', state: 'cleaning' }), bed({ id: 'none' }), bed({ id: 'one', marks: ['o'] }), bed({ id: 'both', marks: ['o', 's'] }), bed({ id: 'two', marks: ['s'] })];
        expect(sortBeds(all, marks, ['o', 's'], null).map((x) => x.bed.id)).toEqual(['both', 'one', 'two', 'none', 'dirty']);
    });
    it('says times short', () => expect([0, 59, 60, 95].map(shortTime)).toEqual(['0 min', '59 min', '1 h', '1 h 35 min']));
});
