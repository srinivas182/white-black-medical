import { describe, expect, it } from 'vitest';
import { areas, chart, contrast, ink } from './index';

describe('design tokens', () => {
    it.each(Object.entries(areas))('%s: white text on the button colour is readable', (_, c) => {
        expect(contrast('#ffffff', c.base)).toBeGreaterThanOrEqual(4.5);
    });

    it.each(Object.entries(areas))('%s: dark and grey text on the tint are readable', (_, c) => {
        expect(contrast(c.ink, c.tint)).toBeGreaterThanOrEqual(4.5);
        expect(contrast(ink.mute, c.tint)).toBeGreaterThanOrEqual(4.5);
    });

    it('chart colours stand out from white', () => {
        for (const c of chart) expect(contrast(c, ink.surface)).toBeGreaterThanOrEqual(3);
    });
});
