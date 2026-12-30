import { expect, it } from 'vitest';
import { foundAs, groups, hoursSay, rangeSay, type LocalTest } from './local-lab';

it('finds a test under every name', () => {
    expect([foundAs('Full blood count', ['FBC', 'Haemogram'], 'f.b.c'), foundAs('Full blood count', ['FBC'], 'blood'), foundAs('Full blood count', ['FBC'], 'urea'), foundAs('X', [], '')]).toEqual(['FBC', '', null, '']);
});

it('puts tests without a name first, those with a proposal on top', () => {
    const t = (id: string, link: string | null, maybe: string | null = null): LocalTest => ({ id, name: id, lab: 'L', own: false, link, maybe, described: true });
    const g = groups({ names: [{ id: 'n', title: 'N', names: [] }, { id: 'm', title: 'M', names: [] }], tests: [t('a', null), t('b', 'n'), t('c', null, 'n'), t('d', 'gone')] });
    expect(g.open.map((x) => x.id)).toEqual(['c', 'a', 'd']);
    expect(g.named.map((x) => [x.title, x.tests.length])).toEqual([['N', 1]]);
});

it('says hours and ranges in words', () => {
    expect([hoursSay(null), hoursSay(1), hoursSay(30), hoursSay(72)]).toEqual(['Not yet', '1 hour', '30 hours', '3 days']);
    expect([rangeSay({ low: '1', high: '2' }), rangeSay({ low: '', high: '2' }), rangeSay({ low: '', high: '' })]).toEqual(['1 to 2', 'up to 2', 'no range written down']);
});
