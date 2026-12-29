import { describe, expect, it } from 'vitest';
import { leftOut, longWords, lookedShare, type OpeningRow } from './ward-access';

const row = (look: OpeningRow['look']): OpeningRow => ({ id: '1', who: 'A', mine: false, patient: 'B', ward: null, why: 'x', at: '2027-01-01 10:00', look });

describe('access by ward', () => {
    it('shows whom a rule would leave without a ward', () => {
        const people = [{ name: 'Ann', roles: ['ward-nurse'], planned: true }, { name: 'Ben', roles: ['ward-nurse'], planned: false }, { name: 'Cas', roles: ['ward-nurse', 'bed-manager'], planned: false }];
        expect(leftOut(people, ['bed-manager'])).toEqual(['Ben']);
        expect(leftOut(people, [])).toEqual(['Ben', 'Cas']);
    });
    it('says minutes in words', () => expect([0, 1, 30, 60, 90, 121].map(longWords)).toEqual(['0 minutes', '1 minute', '30 minutes', '1 hour', '1 hour 30 minutes', '2 hours 1 minute']));
    it('counts what somebody looked at, and never rounds up', () => {
        const yes = { right: true, words: null, by: 'C', at: '2027-01-01 11:00' };
        expect(lookedShare([])).toBeNull();
        expect(lookedShare([row(yes), row(yes), row(null)])).toBe(66);
    });
});
