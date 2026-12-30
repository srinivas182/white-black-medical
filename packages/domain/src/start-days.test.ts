import { describe, expect, it } from 'vitest';
import { helpNow, helpWords, quietWords, startHead, startNeeds, type StartRow } from './start-days';

const today = '2027-10-04';
const row = (r: Partial<StartRow> = {}): StartRow => ({ key: 'theatre', state: 'none', goes: null, late: false, since: null, done: 0, of: 0, signs: 0, open: 0, serious: 0, talked: null, ...r });
const help = (day: string, from: number, until: number, who = 'Grace') => ({ id: `${day}${from}`, day, from, until, who });
const say = (d: string) => d;

describe('the first days of theatre and emergency', () => {
    it('says what is missing before it begins', () => {
        expect(startNeeds(row(), today)).toEqual(['The list is not written']);
        expect(startNeeds(row({ state: 'date', goes: '2027-10-11', of: 4, done: 3 }), today)).toEqual(['1 of 4 not ready']);
        expect(startNeeds(row({ state: 'date', goes: '2027-10-11', of: 4, done: 4, signs: 1 }), today)).toEqual(['One lead has signed']);
        expect(startNeeds(row({ state: 'date', goes: '2027-10-01', late: true, of: 4, done: 4, signs: 2 }), today)).toEqual(['The day has passed']);
        expect(startHead(row(), today, say)).toEqual({ title: 'It has no day yet', text: 'The list is not written.' });
        expect(startHead(row({ state: 'date', goes: today, of: 1, done: 1, signs: 2 }), today, say)).toEqual({ title: 'Today is the day', text: 'Nothing waits.' });
    });
    it('puts a serious point on top, and asks for a talk each day', () => {
        expect(startNeeds(row({ state: 'live', serious: 1, open: 3 }), today)).toEqual(['A serious point is open', 'No talk today yet', '2 points are open']);
        expect(startHead(row({ state: 'live', serious: 1, open: 1 }), today, say).title).toBe('A serious point is open');
        expect(startHead(row({ state: 'live' }), today, say)).toEqual({ title: 'Talk together today', text: 'Is anything not safe? A few minutes are enough.' });
        expect(startHead(row({ state: 'live', talked: today }), today, say).title).toBe('It runs, and you have talked today');
        expect(startNeeds(row({ state: 'over' }), today)).toEqual([]);
        expect(quietWords(null, 1)).toBe('Open now');
        expect(quietWords(1, 0)).toBe('1 day');
    });
    it('shows who helps, and the empty hours of a department that never closes', () => {
        const helps = [help(today, 420, 900), help(today, 900, 1440, 'Themba'), help('2027-10-05', 0, 420, 'Themba')];
        expect(helpWords(helps, today, 'theatre')).toBe('2 people');
        expect(helpWords(helps, today, 'emergency')).toBe('Nobody 00:00 to 07:00');
        expect(helpWords(helps, '2027-10-06', 'emergency')).toBe('Nobody yet');
        expect(helpNow(helps, today, 899)).toEqual(['Grace']);
        expect(helpNow(helps, today, 60)).toEqual([]);
    });
});
