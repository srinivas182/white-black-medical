import { describe, expect, it } from 'vitest';
import { newsMinutes, newsParts, sitePages, siteSections, sitePairs, sitePlan, siteTone, siteTones, siteTotal, siteWord, type SiteContent } from './website';

const none: SiteContent = { order: [], off: ['customers'], tones: {}, words: {}, pictures: {} };

describe('the public website', () => {
    it('has an own text for each place, inside its limit', () => {
        for (const s of siteSections) {
            expect(new Set(s.words.map((w) => w.key)).size).toBe(s.words.length);
            expect(siteTones).toContain(s.tone);
            for (const w of s.words) expect(w.text.length, `${s.key}.${w.key}`).toBeLessThanOrEqual(w.most);
        }
    });
    it('keeps start first and join last, and leaves out what is off', () => {
        expect(sitePlan(none)).toEqual(['start', 'changes', 'follow', 'places', 'packages', 'news', 'questions', 'join']);
        expect(sitePlan({ ...none, order: ['money', 'doctors-help'] }, 'doctors')).toEqual(['doctors', 'money', 'doctors-help', 'switch', 'join']);
        const plan = sitePlan({ ...none, order: ['join', 'packages', 'gone', 'changes'], off: ['follow', 'start', 'packages'] });
        expect(plan.slice(0, 3)).toEqual(['start', 'packages', 'changes']);
        expect(plan.at(-1)).toBe('join');
        expect(plan).not.toContain('follow');
        expect(plan).not.toContain('gone');
    });
    it('takes the text and the colour of HQ before its own', () => {
        const c = { ...none, words: { 'start.headline': 'Ours', 'start.small': '' }, tones: { start: 'green' } };
        expect(siteWord(c, 'start', 'headline')).toBe('Ours');
        expect(siteWord(c, 'start', 'small')).toBe('');
        expect(siteWord(none, 'start', 'button')).toBe('See the packages');
        expect(siteTone(c, 'start')).toBe('green');
        expect(siteTone({ ...none, tones: [] as unknown as Record<string, string> }, 'join')).toBe('orange');
    });
    it('leaves out empty questions and says nothing of customers that do not exist', () => {
        expect(sitePairs(none, 'questions', 'question', 'answer', 6)).toHaveLength(5);
        expect(sitePairs(none, 'customers', 'quote', 'name', 3)).toEqual([]);
        expect(siteTotal({ cents: 69900 }, 3)).toBe(209700);
    });
    it('has pages with an own address, and no part that stands nowhere', () => {
        const used = new Set(sitePages.flatMap((p) => p.parts));
        expect(new Set(sitePages.map((p) => p.path)).size).toBe(sitePages.length);
        for (const s of siteSections) expect(used, s.key).toContain(s.key);
        for (const p of sitePages) { expect(p.parts.at(-1)).toMatch(/^join/); expect(p.about.length).toBeLessThanOrEqual(160); for (const k of p.parts) expect(siteSections.map((s) => s.key)).toContain(k); }
    });
    it('reads the words of a piece of news, and never as a page of code', () => {
        expect(newsParts('One\ntwo\n\n## Head\n- a\n- b\n\n<b>x</b>')).toEqual([{ kind: 'text', words: 'One two' }, { kind: 'head', words: 'Head' }, { kind: 'list', lines: ['a', 'b'] }, { kind: 'text', words: '<b>x</b>' }]);
        expect(newsMinutes('word '.repeat(500))).toBe(3);
        expect(newsMinutes('')).toBe(1);
    });
});
