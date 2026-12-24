import { expect, test } from 'vitest';
import rules from '../store.json' with { type: 'json' };
import { groupTitle, returnWords, stockWords } from './shop';

test('says when goods can be there, and what can come back', () => {
    expect(stockWords({ stock: 'here', days: 1 })).toBe('In stock, 1 day');
    expect(stockWords({ stock: 'order', days: 14 })).toBe('On order, about 14 days');
    expect(returnWords({ returnDays: 14, sterile: true })).toContain('once opened it cannot come back');
    expect(returnWords({ returnDays: 0, sterile: false })).toContain('nothing back');
    expect(groupTitle('needles')).toBe('Needles and syringes');
});

test('each rule points to a licence that exists', () => {
    for (const land of Object.values(rules.rules)) {
        const known = land.licences.map((l) => l.key);
        for (const k of land.kinds) for (const n of k.needs) expect(known).toContain(n);
    }
});
