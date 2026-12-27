import { expect, it } from 'vitest';
import { addLine, orderLine, pickTests, piles, quickDays, resultSays, whenOf, type FollowRow } from './follow';

it('puts days into piles', () => {
    expect(['2027-01-30', '2027-01-31', '2027-02-07', '2027-02-08'].map((d) => whenOf(d, '2027-01-31'))).toEqual(['late', 'today', 'week', 'later']);
    const row = (id: string, due: string) => ({ id, due }) as FollowRow;
    expect(piles([row('a', '2027-03-01'), row('b', '2027-01-01')], '2027-01-31').map((p) => [p.when, p.rows.length])).toEqual([['late', 1], ['later', 1]]);
    expect(quickDays('2027-12-28').map(([d]) => d)).toEqual(['2027-12-28', '2028-01-04', '2028-01-27', '2028-03-28']);
});

it('says the most important thing about a result', () => {
    const r = { version: 1, flag: '' as const, call: false, seen: true, told: false, again: false };
    expect([resultSays({ ...r, call: true, seen: false }), resultSays({ ...r, again: true, seen: false }), resultSays({ ...r, seen: false }), resultSays(r), resultSays({ ...r, told: true })].map((x) => x.words)).toEqual(['Cannot wait', 'Looked at again', 'Not read yet', 'Patient not told', 'The patient knows']);
});

it('writes the order into the note once', () => {
    expect(addLine('Rest', orderLine('tests', ['Sugar', 'Kidney'], 12))).toBe('Rest\nTests ordered: Sugar, Kidney (order 12)');
    expect(addLine(undefined, orderLine('picture', ['Hand, left'], 3))).toBe('Picture ordered: Hand, left (order 3)');
});

it('puts tests that somebody often orders first, and keeps what is picked', () => {
    const tests = ['Alpha', 'Beta', 'Gamma'].map((name) => ({ id: name[0]!, name }));
    expect(pickTests(tests, ['G'], '', []).map((t) => t.id)).toEqual(['G', 'A', 'B']);
    expect(pickTests(tests, ['G'], 'bet', ['A']).map((t) => t.id)).toEqual(['A', 'B']);
});
