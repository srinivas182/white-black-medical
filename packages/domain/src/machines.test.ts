import { expect, it } from 'vitest';
import { dueWords, goesToTitle, jobWords, kindTitle, machineRules, monthsOn, stateTitle } from './machines';
import { cents, needsHead, quoteWords, under } from './quotes';

it('says when a machine needs somebody', () => {
    expect([null, -5, -1, 0, 1, 12].map(dueWords)).toEqual(['No day set', '5 days late', '1 day late', 'Today', 'Tomorrow', 'In 12 days']);
});

it('finds a day that exists, some months on', () => {
    expect(monthsOn('2027-01-31', 1)).toBe('2027-02-28');
    expect(monthsOn('2027-08-31', 6)).toBe('2028-02-29');
    expect(monthsOn('2027-12-05', 12)).toBe('2028-12-05');
});

it('has a word for each key, and says who pays for a loan machine', () => {
    expect([kindTitle('repair'), stateTitle('parts'), goesToTitle('destroy'), stateTitle('x')]).toEqual(['Repair', 'Parts are missing', 'Destroy it', '']);
    expect(machineRules.loanTerms).toMatch(/Normal wear.*vendor.*never more.*No rent/);
    for (const w of [...Object.values(jobWords), ...Object.values(quoteWords)]) expect(w.centre.length * w.vendor.length).toBeGreaterThan(0);
});

it('reads a price, and knows when head office has to look', () => {
    expect(['1 450,50', 'R1450.5', '12', 'abc', '1,234', ''].map(cents)).toEqual([145_050, 145_050, 1_200, null, null, null]);
    expect(under(10_000, 8_999)).toBe(10);
    expect(under(10_000, 11_000)).toBe(0);
    expect(needsHead([{ store: 10_000, price: 9_000 }], 10)).toBe(false);
    expect(needsHead([{ store: 10_000, price: 10_000 }, { store: 100, price: 89 }], 10)).toBe(true);
});
