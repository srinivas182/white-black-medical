import { describe, expect, it } from 'vitest';
import { bandWords, callWords, clockWords, everyList, inOrder, laterBy, olderScore, shiftOrder, minutesWords, scoreSign, shiftHead, whenOf, type ChartSet, type Score, type ShiftPerson, type ShiftTask } from './ward-nurse';

const score = (more: Partial<Score> = {}): Score => ({ total: 7, before: 2, at: '', minutes: 5, again: 60, call: 'soon', words: 'Call the ward doctor', one: false, rule: 'Made up', high: true, called: false, ...more });
const person = (more: Partial<ShiftPerson> = {}): ShiftPerson => ({ id: 'a', name: 'Sipho Dube', place: null, ward: 'Ward A', nurse: { id: 'n', name: 'Grace' }, offered: null, told: null, score: null, ...more });
const task = (left: number | null, due: ShiftTask['due'] = 'today'): ShiftTask => ({ id: 't', stay: 'a', words: 'x', kind: 'task', due, at: null, left, every: null, by: '', planned: '', moved: null });

describe('the shift of a ward nurse', () => {
    it('puts a task where it belongs', () => {
        expect([-31, -30, 0, 60, 61, null].map((l) => whenOf(task(l)))).toEqual(['late', 'now', 'now', 'now', 'next', 'none']);
        expect(whenOf(task(null, 'now'))).toBe('now');
    });
    it('says times like a person', () => {
        expect([5, 60, 135, 1440, 3000].map(minutesWords)).toEqual(['5 min', '1 h', '2 h 15 min', '1 day', '2 days 2 h']);
        expect([-90, 0, 20].map((left) => clockWords({ left }))).toEqual(['1 h 30 min ago', 'now', 'in 20 min']);
        expect(everyList.map(([k]) => Number(k))).toEqual([15, 30, 60, 120, 240, 360, 480, 720, 1440]);
    });
    it('puts people in the order in which they need somebody', () => {
        const all = [person({ id: 'd' }), person({ id: 'c', nurse: null }), person({ id: 'b', offered: { id: 'me', name: '', words: null, by: '' } }), person({ id: 'a', score: score() })];
        expect(shiftOrder(all, 'me').map((p) => p.id)).toEqual(['a', 'b', 'c', 'd']);
    });
    it('says when a sum is older than the newest measurement', () => {
        const set = (total: number | null, old = false): ChartSet => ({ id: '', at: '', by: '', values: {}, note: null, points: {}, why: null, corrects: null, old, gone: false, total, rule: null });
        expect([olderScore(score(), [set(null), set(7)]), olderScore(score(), [set(null, true), set(7)]), olderScore(null, [set(null)])]).toEqual([true, false, false]);
    });
    it('goes over midnight without the clock of the phone', () => {
        expect(laterBy('2027-09-20T23:45', 30)).toBe('2027-09-21T00:15');
    });
    it('puts a person who needs a doctor before late tasks', () => {
        const late = [task(-90)];
        expect(shiftHead({ me: 'n', tasks: late, people: [person({ score: score() })] }).title).toBe('Call a doctor for Sipho Dube');
        expect(shiftHead({ me: 'n', tasks: late, people: [person({ score: score({ called: true }) })] }).title).toBe('One task is late');
        expect(shiftHead({ me: 'n', tasks: late, people: [person({ nurse: null })] })).toEqual({ title: 'One task is late', text: '1 person has nobody who looks after them.' });
        expect(shiftHead({ me: 'n', tasks: [], people: [person()] }).title).toBe('Nothing is late');
        expect(shiftHead({ me: 'n', tasks: [], people: [] }).title).toBe('Nobody has a bed now');
    });
    it('takes the colour from what the hospital wants, not from the number', () => {
        expect(scoreSign(score())).toEqual({ area: 'store', words: 'Score 7, was 2, goes up' });
        expect(scoreSign(score({ call: '', total: 9, before: null }))).toEqual({ area: 'money', words: 'Score 9' });
        expect(scoreSign(score({ call: 'today', total: 2 })).words).toBe('Score 2, as before');
    });
    it('fills in the call with what was measured', () => {
        expect(callWords(score(), { values: { pulse: 120, systolic: 90, diastolic: 60, awake: 'voice' } })).toEqual({ what: 'The score is 7, before it was 2. Call the ward doctor', urgency: 'soon', now: 'Blood pressure: 90/60 mmHg, Pulse: 120 a minute, Awake: Reacts to voice' });
    });
    it('writes each line of a rule so that no value is left out', () => {
        expect(bandWords('pulse', [{ to: 30, points: 4 }, { to: 222, points: 0 }, { to: null, points: 5 }]).map((b) => b.text)).toEqual(['up to 30', '31 to 222', '223 and more']);
        expect(bandWords('temperature', [{ to: 39.5, points: 0 }, { to: null, points: 2 }]).map((b) => b.text)).toEqual(['up to 39,5', '39,6 and more']);
        expect(bandWords('air', { room: 0, extra: 2 })).toEqual([{ text: 'Air of the room', points: 0 }, { text: 'Extra oxygen', points: 2 }]);
        expect(inOrder(['awake', 'pulse', 'systolic'])).toEqual(['systolic', 'pulse', 'awake']);
    });
});
