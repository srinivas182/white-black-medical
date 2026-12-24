import { expect, it } from 'vitest';
import { ticks } from './charts';

it.each([
    [31, [0, 10, 20, 30, 40]],
    [11, [0, 5, 10, 15]],
    [37500, [0, 10000, 20000, 30000, 40000]],
    [0, [0, 1]],
    [1, [0, 1]],
    [2, [0, 1, 2]],
])('uses round numbers up to %d', (max, expected) => {
    expect(ticks(max)).toEqual(expected);
});
