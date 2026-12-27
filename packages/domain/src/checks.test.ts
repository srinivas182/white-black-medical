import { describe, expect, it } from 'vitest';
import { againWords, checkRules, level, levelSays, pasted, share, walked } from './checks';

describe('checks', () => {
    it('says how high a risk is, for every size there can be', () => {
        expect([1, 2, 3, 4, 6, 9].map(level)).toEqual(['low', 'low', 'middle', 'middle', 'high', 'high']);
        expect(new Set(Object.values(levelSays).map((l) => l.words)).size).toBe(3);
        expect([checkRules.likely.length, checkRules.bad.length]).toEqual([3, 3]);
        expect(Object.keys(againWords)).toContain('90');
    });
    it('makes lines of a pasted list', () => {
        expect(pasted('1. The floor is dry\n2) Soap is there\n\n• Soap is there\n1.2.3 The bin is closed\n  - 3 chairs are clean\na) The door shuts\n24 hour number is on the wall', 60).lines).toEqual(['The floor is dry', 'Soap is there', 'The bin is closed', '3 chairs are clean', 'The door shuts', '24 hour number is on the wall']);
        expect(pasted('One\nTwo\nThree', 2)).toEqual({ lines: ['One', 'Two'], left: 1 });
        expect(pasted('x'.repeat(200), 5).lines[0]).toHaveLength(160);
        expect(pasted(' \n\n', 5)).toEqual({ lines: [], left: 0 });
    });
    it('never says 0% where nothing was counted', () => { expect([share(0, 0), share(0, 4), share(3, 4)]).toEqual(['None', '0%', '75%']); });
    it('knows which lines wait for an answer', () => { expect(walked([{ key: 'a' }, { key: 'b' }], { a: 'no' })).toEqual({ done: 1, left: ['b'] }); });
});
