import { describe, expect, it } from 'vitest';
import { allergyText, boardHead, byWard, dayHead, kitchenCounts, lineTime, mealState, needOrder, needState, sortLines, type MealRow, type MyDayRow, type NeedLine, type Tray } from './hospital-day';

const need = (more: Partial<NeedLine> = {}): NeedLine => ({ id: 'n', kind: 'water', words: null, by: '', at: '', minutes: 5, coming: null, done: null, ...more });
const tray = (more: Partial<Tray> = {}): Tray => ({ id: 'a', name: 'A', born: '', ward: 'Ward A', place: null, state: 'dish', dish: 'Soup', kind: null, words: null, allergies: [], same: [], late: false, ...more });
const row = (more: Partial<MyDayRow> = {}): MyDayRow => ({ id: '', link: '', who: '', self: true, centre: '', today: '2027-09-20', at: '', lines: [], nurse: null, doctor: null, visits: null, eats: true, kind: null, allergies: [], meals: [], needs: [], questions: [], ...more });

describe('the day in hospital', () => {
    it('puts pain first, then what nobody has answered, then the oldest', () => {
        const all = [need({ id: 'a' }), need({ id: 'b', kind: 'pain', coming: { at: '', by: 'Grace' } }), need({ id: 'c', kind: 'worse', minutes: 1 }), need({ id: 'd', minutes: 9 }), need({ id: 'e', done: { at: '', by: 'Grace' } })];
        expect(needOrder(all).map((n) => n.id)).toEqual(['c', 'b', 'd', 'a']);
        expect(boardHead(all, 2)).toEqual({ title: 'One patient has pain or feels worse', text: 'Go there first. 2 questions wait for the round.' });
        expect(boardHead([need()], 0).title).toBe('One patient needs something');
        expect(boardHead([], 1)).toEqual({ title: 'Nobody needs anything now', text: '1 question waits for the round.' });
    });
    it('says kindly what comes next', () => {
        const line = (state: 'next' | 'late' | 'done', at: string | null = '10:00') => ({ id: state, words: 'X-ray', day: '2027-09-20', at, state });
        expect([lineTime(line('next')), lineTime(line('late')), lineTime(line('done')), lineTime(line('next', null))]).toEqual(['About 10:00', 'It takes a little longer than 10:00', 'Done', 'Some time in the day']);
        expect(sortLines([line('done'), line('next')]).map((l) => l.id)).toEqual(['next', 'done']);
        expect(dayHead(row({ lines: [line('done'), line('next')], needs: [need()] }))).toEqual({ title: 'X-ray', text: 'About 10:00. One wish is on its way.' });
        expect(dayHead(row()).text).toBe('The ward writes here what comes next.');
    });
    it('tells what becomes of a wish', () => {
        expect([need(), need({ coming: { at: '', by: 'Grace' } }), need({ done: { at: '', by: null } })].map(needState)).toEqual(['The ward sees it', 'Grace comes', 'Taken back']);
    });
    it('says "nothing to eat" before anything that was chosen', () => {
        const meal: MealRow = { meal: '', name: 'Lunch', day: '', at: '', ends: '', open: true, choice: { dish: 'd', name: 'Soup', mine: true, fits: true }, dishes: [] };
        expect([mealState(meal, false), mealState(meal, true), mealState({ ...meal, choice: { ...meal.choice!, fits: false } }, true), mealState({ ...meal, choice: null }, true), mealState({ ...meal, choice: null, open: false }, true)])
            .toEqual(['You may not eat or drink right now', 'Soup', 'Please choose again', 'The kitchen decides', 'Not chosen. Ask your nurse']);
    });
    it('counts only what may be cooked, and never says "no allergies"', () => {
        const rows = [tray(), tray(), tray({ dish: 'Pie', allergies: [{ words: 'Egg', from: 'home', day: '' }] }), tray({ state: 'nothing', dish: 'Pie' }), tray({ state: 'unfit', dish: 'Pie' }), tray({ state: 'open', dish: null, ward: 'Mothers' })];
        expect(kitchenCounts(rows)).toEqual({ dishes: [{ name: 'Pie', many: 1 }, { name: 'Soup', many: 2 }], trays: 3, calls: 2, allergies: 1 });
        expect(byWard(rows).map(([w, r]) => [w, r.length])).toEqual([['Mothers', 1], ['Ward A', 5]]);
        expect(allergyText([])).toBe('Nobody wrote anything down');
    });
});
