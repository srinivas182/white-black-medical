import { describe, expect, it } from 'vitest';
import { answersFor, answerWords, hourWords, leaves, listHead, medicineHead, medicineOrder, orderWords, patientHow, riskPart, takes, waitWords, type MedicineRow, type PatientList } from './stay-medicines';

const row = (more: Partial<MedicineRow>): MedicineRow => ({ id: 'a', name: 'A', place: null, ward: '', medicines: 1, open: 1, since: 10, asks: 0, mine: 0, needs: null, allergy: false, risk: null, first: false, ...more });
const can = { order: false, check: true, compare: true, risks: true, sign: true };

describe('one medicine in words', () => {
    it('says when, exactly as it was typed', () => {
        expect(hourWords({ kind: 'times', at: ['08:00', '14:00', '20:00'], why: '', most: null, gap: null })).toBe('Each day at 08:00, 14:00 and 20:00');
        expect(hourWords({ kind: 'need', at: [], why: 'pain', most: 1, gap: 6 })).toBe('Only when needed: pain. At most 1 time in 24 hours, with 6 hours between');
        expect(orderWords({ amount: '1 tablet', way: 'mouth', hours: { kind: 'once', at: ['09:00'], why: '', most: null, gap: null } })).toBe('1 tablet, by mouth. Once, at 09:00');
        expect(patientHow({ amount: '1 tablet', hours: { kind: 'times', at: ['08:00'], why: '', most: null, gap: null } })).toBe('1 tablet at 08:00');
    });
    it('says how long somebody waits', () => { expect([waitWords(5), waitWords(125), waitWords(4000)]).toEqual(['5 min', '2 h 5 min', '2 days']); });
});

describe('who first', () => {
    it('puts the same word in medicine and allergy before every number', () => {
        const rows = [row({ id: 'old', since: 900 }), row({ id: 'points', risk: { points: 9, why: [] } }), row({ id: 'done', open: 0, since: null, risk: { points: 20, why: [] } }), row({ id: 'allergy', allergy: true, since: 1 })];
        expect(medicineOrder(rows).map((r) => r.id)).toEqual(['allergy', 'points', 'old', 'done']);
    });
    it('says it in one sentence, to the pharmacist and to the doctor', () => {
        expect(medicineHead({ rows: [row({ open: 2, needs: 'in' })], can })).toEqual({ title: '2 medicines to look at', text: '1 list from home waits to be compared.' });
        expect(medicineHead({ rows: [row({ mine: 1 })], can: { ...can, order: true } }).title).toBe('The pharmacist has a question to you');
        expect(medicineHead({ rows: [row({ allergy: true })], can }).title).toContain('same word');
    });
    it('reads the points of the hospital aloud', () => {
        expect(riskPart({ kind: 'many', points: 2, from: 6, words: [] })).toBe('At least 6 medicines');
        expect(riskPart({ kind: 'words', points: 2, from: null, words: ['testa', 'inven'] })).toBe('A medicine with one of these words: testa, inven');
    });
});

describe('both lists', () => {
    it('offers only answers that fit', () => {
        const home = { id: 'h', name: 'x', strength: '', how: '', source: 'box' as const, by: '', at: '' };
        expect(answersFor({ home: null, medicine: 'm' }, 'in')).toEqual(['new']);
        expect(answersFor({ home: null, medicine: 'm' }, 'out')).toEqual(['new', 'stopped']);
        expect(answersFor({ home, medicine: null }, 'in')[0]).toBe('stopped');
        expect(answerWords('stopped', 'in')).not.toBe(answerWords('stopped', 'out'));
    });
    it('tells the patient what to take and what not', () => {
        const l: PatientList = { id: '1', kind: 'home', by: 'P', at: '', old: false, lines: [{ state: 'go', name: 'a', how: '', for: '' }, { state: 'new', name: 'b', how: '', for: '' }, { state: 'stopped', name: 'c', how: '', for: '' }] };
        expect(takes(l)).toHaveLength(2); expect(leaves(l).map((x) => x.name)).toEqual(['c']);
        expect(listHead(l)).toEqual({ title: 'You take 2 medicines at home', text: 'One is new or changed. Read it well.' });
        expect(listHead({ ...l, kind: 'now' }).title).toContain('in hospital');
    });
});
