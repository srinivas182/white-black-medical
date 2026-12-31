import { expect, it } from 'vitest';
import { aimSays, farSays, share, termSays, type Far } from './partners';

it('says how far the target is', () => {
    const aim = (came: number, target: number) => aimSays({ came, target, until: '2027-12-31' });
    expect([aim(1, 0), aim(2, 5), aim(5, 5), aim(7, 5)]).toEqual(['1 new centre in these three months. No target is agreed', '3 more to the target of 5', 'The target of 5 is reached', 'The target of 5 is reached']);
    expect([share(1, 0), share(1, 3), share(9, 3)]).toEqual([0, 33, 100]);
});

it('says an agreement in one sentence', () => {
    expect(termSays({ percent: 7.5, months: 12 }, 'R 500')).toBe('7,5% of what a centre has paid to us, without VAT, for 12 months, and R 500 when a centre has paid its first invoice');
    expect([termSays({ percent: 0, months: 1 }, null), termSays({ percent: 10, months: 1 }, null)]).toEqual(['No fee', '10% of what a centre has paid to us, without VAT, for 1 month']);
});

it('says nothing about a centre whose owner has not agreed', () => {
    const far: Far = { package: 'Centre', done: 2, of: 6, step: 'Prices', ready: false, came: true, quiet: 0 };
    expect([farSays(null), farSays(far), farSays({ ...far, came: false }), farSays({ ...far, ready: true })]).toEqual(['The owner has not opened this for you', '2 of 6 steps. Next: Prices', 'Nobody has signed in yet', 'The set-up is done']);
});
