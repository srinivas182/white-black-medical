import { expect, it } from 'vitest';
import { beginSteps, freeSay, funnel, minutesSay, nextStep } from './own-start';

it('finds the next step', () => {
    const s = (...done: boolean[]) => ({ steps: (['prices', 'address', 'hours', 'practice', 'numbers'] as const).map((key, i) => ({ key, done: done[i] ?? false })) });
    expect([nextStep(s()), nextStep(s(true, true)), nextStep(s(true, true, true, true, true))]).toEqual(['prices', 'hours', null]);
    expect(Object.keys(beginSteps)).toHaveLength(5);
});

it('says times and days in words', () => {
    expect([minutesSay(null), minutesSay(12), minutesSay(120), minutesSay(4320)]).toEqual(['None yet', '12 min', '2 hours', '3 days']);
    expect([freeSay(0), freeSay(1), freeSay(9)]).toEqual(['Today is the last free day', '1 free day left', '9 free days left']);
    expect(funnel({ asked: 9, began: 5, sent: 4, opened: 3, stays: 2, minutes: null, hours: null }).map((x) => x.value)).toEqual([9, 5, 4, 3, 2]);
});
