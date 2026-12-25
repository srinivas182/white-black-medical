import { expect, it } from 'vitest';
import { emptyItem, inWords, mostRepeats, plainCode, shownCode, withSchedule } from './script';

it('takes the repeats away from Schedule 6', () => {
    const six = withSchedule({ ...emptyItem(), repeats: '3' }, '6');
    expect(six.repeats).toBe('0');
    expect(withSchedule({ ...emptyItem(), repeats: '3' }, '4').repeats).toBe('3');
    expect([mostRepeats('6'), mostRepeats('5'), mostRepeats('')]).toEqual([0, 5, 0]);
});

it('says in words what the pharmacy may give', () => {
    expect(inWords({ ...emptyItem(), form: 'tablet', quantity: '28', repeats: '2' })).toBe('28 tablets, given 3 times');
    expect(inWords({ ...emptyItem(), form: 'syrup', quantity: '100' })).toBe('100 ml, given once');
});

it('reads a code however it was typed', () => {
    expect(plainCode(' k7m2p 4xq9r ')).toBe('K7M2P4XQ9R');
    expect(shownCode('K7M2P4XQ9R')).toBe('K7M2P-4XQ9R');
});
