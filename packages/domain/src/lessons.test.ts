import { describe, expect, it } from 'vitest';
import { choiceSays, differs, firstTicks, isOurs, most, topicSays, valueWords, type Choice } from './lessons';

const c = (more: Partial<Choice>): Choice => ({ key: 'lead', title: 'x', unit: 'hours', first: 2, path: '/', own: 4, values: [{ value: 2, centres: 9 }, { value: 4, centres: 6 }], rest: false, ...more });

describe('how others set it', () => {
    it('says it in words', () => {
        expect(valueWords({ unit: 'yes' }, 1)).toBe('Yes');
        expect(valueWords({ unit: 'days' }, 1)).toBe('1 day');
        expect(choiceSays(c({}))).toBe('You: 4 hours. Most often: 2 hours');
        expect(choiceSays(c({ own: 2 }))).toBe('You have what is chosen most');
        expect(choiceSays(c({ own: null }))).toBe('Most often: 2 hours');
        expect(choiceSays(c({ values: [] }))).toBe('Too few centres to show');
    });
    it('does not choose between two that are equal', () => {
        const same = c({ values: [{ value: 2, centres: 6 }, { value: 4, centres: 6 }] });
        expect(most(same)).toBeNull();
        expect(choiceSays(same)).toBe('Others do not agree');
        expect(differs(same)).toBe(false);
    });
    it('knows when it only shows what we have set', () => {
        expect(isOurs(c({}))).toBe(true);
        expect(isOurs(c({ first: 24 }))).toBe(false);
        expect(isOurs(c({ first: null }))).toBe(false);
    });
});
it('hides small numbers of a topic', () => {
    const t = { key: 'a', title: 'A', out: 1, counted: 0, waits: 0, tried: null, answers: null, yes: 0 };
    expect(topicSays(t, 5)).toBe('Fewer than 5 have tried one');
    expect(topicSays({ ...t, out: 0 }, 5)).toBe('None yet');
    expect(topicSays({ ...t, tried: 8, answers: 6, yes: 5 }, 5)).toBe('5 of 6 say it helps');
});
it('does not tick what a centre has', () => {
    const i = (id: string, have: boolean, may = true) => ({ id, kind: 'list' as const, title: id, have, may });
    expect(firstTicks({ id: 's', title: 's', about: '', items: [i('a', false), i('b', true), i('c', false, false)] })).toEqual(['a']);
});
