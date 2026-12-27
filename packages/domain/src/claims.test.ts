import { describe, expect, it } from 'vitest';
import { addCode, answerWords, callSays, canGo, lastArea, lastWords, lineSays, claimRules, claimSays, cleanCode, firstCode, goodCode, leftWords, looks, problemOf, seconds, sorted, stops, type Problem } from './claims';

const p = (...keys: Problem['key'][]): Problem[] => keys.map((key) => ({ key, about: '' }));

describe('claims', () => {
    it('says whose turn it is', () => {
        expect(claimSays({ state: 'open', confirmed: false, problems: p('no_codes', 'agree') }).key).toBe('doctor');
        expect(claimSays({ state: 'open', confirmed: true, problems: p('agree', 'no_check') })).toMatchObject({ key: 'repair', words: '1 to repair' });
        expect(claimSays({ state: 'open', confirmed: true, problems: p('no_check') }).key).toBe('send');
        expect(claimSays({ state: 'ready', confirmed: true, problems: [] }).key).toBe('ready');
        expect(claimSays({ state: 'gone', confirmed: true, problems: [] }).words).toBe('Bill cancelled');
    });
    it('puts what stops it first', () => {
        const list = p('no_check', 'agree', 'soon');
        expect(sorted(list).map((x) => x.key)).toEqual(['agree', 'no_check', 'soon']);
        expect([stops(list).length, looks(list).length]).toEqual([1, 2]);
        expect(problemOf('agree').who).toBe('desk');
    });
    it('cleans a code and keeps each one once', () => {
        expect(cleanCode(' a00.1 ')).toBe('A00.1');
        expect([goodCode('A00.1'), goodCode('A00'), goodCode('1A'), goodCode('A00.')]).toEqual([true, true, false, false]);
        const a = { code: 'A00.1', words: 'x' }; const b = { code: 'B00', words: 'y' };
        expect(addCode([a], a)).toEqual([a]);
        expect(firstCode([a, b], 'B00')).toEqual([b, a]);
        expect(addCode(Array.from({ length: claimRules.mostCodes }, (_, i) => ({ code: `C0${i}`, words: '' })), a)).toHaveLength(claimRules.mostCodes);
    });
    it('says how long there is', () => { expect([leftWords(-1), leftWords(0), leftWords(1), leftWords(9)]).toEqual(['1 day too late', 'Today is the last day', '1 day left', '9 days left']); });
    it('puts the log of the link into words', () => {
        expect(claimSays({ state: 'going', confirmed: true, problems: [] }).words).toBe('On its way');
        expect(callSays({ what: 'status', result: 'new' })).toContain('goes out again');
        expect([callSays({ what: 'ask', result: 'no' }), callSays({ what: 'send', result: 'silent' })]).toEqual(['Not a member, or they could not say', 'No answer']);
        expect([seconds(200), seconds(4200)]).toEqual(['under 1 s', '4 s']);
    });
});

describe('answers of medical aids', () => {
    const rand = (c: number) => `R ${c / 100}`;
    it('says each line in a few words', () => {
        expect([lineSays({ asked: 500, cents: 500 }, rand), lineSays({ asked: 500, cents: 0 }, rand), lineSays({ asked: 500, cents: 400 }, rand)]).toEqual(['Paid in full', 'Not paid', 'R 4 of R 5']);
    });
    it('has a next step for each answer and each last day', () => {
        for (const w of [...Object.values(answerWords), ...Object.values(lastWords)]) expect(w.todo.length).toBeGreaterThan(15);
    });
    it('sends only what can go, and at most one group', () => {
        const row = (id: string, why: string | null) => ({ id, why, bill: 1, billId: '', patient: '', scheme: '', day: '', cents: 1 });
        expect(canGo({ ready: [row('a', null), row('b', 'No member number'), row('c', null), row('d', null)], most: 2 })).toEqual(['a', 'c']);
    });
    it('gets louder when the last day comes close', () => {
        expect([20, 14, 3, -1].map((days) => lastArea({ kind: 'send', days }))).toEqual(['centres', 'day', 'support', 'support']);
        expect(callSays({ what: 'answer', result: 'new' })).toBe('Has not decided yet');
    });
});
