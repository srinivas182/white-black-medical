import { describe, expect, it } from 'vitest';
import { cssText, gapHead, listAge, paperHead, type GapPerson, type GapRow, type PaperWard } from './ward-paper';

const person = (mark: GapPerson['mark']): GapPerson => ({ id: 'a', name: 'A', born: '1980-01-01', bed: '1', mark, tasks: [], lines: [] });
const gap = (left: number, checked: GapRow['checked'] = null): GapRow => ({ id: 'g', ward: 'Ward A', from: '', until: '', why: 'network', by: '', all: 3, left, checked });
const ward = (due: boolean): PaperWard => ({ id: 'w', name: 'Ward A', people: 1, printed: null, drill: null, next: null, due });

describe('a ward without network', () => {
    it('says how old a list is', () => {
        const at = '2027-09-20T10:00:00.000Z';
        const later = (m: number) => Date.parse(at) + m * 60_000;
        expect(listAge(at, later(0))).toEqual({ words: 'made just now', old: false });
        expect(listAge(at, later(1)).words).toBe('1 minute old');
        expect(listAge(at, later(59)).old).toBe(false);
        expect(listAge(at, later(125))).toEqual({ words: '2 h 5 min old', old: true });
        // A clock that goes wrong never makes a list of the future.
        expect(listAge(at, later(-30)).words).toBe('made just now');
    });
    it('shows who is missing, then who has to look, then that it is over', () => {
        const mark = { kind: 'in', by: 'Grace', at: '' } as const;
        expect(gapHead({ people: [person(null), person(mark)], checked: null, mine: true }).title).toBe('One patient is missing');
        expect(gapHead({ people: [person(mark)], checked: null, mine: true }).text).toContain('Give the papers to a colleague');
        expect(gapHead({ people: [person(mark)], checked: null, mine: false }).text).toContain('Take the papers');
        expect(gapHead({ people: [], checked: null, mine: false }).title).toBe('Nobody lay on this ward');
        expect(gapHead({ people: [person(mark)], checked: { by: 'Carl', at: '', lesson: null }, mine: false }).title).toBe('Everything is in');
    });
    it('puts missing papers before the second look, and that before practice', () => {
        const rule = { days: 90, words: 'x', by: 'y', at: 'z' };
        expect(paperHead({ gaps: [gap(2), gap(1)], wards: [ward(true)], rule }).title).toBe('The papers of 3 patients are not typed in');
        expect(paperHead({ gaps: [gap(0)], wards: [ward(true)], rule }).title).toBe('One time waits for a second look');
        expect(paperHead({ gaps: [gap(0, { by: 'a', at: 'b' })], wards: [ward(true)], rule }).title).toBe('Ward A has to practise');
        expect(paperHead({ gaps: [], wards: [ward(false)], rule: null }).text).toContain('Decide how often');
    });
    it('lets no name of a ward end the style sheet', () => { expect(cssText('A"; } </style>\\')).toBe('"A ; }  /style  "'); });
});
