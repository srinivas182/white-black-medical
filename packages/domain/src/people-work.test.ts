import { describe, expect, it } from 'vitest';
import data from '../people-work.json' with { type: 'json' };
import { callAbout, callChoices, callEnds, callTitle, workDays } from './people-work';

describe('days of leave', () => {
    it('counts working days, over a weekend and a new year', () => {
        expect(workDays('2026-12-28', '2027-01-01')).toBe(5);
        expect(workDays('2027-07-02', '2027-07-05')).toBe(2);
        expect(workDays('2027-07-03', '2027-07-04')).toBe(0);
        expect(workDays('2027-07-03', '2027-07-04', 7)).toBe(2);
    });
    it('gives 21 days in a row as 15 working days', () => expect(workDays('2027-07-05', '2027-07-25')).toBe(15));
});

describe('calls', () => {
    it('lets nobody choose what only the program sets', () => {
        expect(callChoices).not.toContain('care');
        expect(callChoices).not.toContain('cover');
        expect(callChoices.every((k) => k in callAbout)).toBe(true);
    });
    it('shows the number of a missed call', () => {
        expect(callTitle({ name: 'No name yet', phone: '+27725550301' })).toBe('072 555 0301');
        expect(callTitle({ name: 'Zanele Dube', phone: '+27725550301' })).toBe('Zanele Dube');
    });
    it('has no word about health in what an agent can tap', () => {
        const all = [...Object.values(callAbout), ...Object.values(callEnds), ...Object.values(data.calls.tries)].join(' ');
        expect(all).not.toMatch(/result|test|sick|medicine|pregnan/i);
    });
});
