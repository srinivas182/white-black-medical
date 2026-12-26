import { describe, expect, it } from 'vitest';
import { barWidths, loads, needs, pickSamples, plainSample, plusHours, sampleSays, shownSample, toTake, type SampleRow } from './lab';

const row = (more: Partial<SampleRow>): SampleRow => ({ id: 'a', patientId: 'p', patient: 'Sipho Khumalo', file: 1, tests: ['Blood count'], tube: 'purple', keep: 'room', lab: 'Vaal', labId: 'l', own: false, state: 'wait', urgent: false, code: '', sticker: false, ordered: '2027-06-07 09:00', by: '', taken: null, takenBy: '', due: null, late: false, problem: '', bag: null, settled: false, ...more });

describe('samples', () => {
    it('makes one line for each patient, urgent first, then the longest wait', () => {
        const list = toTake([row({ patientId: 'a', ordered: '2027-06-07 08:00' }), row({ patientId: 'b', ordered: '2027-06-07 07:00' }), row({ patientId: 'c' }), row({ patientId: 'c', urgent: true }), row({ patientId: 'd', state: 'taken' })]);
        expect(list.map((r) => [r.patientId, r.tubes])).toEqual([['c', 2], ['b', 1], ['a', 1]]);
    });
    it('never mixes laboratories, warm and cold, or old ones in a bag', () => {
        const t = { state: 'taken' } as const;
        expect(loads([row(t), row({ ...t, keep: 'cold' }), row({ ...t, labId: 'x' }), row(t), row({ ...t, late: true }), row({})]).map((l) => l.rows.length)).toEqual([2, 1, 1]);
    });
    it('asks for a person until it is solved', () => {
        expect(needs(row({ state: 'refused' }))).toBe(true);
        expect(needs(row({ state: 'refused', settled: true }))).toBe(false);
        expect(needs(row({ state: 'sent', late: true }))).toBe(true);
        expect(pickSamples([row({}), row({ state: 'sent' }), row({ state: 'here' })], 'moving')).toHaveLength(1);
        expect(sampleSays({ state: 'wait', late: true })).toBe('Waits too long');
    });
    it('adds hours to the time of the centre, over midnight', () => { expect(plusHours('2027-06-07 22:30', 4)).toBe('2027-06-08 02:30'); });
    it('shows and reads a code', () => {
        expect(shownSample('K7M2P4XQ9R')).toBe('K7M2P-4XQ9R');
        expect(shownSample('GP00112233', true)).toBe('GP00112233');
        expect(plainSample(' k7m2p-4xq9r\n')).toBe('K7M2P4XQ9R');
    });
    it('draws bars: each sign is 11 wide, the end 13', () => {
        const w = barWidths('K7M2P4XQ9R')!;
        expect(w.reduce((a, b) => a + b, 0)).toBe(12 * 11 + 13);
        expect(w.slice(0, 6)).toEqual([2, 1, 1, 2, 1, 4]);
        expect(barWidths('ä')).toBeNull();
    });
});
