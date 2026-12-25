import { expect, it } from 'vitest';
import { notShared, shareHours, spoken } from './share';

it('makes a code easy to say', () => { expect([spoken('12345678'), spoken('')]).toEqual(['1234 5678', '']); });
it('names what is not shared, and offers the shortest time first', () => {
    expect(notShared(['basics', 'visits', 'vitals'])).toEqual(['Treatment', 'Notes of doctors that you can read', 'Papers']);
    expect(shareHours.map((h) => h.hours)).toEqual([1, 24, 168, 720]);
});
