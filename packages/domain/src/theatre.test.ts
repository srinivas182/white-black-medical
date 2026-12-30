import { describe, expect, it } from 'vitest';
import data from '../theatre.json' with { type: 'json' };
import { nextLine, theatreHead, theatreLook, theatreStep, wrongLines, type CheckLine, type TheatreRow, type TheatreState } from './theatre';

const s = (more: Partial<TheatreState> = {}): TheatreState => ({ said: 'none', marked: 'none', checks: ['none', 'none', 'none'], written: 'none', ...more });
const row = (more: Partial<TheatreRow> = {}): TheatreRow => ({ ...s(), id: 'a', name: 'A', number: 1, what: 'x', side: 'left', day: '2027-01-02', at: null, urgent: false, surgeon: 'S', mine: true, ...more });

describe('theatre', () => {
    it('goes through the steps of the day', () => {
        expect(theatreStep(s())).toBe('said');
        expect(theatreStep(s({ said: 'old' }))).toBe('said');
        expect(theatreStep(s({ said: 'yes' }))).toBe('marked');
        expect(theatreStep(s({ said: 'without', marked: 'without' }))).toBe('sleep');
        expect(theatreStep(s({ said: 'yes', marked: 'done', checks: ['open', 'none', 'none'] }))).toBe('sleep');
        expect(theatreStep(s({ said: 'yes', marked: 'done', checks: ['done', 'on', 'none'] }))).toBe('leave');
        expect(theatreStep(s({ said: 'yes', marked: 'done', checks: ['done', 'late', 'done'] }))).toBe('note');
        expect(theatreStep(s({ written: 'signed' }))).toBe('end');
    });
    it('an emergency that has begun is not sent back to the first step', () => expect(theatreStep(s({ checks: ['on', 'on', 'none'] }))).toBe('leave'));
    it('puts a no above everything', () => {
        expect(theatreLook(s({ said: 'back', marked: 'done', checks: ['done', 'none', 'none'] })).words).toContain('says no');
        expect(theatreHead({ today: '2027-01-02', rows: [row({ said: 'back' }), row()] })).toMatchObject({ title: 'One person says no', state: 'bad' });
        expect(theatreHead({ today: '2027-01-02', rows: [row()] }).title).toBe('One yes is missing today');
        expect(theatreHead({ today: '2027-01-01', rows: [row()] }).title).toBe('No operation today');
    });
    it('reads one line after another', () => {
        const lines: CheckLine[] = [{ key: '1', words: 'a', want: true, na: false }, { key: '2', words: 'b', want: false, na: true }];
        expect(nextLine(lines, {})?.key).toBe('1');
        expect(nextLine(lines, { 1: 'no' })?.key).toBe('2');
        expect(nextLine(lines, { 1: 'no', 2: 'no' })).toBeNull();
        expect(wrongLines(lines, { 1: 'no', 2: 'no' }).map((l) => l.key)).toEqual(['1']);
    });
    it('holds no line of a checklist and no consent', () => {
        expect(Object.keys(data)).toEqual(['about', 'rules', 'sides', 'who', 'moments', 'note']);
        for (const m of Object.values(data.moments)) expect(Object.keys(m)).toEqual(['title', 'short']);
    });
});
