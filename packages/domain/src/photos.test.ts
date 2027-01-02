import { describe, expect, it } from 'vitest';
import { cut, photos, photosFor } from './photos';
import { shareKinds, sharePosts } from './posts';

describe('the photos', () => {
    it('have words for who cannot see them and the page where each is from', () => {
        for (const [key, p] of Object.entries(photos)) {
            expect(p.alt.length, key).toBeGreaterThan(8);
            expect(p.from).toBe(`https://www.pexels.com/photo/${key}/`);
            for (const v of p.at) expect(v > 0 && v < 1, key).toBe(true);
        }
    });
    it('stand on every challenge and every solution, never on tips, and never twice next to each other', () => {
        for (const p of sharePosts) expect(Boolean(photos[p.photo ?? '']), p.key).toBe(p.kind !== 'tips');
        for (const k of shareKinds) {
            const row = sharePosts.filter((p) => p.for === k.key && p.photo).map((p) => p.photo);
            expect(row.filter((x, i) => i > 0 && x === row[i - 1]), k.key).toEqual([]);
            expect(new Set(row).size, k.key).toBeGreaterThanOrEqual(6);
            expect(photosFor[k.key]!.every((x) => photos[x]), k.key).toBe(true);
        }
    });
    it('fill a box without a gap and keep the face in it', () => {
        for (const [pw, ph] of [[900, 1350], [1400, 930]] as const) for (const [bw, bh] of [[1080, 1350], [520, 630], [1080, 890]] as const) for (const at of [[0.1, 0.1], [0.66, 0.27], [0.95, 0.9]] as [number, number][]) {
            const c = cut([pw, ph], [bw, bh], at);
            expect(c.w / c.h).toBeCloseTo(bw / bh, 5);
            expect(c.x >= 0 && c.y >= 0 && c.x + c.w <= pw + 0.01 && c.y + c.h <= ph + 0.01).toBe(true);
            expect(at[0] * pw >= c.x && at[0] * pw <= c.x + c.w && at[1] * ph >= c.y && at[1] * ph <= c.y + c.h).toBe(true);
        }
    });
});
