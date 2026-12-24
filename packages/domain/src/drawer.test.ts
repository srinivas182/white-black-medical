import { expect, it } from 'vitest';
import { countTotal, piecesOf } from './drawer';

it('adds up notes and coins', () => {
    expect(countTotal({ 20000: '2', 50: '3', 10: '' })).toBe(40_150);
    expect(countTotal({})).toBe(0);
    expect(countTotal({ 20000: '1.5' })).toBeNull();
    expect(countTotal({ 20000: '-1' })).toBeNull();
});
it('sends only what is there', () => { expect(piecesOf({ 20000: '2', 50: '0', 10: ' ' })).toEqual({ 20000: 2 }); });
