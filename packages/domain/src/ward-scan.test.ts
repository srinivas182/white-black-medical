import { describe, expect, it } from 'vitest';
import { deviceLook, missingWords, nextStay, scanResults, scanSays, stopWords, testHint, testSays, type Scan } from './ward-scan';

const none = { band: { right: 1, unread: 0 }, square: { right: 1, unread: 0 }, label: { right: 1, unread: 0 }, box: { right: 1, unread: 0 } };
const scan = (x: Partial<Scan>): Scan => ({ result: 'patient', patient: null, thing: null, lines: [], cupboard: null, stock: null, ...x });

describe('scans on the ward', () => {
    it('never says yes, right or give it', () => {
        for (const r of scanResults) {
            const s = scanSays(r);
            expect(`${s.title} ${s.text}`).not.toMatch(/\b(correct|safe|right medicine|give it now|you can give)\b/i);
        }
        expect(scanSays('fits').text).toContain('not a yes');
    });
    it('is quiet only for what somebody can go on with', () => {
        expect(scanResults.filter((r) => scanSays(r).look === 'go')).toEqual(['patient', 'fits', 'cupboard']);
        expect(scanResults.filter((r) => scanSays(r).look === 'look')).toEqual(['no_list', 'no_medicine', 'thing', 'test']);
    });
    it('says what could not be checked', () => {
        expect(missingWords({ batch: 'B1', ends: '2027-01-01' })).toBeNull();
        expect(missingWords({ batch: null, ends: null })).toContain('Batch and end date');
        expect(missingWords({ batch: '', ends: null })).toContain('end date');
    });
    it('stays with the patient until somebody says next', () => {
        const patient = { stay: 'b', name: 'x', born: '', number: 1, place: null, allergies: [] };
        expect(nextStay(null, scan({ patient }))).toBe('b');
        expect(nextStay('a', scan({ result: 'other_patient', patient }))).toBe('a');
    });
    it('names a stop without the word stop', () => expect(stopWords('strength')).toBe('Another strength'));
});

describe('testing a device', () => {
    it('counts in a row', () => {
        expect(deviceLook({ kind: 'scanner', row: 0, right: 0, unread: 0 }, 200).words).toBe('Not tested yet');
        expect(deviceLook({ kind: 'scanner', row: 12, right: 40, unread: 1 }, 200).words).toBe('12 of 200 in a row');
        expect(deviceLook({ kind: 'phone', row: 200, right: 200, unread: 0 }, 200).area).toBe('money');
        expect(deviceLook({ kind: 'printer', row: 0, right: 5, unread: 2 }, 200).area).toBe('store');
    });
    it('tells a hand from a scanner', () => {
        expect(testSays({ result: 'other', got: '5' }, '1').words).toContain('number 5');
        expect(testSays({ result: 'unread', got: null }, '1')).toMatchObject({ ok: false });
        expect(testSays({ result: 'right', got: null }, '1').ok).toBe(true);
    });
    it('says what to change', () => {
        expect(testHint(none)).toBeNull();
        expect(testHint({ ...none, box: { right: 0, unread: 1 } })).toContain('GS');
        expect(testHint({ ...none, square: { right: 0, unread: 2 }, box: { right: 0, unread: 1 } })).toContain('bars only');
        expect(testHint({ ...none, band: { right: 0, unread: 1 } })).toContain('bars of a band');
    });
});
