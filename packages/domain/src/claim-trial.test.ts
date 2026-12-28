import { describe, expect, it } from 'vitest';
import { byGroup, cameWords, casesFirst, sideWords, stepOf, stopsUs, trialRules, type TrialCase, type TrialRun } from './claim-trial';

const one = (key: string, good: boolean, group = 'Send a claim'): TrialCase => ({ key, good, group, why: '', title: key, wants: '', steps: [] });
const run = (...cases: TrialCase[]): TrialRun => ({ id: '1', at: '', by: '', version: '', good: cases.filter((c) => c.good).length, cases });

describe('trial of a switch', () => {
    it('puts what did not pass first, and counts by kind', () => {
        const cases = [one('a', true), one('b', false, 'What it pays'), one('c', true)];
        expect(casesFirst(cases).map((c) => c.key)).toEqual(['b', 'a', 'c']);
        expect(byGroup(cases)).toEqual([{ name: 'Send a claim', good: 2, many: 2 }, { name: 'What it pays', good: 0, many: 1 }]);
    });
    it('says what comes next', () => {
        const p = { real: true, last: null, certificate: null, aids: [] };
        const paper = { id: '1', person: 'L', number: '7', day: '2027-01-01', until: null, by: 'Z', why: null, stopped: null, stoppedBy: '' };
        expect(stepOf(p)).toBe('run');
        expect(stepOf({ ...p, last: run(one('a', false)) })).toBe('repair');
        expect(stepOf({ ...p, last: run(one('a', true)) })).toBe('ask');
        expect(stepOf({ ...p, last: run(one('a', true)), certificate: paper })).toBe('open');
        expect(stepOf({ ...p, last: run(one('a', true)), certificate: paper, aids: [{ id: '1', scheme: 'x', by: '', at: '' }] })).toBe('on');
    });
    it('reads an answer in words', () => {
        expect(['silent', 'keys', null, { accepted: true, reference: 'A1' }, { accepted: false, reason: 'No such member' }, { active: 'no' }, { needs: true }].map((c) => cameWords(c))).toEqual(['No answer', 'Our keys are wrong', 'Not known, or not decided yet', 'Yes, reference A1', 'No: No such member', 'Not a member', 'Wants to know more']);
    });
    it('has a group and a wish for each case, and three made-up medical aids', () => {
        expect(trialRules.cases.every((c) => c.group in trialRules.groups && c.wants !== '')).toBe(true);
        expect(new Set(trialRules.cases.map((c) => c.key)).size).toBe(trialRules.cases.length);
        expect(trialRules.aids.map((a) => a.scheme.startsWith('Test Aid '))).toEqual([true, true, true]);
    });
});

describe('side by side', () => {
    const theirs = (reason: 'ours' | 'theirs') => ({ kind: 'none' as const, cents: 0, reason, words: '', by: '', at: '' });
    it('stops us when ours is wrong or something is new, and not when the other one is', () => {
        expect(stopsUs({ state: 'differs', theirs: theirs('ours') })).toBe(true);
        expect(stopsUs({ state: 'differs', theirs: theirs('theirs') })).toBe(false);
        expect([stopsUs({ state: 'moved', theirs: theirs('theirs') }), stopsUs({ state: 'todo', theirs: null })]).toEqual([true, false]);
    });
    it('says an amount only when it pays a part', () => {
        expect([sideWords({ kind: 'less', cents: 40_827 }, (c) => `R${c / 100}`), sideWords({ kind: 'paid', cents: 1 }, String)]).toEqual(['Pays R408.27', 'Pays all of it']);
    });
});
