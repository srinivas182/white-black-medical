import { afterEach, describe, expect, it } from 'vitest';
import places from '../words/places.json';
import list from '../words/catalogue.json';
import { blanksOf, cutBlanks, dotted, doubtWords, fill, forgetHeard, heardTexts, hush, said, sameBlanks, say, sayFilled, share, speak, spoken, t, trialHead } from './words';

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

describe('texts that are not clear', () => {
    it('remembers what a page has shown, the longest first, and forgets it on the next page', () => {
        hush(false); speak('en', {}); forgetHeard();
        say('Home'); say('We send you a code each time'); t`You have ${3} visits today`;
        expect(heardTexts(['We send you a code each time']).map((x) => dotted(x.text))).toEqual(['You have … visits today']);
        expect(heardTexts()).toHaveLength(2);
        forgetHeard();
        expect(heardTexts()).toEqual([]);
        hush(true); say('A page of the staff is not kept'); expect(heardTexts()).toEqual([]); hush(false);
    });
    it('says what to do with the answers', () => {
        const numbers = { texts: 9, tried: 0, people: 0, doubts: 0, yes: 0, answers: 0 };
        expect(trialHead({ bad: [], numbers }).title).toBe('Nobody has tried these words yet');
        expect(trialHead({ bad: [], numbers: { ...numbers, answers: 4 } }).title).toBe('Everybody understood what they read');
        expect(doubtWords({ word: 2, long: 1 })).toBe('I do not know a word: 2, It is too long: 1');
    });
});
