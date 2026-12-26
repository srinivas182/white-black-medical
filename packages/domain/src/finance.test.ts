import { expect, test } from 'vitest';
import { checkLimits, checkParts, fits, shareOf } from './finance';

test('a share is a whole cent, and never more than there is', () => {
    expect(shareOf(52_000, { percent: 60 })).toBe(31_200);
    expect(shareOf(333, { percent: 33.33 })).toBe(111);
    expect(shareOf(-333, { percent: 33.33 })).toBe(-111);
    expect(shareOf(5, { percent: 50 })).toBe(3);
    expect(shareOf(52_000, { cents: 20_000 }, 2)).toBe(40_000);
    expect(shareOf(30_000, { cents: 20_000 }, 2)).toBe(30_000);
    expect(shareOf(52_000, {})).toBe(0);
});

test('a line of the bank fits to bills: all, a part of one, or not at all', () => {
    expect(fits(-90_000, [100_000, -10_000], false)).toBe('yes');
    expect(fits(-40_000, [100_000], true)).toBe('part');
    expect(fits(-40_000, [100_000], false)).toBe('no');
    // More than the bill, the wrong direction, parts of two bills, nothing chosen.
    for (const rests of [[30_000], [-100_000], [30_000, 100_000], []]) expect(fits(-40_000, rests, true)).toBe('no');
});

test('the money check looks at every part once, and ten exact days are the goal', () => {
    expect(new Set(checkParts.map((p) => p.key)).size).toBe(7);
    expect(checkLimits.exactDays).toBe(10);
});
