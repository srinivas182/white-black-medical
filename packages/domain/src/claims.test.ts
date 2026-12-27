import { describe, expect, it } from 'vitest';
import { addCode, callSays, claimRules, claimSays, cleanCode, firstCode, goodCode, leftWords, looks, problemOf, seconds, sorted, stops, type Problem } from './claims';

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
