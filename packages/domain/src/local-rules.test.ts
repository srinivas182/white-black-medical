import { describe, expect, it } from 'vitest';
import { localHead, paperGaps, waitsForLook, type FormField, type RegisterRow, type RegisterState } from './local-rules';

const person = (state: RegisterState): RegisterRow => ({ id: state, name: 'Grace', work: 'Nurse', number: 'TL 1234', mine: false, state, last: null });
const field = (key: string, kind: FormField['kind'], must = true): FormField => ({ key, label: `Question ${key}`, kind, must, options: [] });

describe('rules of a country', () => {
    it('says what a person of the centre has to do first', () => {
        expect(localHead({ country: 'Testland', pilot: null, people: [person('no'), person('missing')] }).title).toBe('One colleague may not work');
        expect(localHead({ country: 'Testland', pilot: null, people: [person('missing'), person('over'), person('soon')] }).title).toBe('Look up 2 people');
        expect(localHead({ country: 'Testland', pilot: { visit: null, visits: 0, care: null, next: null }, people: [person('ok')] }).title).toBe('Ready for the first visit?');
        expect(localHead({ country: 'Testland', pilot: null, people: null }).title).toBe('The rules of Testland');
        expect(['soon', 'limits', 'ok', 'none'].some((s) => waitsForLook({ state: s as RegisterState }))).toBe(false);
    });
    it('names what is missing on a paper', () => {
        const fields = [field('a', 'text'), field('b', 'tick'), field('c', 'date', false), field('d', 'number')];
        expect(paperGaps(fields, { a: ' ', b: false, d: '0' })).toEqual(['Question a', 'Question b']);
        expect(paperGaps(fields, { a: 'x', b: true, d: '1' })).toEqual([]);
    });
});
