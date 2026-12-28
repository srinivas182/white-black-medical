import { describe, expect, it } from 'vitest';
import { apart, claimsVerdict, labTrialRules, labVerdict, limitWords, missingWords, pairReasons, reasonsFor, type LabTrialHead, type SwitchingPage, type TrialTestShort } from './lab-trial';

const head: LabTrialHead = { id: '1', system: 'Old', from: '2027-05-01', to: '2027-05-14', least: 20, by: '', days: 14, day: 3, over: false, ended: null, stopped: null };
const one = (more: Partial<TrialTestShort>): TrialTestShort => ({ id: '1', name: 'A', same: 0, round: 0, within: 0, differs: 0, ours: 0, theirs: 0, open: 0, care: 0, both: 0, percent: null, many: 0, missing: [], pathologist: false, state: 'running', gone: false, ...more });
const lab = (tests: TrialTestShort[], trial: Partial<LabTrialHead> = {}): SwitchingPage['lab'] => ({ trial: { ...head, ...trial }, tests, days: [] });

describe('two laboratories side by side', () => {
    it('says how far apart two numbers are, and nothing where it cannot be counted', () => {
        expect(apart({ ours: '5.4', theirs: '5.1', off: 'differs' })).toBe('0.3 more here');
        expect(apart({ ours: '5.40', theirs: '5.5', off: 'within' })).toBe('0.10 less here');
        expect(apart({ ours: '<0.1', theirs: '0.1', off: 'differs' })).toBe('');
        expect(apart({ ours: '5', theirs: '90', off: 'unit' })).toBe('');
    });
    it('without a limit both have to be exactly the same', () => {
        expect(limitWords({ kind: 'same', amount: '' })).toBe('Exactly the same');
        expect(limitWords({ kind: 'plain', amount: '' })).toBe('Exactly the same');
        expect(limitWords({ kind: 'plain', amount: '0.2', unit: 'mmol/l' })).toBe('Up to 0.2 mmol/l apart');
        expect(limitWords({ kind: 'share', amount: '5' })).toBe('Up to 5% apart');
    });
    it('has no allowed difference of its own', () => {
        expect(JSON.stringify(labTrialRules)).not.toMatch(/mmol|limit"|amount/);
    });
    it('gives reasons that fit, and always one for "we do not know"', () => {
        for (const s of ['ours', 'theirs', 'differs', 'within', 'round'] as const) expect(reasonsFor(s).map(([k]) => k)).toContain('open');
        expect(reasonsFor('ours').map(([k]) => k)).not.toContain('not_here');
        expect(reasonsFor('theirs').map(([k]) => k)).toContain('not_here');
        expect(Object.entries(pairReasons).filter(([, r]) => r.breaks).map(([k]) => k)).toEqual(['ours', 'open']);
    });
    it('says what is missing for a signature', () => {
        expect(missingWords(one({ missing: ['days', 'open', 'many'], open: 1, many: 4 }), head)).toEqual(['Day 3 of 14', '1 result is not settled', '4 of 20 results compared']);
        expect(missingWords(one({ missing: ['days'] }), { ...head, day: 0 })).toEqual(['It has not begun']);
    });
    it('only signatures switch an old laboratory system off', () => {
        expect(labVerdict(null)).toBe('none');
        expect(labVerdict(lab([one({ percent: 100, missing: ['days'] })]))).toBe('keep');
        expect(labVerdict(lab([one({ state: 'ready' }), one({ state: 'signed' })]))).toBe('nearly');
        expect(labVerdict(lab([one({ state: 'signed', missing: ['open'] })]))).toBe('go');
        expect(labVerdict(lab([one({ state: 'signed' })], { ended: { at: '', by: '' } }))).toBe('done');
        expect(labVerdict(lab([], { stopped: { at: '', by: '', why: '' } }))).toBe('none');
    });
    it('claims need every medical aid, and money that fits', () => {
        const c = (more: object): SwitchingPage['claims'] => ({ numbers: { many: 9, done: 9, same: 9, open: 0 }, schemes: [{ name: 'A', many: 9, inRow: 25, enough: true }], aim: 25, days: 90, money: { fits: true, items: 0 }, gone: 0, ...more });
        expect(claimsVerdict(c({}))).toBe('go');
        expect(claimsVerdict(c({ gone: 1 }))).toBe('nearly');
        expect(claimsVerdict(c({ schemes: [{ name: 'A', many: 9, inRow: 2, enough: false }] }))).toBe('keep');
        expect(claimsVerdict(null)).toBe('none');
    });
});
