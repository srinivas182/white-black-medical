import { describe, expect, it } from 'vitest';
import book from '../agents.json';
import { levelSays, levelsOpen, startPlan, planSays, readPercents, together, wayName } from './agents';

describe('agents', () => {
    it('reads percentages as people type them, and forgets empty levels at the end', () => {
        expect(readPercents(['10', '2,5', '', '1', '', ''])).toEqual([10, 2.5, 0, 1]);
        expect(readPercents(['', ''])).toEqual([]);
        expect(readPercents(['ten'])).toBeNull();
        expect(readPercents(['101'])).toBeNull();
        expect(readPercents(['-1'])).toBeNull();
        expect(readPercents(['2.55'])).toBeNull();
        expect(together([10, 2.5, 0.1, 0.2])).toBe(12.8);
    });
    it('says it in words', () => {
        expect(planSays({ percents: [10, 2.5], months: 12 })).toBe('level 1: 10%, level 2: 2,5%, for 12 months of each centre');
        expect(planSays({ percents: [10], months: 0 })).toBe('level 1: 10%, as long as the centre pays');
        expect(startPlan.percents).toHaveLength(levelsOpen);
        expect(planSays({ percents: [], months: 1 })).toBe('No commission');
        expect([1, 2, 4].map(levelSays)).toEqual(['You told the centre about us', 'An agent that you brought', '3 steps below you']);
        for (const w of book.ways) expect(wayName(w)).not.toBe(w);
    });
});
