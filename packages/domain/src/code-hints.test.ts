import { describe, expect, it } from 'vitest';
import { hintSays, leftSays, share, whichOne } from './code-hints';

const o = (code: string, adds: string[]) => ({ code, words: '', adds, first: true });
describe('help with codes', () => {
    it('asks for what the note does not say', () => {
        expect(whichOne({ because: ['ear', 'pain'], open: true, options: [o('A1', ['left', 'inner']), o('A2', ['right', 'inner'])] })).toEqual(['left', 'right']);
        expect(hintSays(o('A1', ['left']))).toBe('The code also says: left. Your note does not.');
        expect(hintSays(o('A1', []))).toBeNull();
    });
    it('does not make a percentage of a few cases, and never rounds up to all', () => {
        expect([share(3, 4), share(199, 200), share(200, 200)]).toEqual(['3 of 4', '99%', '100%']);
    });
    it('says what was left out, only when the list says why', () => {
        expect(leftSays({ use: 4 })).toBe('');
        expect(leftSays({ sex: 1, day: 2 })).toBe('Left out, because your list says so: 1 for the other sex, 2 not valid on that day.');
    });
});
