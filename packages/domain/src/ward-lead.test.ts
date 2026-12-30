import { describe, expect, it } from 'vitest';
import { bedOrder, byLevel, leadHead, needWords, restWords, shiftLook, type LeadPerson, type LeadShift } from './ward-lead';

const shift = (more: Partial<LeadShift> = {}): LeadShift => ({ ward: 'w', shift: 's', name: 'Day', day: '2027-01-01', from: '', until: '', now: true, always: 2, byPeople: 3, need: 3, there: 3, missing: 0, spare: 0, people: 9, unknown: 0, who: [], asked: 0, notes: [], ...more });
const person = (more: Partial<LeadPerson> = {}): LeadPerson => ({ id: 'a', name: 'A', place: 'Ward A, bed 1', ward: 'Ward A', wardId: 'w', level: { key: 'l1', name: 'Little', by: '', at: '', old: false }, risks: [], allergies: [], score: null, late: 0, wishes: 0, may: false, ...more });
const risk = (late: boolean) => ({ root: 'r', name: 'Fall', todo: [], words: '', by: '', at: '', due: null, late });

describe('the ward at one look', () => {
    it('never says that a shift is safe', () => {
        const looks = [shift(), shift({ need: null }), shift({ missing: 2 }), shift({ unknown: 1 }), shift({ spare: 1 })].map((s) => shiftLook(s).words);
        expect(looks).toEqual(['As many as the number', 'No number yet', '2 missing', '1 person without a level', '1 more than the number']);
        expect(looks.join().toLowerCase()).not.toContain('safe');
    });
    it('says where the number comes from', () => {
        expect(needWords(shift())).toBe('The ward always needs 2, for the 9 people here now it needs 3.');
        expect(needWords(shift({ byPeople: null }))).toBe('The ward always needs 2.');
        expect(needWords(shift({ always: null, people: 1 }))).toBe('For the 1 person here now it needs 3.');
        expect(needWords(shift({ need: null }))).toContain('has not written');
    });
    it('puts a missing nurse now before everything, and a missing number is never "good"', () => {
        expect(leadHead([shift({ missing: 1 })], [person({ late: 1 })]).title).toBe('1 nurse missing now');
        expect(leadHead([shift()], [person({ late: 1 })]).title).toBe('One bed needs somebody');
        expect(leadHead([shift({ now: false, missing: 2 })], []).title).toBe('2 nurses missing in the next shifts');
        expect(leadHead([shift({ need: null })], []).state).toBe('look');
        expect(leadHead([], []).state).toBe('look');
        expect(leadHead([shift()], [person()]).state).toBe('good');
    });
    it('orders the beds by what waits', () => {
        const all = [person({ id: 'calm', place: 'bed 10' }), person({ id: 'two', place: 'bed 2' }), person({ id: 'risk', risks: [risk(false)] }), person({ id: 'late', risks: [risk(true)] }), person({ id: 'call', score: { total: 7, call: true, at: '' } })];
        expect(bedOrder(all).map((p) => p.id)).toEqual(['call', 'late', 'risk', 'two', 'calm']);
        expect(byLevel([{ key: 'l1', name: 'Little' }], [person(), person({ level: null })])).toEqual([{ name: 'Little', value: 1 }, { name: 'Not said yet', value: 1 }]);
    });
    it('gives facts about rest', () => {
        const m = { id: '', name: '', phone: '', before: 7, after: 0, week: 36, said: null };
        expect(restWords(m)).toBe('7 hours of rest before it, works right after it, 36 hours planned that week');
        expect(restWords({ ...m, before: null, after: null })).toBe('36 hours planned that week');
    });
});
