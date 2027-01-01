import { describe, expect, it } from 'vitest';
import { siteSections, sitePairs, sitePlan, siteTone, siteTones, siteTotal, siteWord, type SiteContent } from './website';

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
        expect(sitePlan(none)).toEqual(['start', 'changes', 'follow', 'places', 'money', 'switch', 'packages', 'safety', 'questions', 'join']);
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
});
