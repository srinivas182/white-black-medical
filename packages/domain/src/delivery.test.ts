import { describe, expect, it } from 'vitest';
import { codeWords, degrees, isCold, setupChecks, share } from './delivery';

describe('delivery', () => {
    it('reads a temperature as people type it', () => {
        expect(degrees('4,5')).toBe(4.5);
        expect(degrees(' 4.5 ')).toBe(4.5);
        expect(degrees('−3')).toBe(-3);
        expect(degrees('45 C')).toBeNull();
        expect(degrees('')).toBeNull();
    });
    it('knows cold also without internet', () => {
        expect(['2', '8', '4,5'].every(isCold)).toBe(true);
        expect(['1,9', '8,1', '-3', ''].some(isCold)).toBe(false);
    });
    it('asks for the paper of the inspection only when there is radiation', () => {
        expect(setupChecks(false).some((c) => c.key === 'radiation')).toBe(false);
        expect(setupChecks(true).find((c) => c.key === 'radiation')?.must).toBe(true);
    });
    it('writes codes and shares', () => {
        expect(codeWords('012345')).toBe('012 345');
        expect(share(2, 3)).toBe(67);
        expect(share(0, 0)).toBeNull();
    });
});
