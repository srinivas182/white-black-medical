import { describe, expect, it } from 'vitest';
import data from '../first-hour.json' with { type: 'json' };
import { cardWords } from './trips';
import { boardHead, doorClock, dueWords, hourLine, measuredOver, mustNot, rowState, spell, taskOrder, type HourTask, type OpenArrival } from './first-hour';

const task = (more: Partial<HourTask> = {}): HourTask => ({ id: 'a', kind: 'task', words: 'X', state: 'open', late: false, due: null, after: null, over: false, by: null, ended: null, end: null, ...more });
const row = (more: Partial<OpenArrival> = {}): OpenArrival => ({ id: 'a', number: 1, name: 'A', age: '', way: 'car', came: '2027-09-20 10:00', minutes: 3, with: 'B', filed: false, state: 'on', ended: null, what: 'Fell', tasks: { all: 0, done: 0, late: 0 }, next: null, crew: false, hand: null, ...more });

describe('the first hour', () => {
    it('counts from the door', () => {
        const came = '2027-09-20T08:00:00+00:00';
        const at = (s: number) => new Date(came).getTime() + s * 1000;
        expect([doorClock(came, at(65)), doorClock(came, at(3599)), doorClock(came, at(3900)), doorClock(came, at(-5))]).toEqual(['1:05', '59:59', '1 h 05', '0:00']);
        expect([spell(59), spell(60), spell(125), spell(3000)]).toEqual(['59 min', '1 h', '2 h 5 min', '2 days']);
    });
    it('calls nothing late without signed minutes', () => {
        expect(dueWords({ due: null })).toBe('No time is set');
        expect(dueWords({ due: { at: '2027-09-20 10:10', minutes: 4 } })).toBe('Until 10:10, 4 min left');
        expect(dueWords({ due: { at: '2027-09-20 10:10', minutes: 0 } })).toBe('Until 10:10, now');
        expect(dueWords({ due: { at: '2027-09-20 10:10', minutes: -1 } })).toBe('Late since 10:10');
        // Nor does the file that we deliver.
        expect(JSON.stringify(data.kinds) + JSON.stringify(data.ends)).not.toMatch(/\d/);
    });
    it('puts what ends soonest on top, and keeps the order of the set', () => {
        const all = [task({ id: '1' }), task({ id: '2', due: { at: '2027-09-20 10:20', minutes: 9 } }), task({ id: '3', due: { at: '2027-09-20 10:05', minutes: -6 }, late: true }), task({ id: '4', state: 'done' }), task({ id: '5' })];
        expect(taskOrder(all).open.map((t) => t.id)).toEqual(['3', '2', '1', '5']);
        expect(taskOrder(all).ended.map((t) => t.id)).toEqual(['4']);
    });
    it('says what matters most, and never who is most ill', () => {
        expect(rowState(row({ tasks: { all: 3, done: 1, late: 1 }, crew: true })).words).toBe('One line is late');
        expect(rowState(row({ crew: true })).words).toBe('Still with the crew');
        expect(rowState(row({ tasks: { all: 3, done: 1, late: 0 } })).words).toBe('1 of 3 done');
        expect(rowState(row({ tasks: { all: 3, done: 3, late: 0 } })).words).toBe('All lines are done');
        expect(boardHead({ open: [row({ tasks: { all: 1, done: 0, late: 1 } }), row()], coming: [] }).title).toBe('One patient: something is late');
        expect(boardHead({ open: [row(), row()], coming: [] }).title).toBe('2 patients are here');
        expect(boardHead({ open: [], coming: [] }).title).toBe('Nobody is here now');
    });
    it('reads each line in plain words', () => {
        expect(hourLine({ kind: 'done', body: { task: 'Warm blanket', words: '' } })).toEqual({ title: 'Done: Warm blanket', words: '' });
        expect(hourLine({ kind: 'who', body: { name: '', age: '60', sex: 'male' } }).words).toBe('No name, about 60');
        expect(hourLine({ kind: 'end', body: { why: 'home', words: '' } }).words).toBe('Went home');
        expect(hourLine({ kind: 'took', body: { from: 'crew' } }).title).toBe('Took over from the crew');
    });
    it('draws numbers of the crew and of the hospital in one line, without inventing any', () => {
        const crew = [{ kind: 'values' as const, body: { values: { pulse: 108 } }, clock: '09:50', gone: false }, { kind: 'values' as const, body: { values: { pulse: 1 } }, clock: '09:51', gone: true }];
        const here = [{ kind: 'values' as const, body: { values: { systolic: 140, diastolic: 80 } }, at: '2027-09-20 10:04' }, { kind: 'values' as const, body: { values: { pulse: 96 } }, at: '2027-09-20 10:09' }];
        expect(measuredOver(crew, here, 'pulse')).toEqual({ labels: ['09:50', '10:09'], values: [108, 96] });
        expect(measuredOver(crew, here, 'oxygen').values).toEqual([]);
    });
    it('says where an allergy stands, and whom to ask', () => {
        const none = { card: null, crew: null, patient: null, mustNot: [], lines: [] };
        expect(mustNot(none)).toEqual({ known: [], ask: [] });
        expect(mustNot({ ...none, patient: { id: 'a', file: 1, born: '', opens: true, allergies: [{ words: 'Nuts', from: 'visit', day: '2027-01-02' }] } }).known).toEqual([{ key: null, words: 'Nuts', from: 'from a visit, 2027-01-02' }]);
        // A colleague has read the card, and nobody else can see it.
        const read = { id: 1, kind: 'card' as const, body: { why: 'x' }, by: 'Grace', at: '2027-09-20 10:04', after: 4 };
        expect(mustNot({ ...none, lines: [read] })).toEqual({ known: [], ask: ['Grace'] });
        expect(mustNot({ ...none, lines: [read], mustNot: [{ key: 'k', words: 'Penicillin', from: 'card', by: 'Grace', at: '2027-09-20 10:05' }] })).toEqual({ known: [{ key: 'k', words: 'Penicillin', from: 'from the card, Grace, 10:05' }], ask: [] });
        const crew = { number: 1, state: 'on' as const, crew: 'T', taken: null, read: 1, mayTake: true, lines: [{ key: 'a', kind: 'card' as const, body: { words: cardWords({ allergies: ['Latex'], medicines: [], illnesses: [], more: '', contacts: [], name: 'A', birthDate: '1980-01-01', until: '' }) }, at: '', clock: '', gone: false, late: false }] };
        expect(mustNot({ ...none, crew }).known.map((k) => k.words).join()).toContain('Latex');
    });
});
