import { describe, expect, it } from 'vitest';
import data from '../proof.json' with { type: 'json' };
import { boardHead, doorState, paperKinds, paperLines, type ProofBoard } from './proof';

describe('proof for a medical aid', () => {
    it('never lets the desk release something about health', () => {
        for (const p of Object.values(paperKinds)) expect(p.health).toBe(p.who === 'doctor');
    });
    it('names a country beside each sentence about its law', () => {
        for (const l of data.letter) if (/\bAct\b|Regulation/.test(l.words)) expect(l.country).toBe('ZA');
    });
    it('shows the patient the words of a paper', () => {
        expect(paperLines('report', { words: 'Needed the X-ray.', minimum: false, person: 'Dr A', registration: 'MP 1' })).toEqual(['Needed the X-ray.', 'Dr A, MP 1']);
        expect(paperLines('claim', null)).toEqual([]);
    });
    it('says why a page is closed', () => {
        expect(doorState({ live: false, stopped: 'patient' })).toBe('Stopped by the patient');
        expect(doorState({ live: false, stopped: null })).toBe('The time is over');
    });
    it('puts questions before papers that are late', () => {
        const b = { work: true, asks: [], numbers: { questions: 1, late: 2, open: 3 } } as unknown as ProofBoard;
        expect(boardHead(b).title).toBe('1 question of medical aids');
        expect(boardHead({ ...b, numbers: { ...b.numbers, questions: 0 } }).title).toBe('2 are too late');
    });
});
