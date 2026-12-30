import { describe, expect, it } from 'vitest';
import { siteHead, siteSteps, span, type SecondSitePage } from './second-site';

const pair = (more: Partial<NonNullable<SecondSitePage['pair']>> = {}) => ({ here: 'a', there: 'b', heard: '04:12', silent: 0, behind: 1, looks: [{ key: 'follows', ok: true, hard: true, words: '' }], ...more });

describe('the second site', () => {
    it('says seconds so that a tired person can read them', () => {
        expect([span(9), span(60), span(72.4)]).toEqual(['9 s', '1 min', '1 min 12 s']);
    });
    it('never says ready before somebody practised at the hosting', () => {
        expect(siteHead({ pair: pair(), realAgo: null }).title).toContain('never practised');
        expect(siteHead({ pair: pair(), realAgo: 91 }).state).toBe('look');
        expect(siteHead({ pair: pair(), realAgo: 10 }).state).toBe('good');
    });
    it('puts what stops a switch on top', () => {
        expect(siteHead({ pair: null, realAgo: null }).title).toBe('There is no second site yet');
        expect(siteHead({ pair: pair({ silent: 6 }), realAgo: 1 }).title).toBe('The second site is silent');
        const looks = [{ key: 'files', ok: false, hard: false, words: '' }, { key: 'keys', ok: false, hard: true, words: '' }];
        expect(siteHead({ pair: pair({ looks }), realAgo: 1 }).note).toContain('Has the same keys: no.');
    });
    it('turns the first site off before the switch', () => {
        const at = (w: string) => siteSteps.findIndex((s) => s.title.includes(w));
        expect(at('first site off')).toBeLessThan(at('Switch'));
    });
});
