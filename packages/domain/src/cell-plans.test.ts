import { expect, it } from 'vitest';
import { growthHead, growthYears, planNext } from './cell-plans';

it('says how many cells are missing', () => {
    const now = { cells: 1, centres: 800 };
    expect([growthHead({ to: 10_000, aim: { cells: 10, month: null, perCentre: null }, now }), growthHead({ to: 500, aim: { cells: 1, month: 1, perCentre: 1 }, now })]).toEqual(['10\u00a0000 centres need 10 cells, 9 more than today', '500 centres need 1 cell']);
    expect([growthYears({ to: 1000, now, perWeek: 5 }), growthYears({ to: 10_000, now, perWeek: 10 }), growthYears({ to: 10_000, now, perWeek: 0 }), growthYears({ to: 500, now, perWeek: 1 }), growthYears({ to: 100_000, now, perWeek: 1 })]).toEqual(['40 weeks', '18 years', null, 'Reached', 'More than 100 years']);
});

it('tells each person the next step', () => {
    expect(planNext({ state: 'asks', mine: true, until: null })).toContain('another super admin');
    expect(planNext({ state: 'asks', mine: false, until: null })).toBe('Read every line, then allow it.');
});
