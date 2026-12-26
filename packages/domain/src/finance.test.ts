import { expect, test } from 'vitest';
import { shareOf } from './finance';

test('a share is a whole cent, and never more than there is', () => {
    expect(shareOf(52_000, { percent: 60 })).toBe(31_200);
    expect(shareOf(333, { percent: 33.33 })).toBe(111);
    expect(shareOf(-333, { percent: 33.33 })).toBe(-111);
    expect(shareOf(5, { percent: 50 })).toBe(3);
    expect(shareOf(52_000, { cents: 20_000 }, 2)).toBe(40_000);
    expect(shareOf(30_000, { cents: 20_000 }, 2)).toBe(30_000);
    expect(shareOf(52_000, {})).toBe(0);
});
