import { describe, expect, it } from 'vitest';
import { flagWords, isOdd, letterSays, longFor, nextStep, pickWork, rangeWords, signAlone, signGroups, whyCounts, type SignRow, type WorkRow } from './lab-results';

const row = (more: Partial<WorkRow> = {}): WorkRow => ({ id: 'a', sampleId: 's', patientId: 'p', patient: 'Sipho Khumalo', file: 1, test: 'Potassium', tube: 'gold', code: 'K7M2P4XQ9R', sticker: false, urgent: false, careful: false, state: 'todo', version: 0, came: '2027-06-07 09:00', waits: 5, due: null, late: false, held: false, typedBy: '', orderedBy: '', out: null, corrects: false, corrected: false, flag: '', call: '', doubt: false, seen: null, shown: null, sign: '', raised: false, holder: '', ...more });

describe('results', () => {
    it('says what has to happen next, and a call comes before everything', () => {
        expect(nextStep(row()).words).toBe('To test');
        expect(nextStep(row({ late: true })).words).toBe('Late');
        expect(nextStep(row({ held: true, late: true })).words).toBe('Waits for the machine');
        expect(nextStep(row({ state: 'typed' })).words).toBe('To check');
        expect(nextStep(row({ state: 'out', call: 'open', doubt: true })).words).toBe('Call now');
        expect(nextStep(row({ state: 'out', corrected: true })).words).toBe('Out, corrected');
    });
    it('puts calls and doubts into one list', () => {
        const rows = [row(), row({ id: 'b', state: 'out', call: 'open' }), row({ id: 'c', state: 'out', doubt: true }), row({ id: 'd', state: 'typed' })];
        expect(pickWork(rows, 'top').map((r) => r.id)).toEqual(['b', 'c']);
        expect(pickWork(rows, 'typed')).toHaveLength(1);
    });
    it('writes ranges and times in words', () => {
        expect([rangeWords({ low: '3.5', high: '5.1' }), rangeWords({ low: '', high: '5' }), rangeWords({ low: '60', high: '' }), rangeWords({ low: '', high: '' })]).toEqual(['3.5 to 5.1', '5 or less', '60 or more', '']);
        expect([longFor(35), longFor(95), longFor(120), longFor(4320)]).toEqual(['35 min', '1 h 35 min', '2 h', '3 days']);
    });
    it('has a word for every sign, and a missing range is not an odd value', () => {
        expect(isOdd('none')).toBe(false);
        expect(isOdd('low')).toBe(true);
        expect(flagWords.call).toBe('Cannot wait');
        expect(letterSays(row({ state: 'out', flag: 'odd' })).words).toBe('Not as usual');
        expect(letterSays(row({ state: 'out', corrected: true })).words).toBe('Corrected');
    });
});

describe('signing', () => {
    const row = (id: string, more: Partial<SignRow> = {}): SignRow => ({ id, seen: 1, testId: 't', test: 'Sugar', tube: 'grey', code: '', sticker: false, patient: id, born: '1980-01-01', urgent: false, values: [], before: null, why: [], typedBy: '', waits: 1, orderedBy: '', out: null, raised: false, may: true, ...more });
    it('puts only usual ones of one test together, and never more than the limit', () => {
        const rows = [row('a'), row('b', { why: ['odd'] }), row('c'), row('d', { testId: 'u' }), row('e', { may: false }), row('f')];
        expect(signGroups(rows, 2).map((g) => g.rows.map((r) => r.id))).toEqual([['a', 'c'], ['d']]);
        expect(signAlone(rows).map((r) => r.id)).toEqual(['b', 'e']);
    });
    it('shows first what cannot wait', () => {
        const call = { key: 'k', name: '', unit: '', kind: 'number' as const, value: '9', low: '', high: '', flag: 'call' as const };
        expect(signAlone([row('a', { why: ['words'] }), row('b', { why: ['odd'] }), row('c', { why: ['words'], urgent: true }), row('d', { why: ['odd'], values: [call] })]).map((r) => r.id)).toEqual(['d', 'c', 'b', 'a']);
        expect(whyCounts([row('a', { why: ['odd', 'words'] }), row('b', { why: ['odd'] })], { odd: 'Odd', words: 'Words' } as never)).toEqual([{ name: 'Odd', value: 2 }, { name: 'Words', value: 1 }]);
    });
});
