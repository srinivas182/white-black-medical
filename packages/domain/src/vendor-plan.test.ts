import { describe, expect, it } from 'vitest';
import { aimShare, aimState, firstOrdersHead, type Aim } from './vendor-plan';

const aim = (of: number, good: number): Aim => ({ key: 'answered', title: 'Answered in time', what: '', aim: 95, of, good });
describe('first orders', () => {
    it('never rounds up to an aim, and judges nobody on four orders', () => {
        expect(aimShare(aim(0, 0))).toBeNull();
        expect(aimShare(aim(200, 189))).toBe(94);
        expect([aim(0, 0), aim(4, 1), aim(4, 4), aim(20, 18), aim(20, 19)].map(aimState)).toEqual(['none', 'early', 'early', 'under', 'good']);
    });
    it('says the worst first, then what is still to reach', () => {
        const goals = [{ key: 'vendors', title: 'Vendors that sell', of: 3, now: 3 }, { key: 'orders', title: 'Orders that arrived', of: 50, now: 12 }];
        expect(firstOrdersHead({ goals, aims: [aim(20, 10)], vendors: [] }).title).toBe('Answered in time: 50 of 100');
        expect(firstOrdersHead({ goals, aims: [], vendors: [] }).title).toBe('Orders that arrived: 12 of 50');
        expect(firstOrdersHead({ goals: goals.slice(0, 1), aims: [], vendors: [] }).title).toBe('The start is done');
    });
});
