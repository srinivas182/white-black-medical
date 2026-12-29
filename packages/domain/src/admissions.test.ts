import { describe, expect, it } from 'vitest';
import { admissionLooks, heldAll, shownBand, standsWords, type AdmissionRow } from './admissions';

const row = (more: Partial<AdmissionRow>): AdmissionRow => ({ kind: 'stay', id: 'a', name: 'A', number: 1, state: 'here', day: '', place: null, band: 'yes', aid: false, permission: null, asked: 0, held: 0, things: 0, ...more });
const words = (more: Partial<AdmissionRow>) => admissionLooks(row(more)).map((l) => l.words);

describe('taking people in', () => {
    it('puts the band before the money', () => {
        expect(words({})).toEqual([]);
        expect(words({ band: 'none', aid: true, asked: 500 })).toEqual(['No band', 'Medical aid: not asked', 'Deposit: open']);
        expect(words({ band: 'unknown', permission: { state: 'no', late: false } })).toEqual(['Not known who it is', 'Medical aid said no']);
    });
    it('says when the days of a yes are over', () => {
        expect(words({ aid: true, permission: { state: 'yes', late: true } })).toEqual(['Permission is over']);
        expect(standsWords({ state: 'yes', late: true }, true).words).toBe('The days are over. Ask again');
        expect([standsWords(null, false).words, standsWords(null, true).words, standsWords({ state: 'part', late: false }, true).words]).toEqual(['No medical aid', 'Nobody has asked yet', 'Said yes for a part']);
    });
    it('shows only what is still here when somebody has gone', () => {
        expect(words({ state: 'gone', band: 'none', aid: true, asked: 900, held: 100, things: 2 })).toEqual(['Give 2 things back', 'A deposit is still here']);
        expect(words({ asked: 900, held: 100 })).toEqual(['Deposit: a part']);
    });
    it('reads a band in three parts and adds up deposits', () => {
        expect(shownBand('1234567890')).toBe('123 456 7890');
        expect([heldAll({}), heldAll({ cash: 100, card: 250 })]).toEqual([0, 350]);
    });
});
