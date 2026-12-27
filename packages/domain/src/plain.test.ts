import { describe, expect, it } from 'vitest';
import { clock, heads, nexts, pickVoice, placeOn, sentences, sortMine, talkLangs, type PlainRow } from './plain';

describe('where a value stands', () => {
    it('puts the usual range in the middle', () => {
        expect(placeOn('4', '3', '5')).toMatchObject({ at: 50, side: 'in', beyond: false });
        const p = placeOn('4', '3', '5')!;
        expect([Math.round(p.from), Math.round(p.to)]).toEqual([33, 67]);
        expect(placeOn('3', '3', '5')!.side).toBe('in');
        expect(placeOn('5,1', '3', '5')!.side).toBe('high');
        expect(placeOn('<2.5', '3', '5')!.side).toBe('low');
    });
    it('stays on the line when a value is far away, and says so', () => {
        expect(placeOn('900', '3', '5')).toMatchObject({ at: 97, side: 'high', beyond: true });
        expect(placeOn('-40', '3', '5')).toMatchObject({ at: 3, side: 'low', beyond: true });
    });
    it('works with one border', () => {
        expect(placeOn('4', '', '5')).toMatchObject({ from: 0, side: 'in' });
        expect(placeOn('6', '', '5')!.side).toBe('high');
        expect(placeOn('90', '60', '')).toMatchObject({ to: 100, side: 'in' });
        expect(placeOn('0', '', '0')!.side).toBe('in');
    });
    it('draws nothing without a number or a range', () => {
        expect(placeOn('Not found', '3', '5')).toBeNull();
        expect(placeOn('4', '', '')).toBeNull();
        expect(placeOn('4', '5', '5')).toBeNull();
    });
});

describe('reading aloud', () => {
    const v = (name: string, lang: string, local = true) => ({ name, lang, local });
    it('takes only a voice of the device itself, and only in the right language', () => {
        expect(pickVoice([v('Cloud', 'en-ZA', false), v('Zira', 'en-US')], 'en')?.name).toBe('Zira');
        expect(pickVoice([v('Zira', 'en-US'), v('Leah', 'en_ZA')], 'en')?.name).toBe('Leah');
        expect(pickVoice([v('Cloud', 'zu-ZA', false), v('Zira', 'en-US')], 'zu')).toBeNull();
    });
    it('goes in sentences', () => { expect(sentences('Drink water. Come back!\nThank you')).toEqual(['Drink water.', 'Come back!', 'Thank you']); expect(sentences('')).toEqual([]); });
    it('writes seconds as a clock', () => { expect([clock(5), clock(75)]).toEqual(['0:05', '1:15']); });
});

it('shows new results first, then what has a day', () => {
    const row = (id: string, more: Partial<PlainRow>): PlainRow => ({ link: 'l', id, who: '', centre: '', phone: null, test: '', day: '2027-01-01', again: false, head: 'well', next: 'none', nextOn: null, fresh: false, asked: false, answered: false, ...more });
    expect(sortMine([row('old', {}), row('later', { day: '2027-02-01' }), row('dated', { next: 'again' }), row('new', { fresh: true })]).map((r) => r.id)).toEqual(['new', 'dated', 'later', 'old']);
});

it('says every head and step in words', () => {
    for (const x of [...Object.values(heads), ...Object.values(nexts)]) expect(x.title.length).toBeGreaterThan(5);
    expect(Object.keys(talkLangs)).toHaveLength(11);
});
