import { describe, expect, it } from 'vitest';
import data from '../theatre-stock.json' with { type: 'json' };
import { batchLine, findThings, minuteWords, usedHead, useLook, type ShelfThing, type UseRow } from './theatre-stock';

const use = (more: Partial<UseRow> = {}): UseRow => ({ id: 'a', case: 'c', way: 'stays', name: 'Screw', unit: 'pieces', amount: 1, batch: 'B1', ends: null, serial: '', place: null, brought: null, scanned: true, stop: null, over: null, pulled: false, day: '2027-01-01', at: '2027-01-01 10:00', by: 'x', settled: null, out: null, undone: null, ...more });
const thing = (name: string, batch: string): ShelfThing => ({ id: batch, item: name, name, unit: 'pieces', place: 'Theatre', batch, ends: null, left: 1, state: 'good' });

describe('what an operation used', () => {
    it('shows a batch that was called back before everything', () => {
        expect(usedHead({ uses: [use({ amount: 4 }), use({ pulled: true, name: 'Plate' })] })).toMatchObject({ state: 'bad', text: 'Tell the surgeon now: Plate.' });
        expect(useLook(use({ pulled: true })).words).toBe('Called back');
    });
    it('counts only what stays, and nothing that was taken back', () => {
        expect(usedHead({ uses: [use({ amount: 4 }), use({ way: 'used' }), use({ pulled: true, undone: { by: '', at: '', words: '' } })] }).title).toBe('4 things stay in the body');
        expect(usedHead({ uses: [] }).title).toBe('Nothing is written down yet');
    });
    it('finds by every word', () => {
        const shelf = [thing('Plate long', 'P1'), thing('Plate short', 'P2')];
        expect(findThings(shelf, 'plate p2').map((s) => s.id)).toEqual(['P2']);
        expect(findThings(shelf, ' ')).toEqual([]);
    });
    it('says batch and number', () => {
        expect(batchLine({ batch: 'B1', serial: 'S9' })).toBe('batch B1, number S9');
        expect(minuteWords(125)).toBe('2 h 5 min');
        expect(minuteWords(120)).toBe('2 h');
    });
    it('holds no price and no list of implants', () => expect(Object.keys(data)).toEqual(['about', 'rules', 'ways', 'moments', 'stops']));
});
