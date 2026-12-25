import { expect, it } from 'vitest';
import { leastVisits, leftWords, mostVisits, nowMinutes, nowNames, packagePoints } from './package';

it('always sells a number of visits, never as often as you like', () => {
    expect(leastVisits).toBeGreaterThan(1);
    expect(mostVisits).toBeLessThanOrEqual(12);
    expect(leftWords({ left: 4, visits: 5 })).toBe('4 of 5 visits left');
});
it('has a name for each length of available now', () => { expect(nowMinutes.every((m) => nowNames[m])).toBe(true); });
it('tells the patient the points that protect the money', () => {
    const all = packagePoints.map((p) => p.title + p.text).join(' ');
    expect(all).toMatch(/no last day/);
    expect(all).toMatch(/without a reason/);
    expect(all).toMatch(/not to a medical aid|Do not send the same visits to a medical aid/);
});
