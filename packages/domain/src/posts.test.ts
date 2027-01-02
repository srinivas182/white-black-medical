import { describe, expect, it } from 'vitest';
import { caption, linesOf, middle, shareAddress, shareKinds, sharePosts, tagsOf, wayLink } from './posts';
import { sitePages } from './website';

describe('the Share and Earn library', () => {
    it('has 20 different posts for each kind of reader, and each ends with a question or a wish', () => {
        expect(shareKinds).toHaveLength(11);
        for (const k of shareKinds) {
            expect(sharePosts.filter((p) => p.for === k.key), k.key).toHaveLength(20);
            expect(sitePages.some((p) => p.key === k.page), k.page).toBe(true);
        }
        for (const of of ['key', 'title', 'ask'] as const) expect(new Set(sharePosts.map((p) => p[of])).size, of).toBe(220);
        // Three tips stand in place of the text.
        expect(new Set(sharePosts.map(middle)).size).toBe(220);
        for (const p of sharePosts) expect(p.kind === 'tips' ? p.tips?.length === 3 && p.text === '' : p.text !== '' && !p.tips?.length, p.key).toBe(true);
        for (const k of shareKinds) for (const [kind, least] of [['challenge', 8], ['solution', 4], ['tips', 4]] as const) expect(sharePosts.filter((p) => p.for === k.key && p.kind === kind).length, `${k.key} ${kind}`).toBeGreaterThanOrEqual(least);
        for (const p of sharePosts) expect(p.tag, p.key).toMatch(/^#[A-Za-z0-9]{2,39}$/);
    });
    it('promises nothing that nobody can prove', () => {
        const all = sharePosts.map((p) => `${p.key} ${p.title} ${middle(p)} ${p.ask}`);
        // No success in numbers, no cure, no income, no best of all, and no price.
        expect(all.filter((t) => /\d ?%|guarantee|\bcures?\b|earn money|get rich|number one|\bthe best (system|program)|cheapest|free of charge|\bsaves? you \d/i.test(t))).toEqual([]);
    });
    it('makes links that count, and words for each way', () => {
        const p = sharePosts.find((x) => x.key === 'nurses-01')!;
        const k = shareKinds.find((x) => x.key === 'nurses')!;
        const link = 'https://x.test/a/ABCD2345';
        expect(wayLink(link, 'whatsapp', p, 'home')).toBe(`${link}?w=whatsapp&p=nurses-01`);
        expect(decodeURIComponent(shareAddress('whatsapp', p, k, link)!)).toContain(`${link}?w=whatsapp&p=nurses-01&to=hospitals`);
        // The whole post stands in the window of LinkedIn, and nobody pastes anything.
        for (const x of sharePosts) { const said = decodeURIComponent(shareAddress('linkedin', x, k, link)!); for (const words of [x.title, middle(x), x.ask, x.tag, '/a/ABCD2345?w=linkedin']) expect(said).toContain(words); expect(said.length, x.key).toBeLessThan(1500); }
        expect(shareAddress('facebook', p, k, link)).toContain(`u=${encodeURIComponent(`${link}?w=facebook&p=nurses-01&to=hospitals`)}`);
        expect(shareAddress('instagram', p, k, link)).toBeNull();
        expect(tagsOf({ ...p, tag: '#Nurses' }, k)).toBe('#Nurses #NursingSouthAfrica');
        expect(caption(p, k, link)).toContain(p.ask);
        for (const x of sharePosts) expect(decodeURIComponent(shareAddress('x', x, shareKinds.find((y) => y.key === x.for)!, '')!.split('text=')[1]!.split('&url')[0]!).length, x.key).toBeLessThanOrEqual(250);
    });
    it('breaks words into lines', () => expect(linesOf('one two three', 7, (s) => s.length)).toEqual(['one two', 'three']));
});
