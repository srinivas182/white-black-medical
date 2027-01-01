import { describe, expect, it } from 'vitest';
import { areas, chart, contrast, ink, ownColours, readableColour, sortColours } from './index';
import { tones } from './tones';

describe('design tokens', () => {
    it.each(Object.entries(areas))('%s: white text on the button colour is readable', (_, c) => {
        expect(contrast('#ffffff', c.base)).toBeGreaterThanOrEqual(4.5);
    });

    it.each(Object.entries(areas))('%s: dark and grey text on the tint are readable', (_, c) => {
        expect(contrast(c.ink, c.tint)).toBeGreaterThanOrEqual(4.5);
        expect(contrast(ink.mute, c.tint)).toBeGreaterThanOrEqual(4.5);
    });

    it.each(Object.entries(sortColours))('sorting colour %s: its words are readable', (_, c) => {
        expect(contrast(c.text, c.back)).toBeGreaterThanOrEqual(4.5);
    });

    it('chart colours stand out from white', () => {
        for (const c of chart) expect(contrast(c, ink.surface)).toBeGreaterThanOrEqual(3);
    });
});

describe('the own colour of a centre', () => {
    // A walk through all kinds of colours, from white to black.
    const many = Array.from({ length: 400 }, (_, i) => `#${((i * 41_893 + 7_919) % 0x1000000).toString(16).padStart(6, '0')}`).concat('#ffffff', '#000000', '#ffff00', '#808080', '#ff0000');

    it('is always readable, whatever a centre chooses', () => {
        for (const colour of many) {
            const own = ownColours(colour);
            expect(contrast('#ffffff', own.base)).toBeGreaterThanOrEqual(4.5);
            expect(contrast('#ffffff', own.deep)).toBeGreaterThanOrEqual(9);
            expect(contrast(own.ink, own.tint)).toBeGreaterThanOrEqual(7);
            for (const back of [own.tint, own.soft]) {
                expect(contrast(ink.mute, back)).toBeGreaterThanOrEqual(4.5);
                expect(contrast(ink.text, back)).toBeGreaterThanOrEqual(7);
            }
        }
    });

    it('stays the same when it is dark enough', () => {
        expect(readableColour('#0B7450')).toBe('#0b7450');
        expect(readableColour('#767676')).toBe('#767676');
        expect(readableColour('#777777')).not.toBe('#777777');
    });

    it('can be read in every colour of the website', () => {
        for (const t of Object.values(tones)) expect(contrast(t.back, t.on), t.title).toBeGreaterThanOrEqual(4.5);
    });
});
