import { expect, it } from 'vitest';
import { newKey, readDiscount } from './bill';

it('reads rand and percent, and rounds half up', () => {
    expect(readDiscount('', 52000)).toBe(0);
    expect(readDiscount('R50', 52000)).toBe(5000);
    expect(readDiscount('10%', 52000)).toBe(5200);
    expect(readDiscount('12,5 %', 333)).toBe(42);
    for (const wrong of ['1,520', 'half', '101%', '600']) expect(readDiscount(wrong, 52000)).toBeNull();
});

it('makes a key the server accepts', () => {
    expect(newKey()).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
});
