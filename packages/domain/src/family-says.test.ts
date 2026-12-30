import { describe, expect, it } from 'vitest';
import { hardSubjects, mySayState, sayHead, sayOrder, saysShown, type SayRow } from './family-says';

const r = (id: string, o: Partial<SayRow> = {}): SayRow => ({ id, about: 'words', hard: 2, words: 'x', name: null, wrote: null, at: '2027-01-02 10:00', hours: 1, state: 'new', lines: [], ...o });

describe('what families say', () => {
    it('puts the hardest first and the answered last', () => {
        expect(sayOrder([r('a', { state: 'done', hard: 3 }), r('b'), r('c', { hard: 3 }), r('d', { hard: 3, at: '2027-01-01 10:00' })]).map((x) => x.id)).toEqual(['d', 'c', 'b', 'a']);
    });
    it('filters', () => {
        const all = [r('a', { state: 'done' }), r('b', { hard: 3 }), r('c', { state: 'hq' })];
        expect([saysShown(all, 'open').length, saysShown(all, 'hard').length, saysShown(all, 'done').length, saysShown(all, 'all').length]).toEqual([2, 1, 1, 3]);
    });
    it('does not take silence for a good sign', () => {
        expect(sayHead([]).text).toContain('does not mean that everything was easy');
        expect(sayHead([r('a')]).title).toBe('1 new message from a family');
        expect(sayHead([r('a', { state: 'look' })]).title).toBe('1 message waits for an answer');
    });
    it('counts only what was hard', () => { expect(hardSubjects([r('a'), r('b', { hard: 1 }), r('c', { about: 'time' }), r('d', { about: 'time', hard: 3 })])).toEqual([{ name: 'Getting a time, or waiting', value: 2 }, { name: 'Words I did not understand', value: 1 }]); });
    it('tells the patient what happens', () => { expect(['new', 'look', 'done'].map((s) => mySayState(s as 'new'))).toEqual(['Nobody has read it yet', 'Somebody has read it', 'Answered']); });
});
