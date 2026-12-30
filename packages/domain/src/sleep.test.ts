import { describe, expect, it } from 'vitest';
import { sleepHead, sleepLook, wakeSum, wakeWords, wantsNote, type SleepRow, type WakeRule } from './sleep';

const row = (more: Partial<SleepRow>): SleepRow => ({ id: 'a', name: 'A', number: 1, what: 'x', side: 'left', day: '', at: null, urgent: false, surgeon: '', phase: 'look', look: 'none', since: null, due: null, late: false, score: null, signed: false, unlooked: false, ...more });
const rule: WakeRule = { name: 'x', source: 'y', enough: 3, times: 1, again: 10, parts: [{ key: 'a', words: 'A', least: 1, options: [{ words: 'no', points: 0 }, { words: 'yes', points: 2 }] }, { key: 'b', words: 'B', least: null, options: [{ words: 'no', points: 1 }, { words: 'yes', points: 3 }] }] };

describe('sleep and recovery', () => {
    it('adds up only what is complete, and wants the least of each part', () => {
        expect(wakeSum(rule, { a: 1 })).toBeNull();
        expect(wakeSum(rule, { a: 0, b: 1 })).toEqual({ total: 3, low: ['A'], enough: false });
        expect(wakeSum(rule, { a: 1, b: 0 })).toEqual({ total: 3, low: [], enough: true });
        expect(wakeWords({ ...rule, times: 2 })).toBe('3 points or more, 2 times in a row. Again every 10 minutes.');
    });
    it('puts a late score before everything', () => {
        expect(sleepHead({ rows: [row({}), row({ phase: 'recovery', late: true })] }).title).toBe('1 score is due');
        expect(sleepHead({ rows: [row({}), row({ phase: 'recovery' })] }).title).toBe('1 person is in recovery');
        expect(sleepHead({ rows: [row({})] }).title).toBe('1 person has to be looked at');
        expect(sleepHead({ rows: [] }).title).toBe('Nobody waits');
    });
    it('says one word for each step', () => {
        expect([row({}), row({ look: 'wait' }), row({ look: 'old' }), row({ phase: 'ready', look: 'unseen' }), row({ phase: 'left' }), row({ phase: 'left', unlooked: true }), row({ phase: 'recovery', late: true })].map((r) => sleepLook(r).words)).toEqual(['To look at', 'Not yet', 'Look again', 'Cannot wait', 'To sign', 'Left without the score', 'Score is due']);
    });
    it('asks for words where the hospital wants them, and always when nobody knows', () => {
        const q = { key: 'q', words: 'x', look: 'yes' as const };
        expect([wantsNote(q, 'yes'), wantsNote(q, 'no'), wantsNote(q, 'unknown'), wantsNote({ ...q, look: '' }, 'yes')]).toEqual([true, false, true, false]);
    });
});
