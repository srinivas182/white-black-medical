import { afterEach, expect, it } from 'vitest';
import places from '../words/places.json';
import list from '../words/catalogue.json';
import { blanksOf, cutBlanks, fill, hush, said, sameBlanks, say, sayFilled, share, speak, spoken, t } from './words';

afterEach(() => { speak('en', {}); hush(false); });

it('stays English for every text that has no other', () => {
    speak('zu', { Home: 'Ikhaya' });
    expect([t`Home`, t`Visits`, say('Home'), say('Lerato')]).toEqual(['Ikhaya', 'Visits', 'Ikhaya', 'Lerato']);
    expect(said({ a: 'Home', b: 'Other' })).toEqual({ a: 'Ikhaya', b: 'Other' });
});

it('puts blanks in the order of the other language, and shows nothing for an empty one', () => {
    speak('zu', { '{0} at {1}.': 'E-{1} no-{0}.' });
    expect(t`${'Dr Mokoena'} at ${'Sunrise'}.`).toBe('E-Sunrise no-Dr Mokoena.');
    expect(t`Free${null}${false}${undefined} ${0}`).toBe('Free 0');
    expect(fill('{0} {3}', ['a'])).toBe('a {3}');
});

it('finds a text of the server by its shape, and leaves the name alone', () => {
    speak('zu', { '{0} is added': 'U-{0} wengeziwe', '{0} is': 'x', 'Saved for {0}': 'Kulondolozelwe u-{0}' });
    expect([sayFilled('Lerato is added'), sayFilled('Saved for Home (1)'), sayFilled('Lerato is late')]).toEqual(['U-Lerato wengeziwe', 'Kulondolozelwe u-Home (1)', 'Lerato is late']);
    speak('en', {});
    expect(sayFilled('Lerato is added')).toBe('Lerato is added');
});

it('never reads a blank out of what a person typed', () => {
    expect(t`${'{1}'} and ${'x'}`).toBe('{1} and x');
});

it('keeps the pages of the staff English', () => {
    speak('zu', { Home: 'Ikhaya' });
    hush(true);
    expect([t`Home`, spoken()]).toEqual(['Home', 'en']);
});

it('compares blanks and never says 100% too early', () => {
    expect([sameBlanks('{0} at {1}', '{1} {0}'), sameBlanks('{0}', '{1}'), sameBlanks('a', 'b')]).toEqual([true, false, true]);
    expect(blanksOf('{day} {day} {time}')).toEqual(['{day}', '{time}']);
    expect(cutBlanks('With {0}.')).toEqual([{ text: 'With ', blank: false }, { text: '{0}', blank: true }, { text: '.', blank: false }]);
    expect([share(999, 1000), share(1000, 1000), share(0, 0)]).toEqual([99, 100, 0]);
});

it('wants two people for every text about health, money, consent and sharing', () => {
    const careful = places.filter((p) => p.careful).map((p) => p.key);
    expect(careful).toEqual(['money', 'emergency', 'privacy', 'share', 'passport', 'online', 'treatment', 'tests']);
    for (const w of list as { place: string; careful?: boolean }[]) expect(!!w.careful).toBe(careful.includes(w.place));
    expect(new Set(list.map((w) => w.id)).size).toBe(list.length);
});
