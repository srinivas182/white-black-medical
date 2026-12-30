import { expect, it } from 'vitest';
import { answersSay, shelf, type Answers, type ShelfItem } from './library';

const few: Answers = { taken: null, answers: null, yes: 0, partly: 0, no: 0 };
const item = (id: string, more: Partial<ShelfItem> = {}): ShelfItem => ({ id, kind: 'way', title: id, about: '', lines: [], medical: false, doctor: null, out: null, says: few, own: false, taken: null, said: null, ...more });

it('hides small numbers', () => {
    expect([answersSay(few, 5), answersSay({ ...few, taken: 7 }, 5), answersSay({ taken: 9, answers: 6, yes: 5, partly: 1, no: 0 }, 5)]).toEqual(['Fewer than 5 centres use it', '7 centres use it. Too few answers yet', '5 of 6 centres say it helps']);
});

it('finds by the words inside, and puts what helps first', () => {
    const all = [item('b', { lines: [{ text: 'Close the fridge', note: '' }] }), item('a', { kind: 'list' }), item('c', { says: { taken: 6, answers: 6, yes: 6, partly: 0, no: 0 } })];
    expect(shelf(all, 'all', 'FRIDGE', 'title').map((i) => i.id)).toEqual(['b']);
    expect(shelf(all, 'list', '', 'title').map((i) => i.id)).toEqual(['a']);
    expect(shelf(all, 'all', '', 'helps').map((i) => i.id)).toEqual(['c', 'a', 'b']);
});
