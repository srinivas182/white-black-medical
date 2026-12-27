import { describe, expect, it } from 'vitest';
import book from '../imaging.json' with { type: 'json' };
import { freeTimes, imageKinds, imagingHead, readHead, readPlaces, stopsNow, waitWords, type ImageQuestion, type ImageRow } from './imaging';

const row = (more: Partial<ImageRow>): ImageRow => ({ id: 'a', number: 1, patientId: 'p', patient: 'Lerato', age: 40, exam: 'Chest', kind: 'xray', side: '', urgent: false, state: 'plan', machineId: 'm', at: '2027-06-07 09:00', minutes: 20, late: false, by: '', since: '', ...more });
describe('imaging', () => {
    it('does not take "I do not know" for a no', () => {
        const asks = book.questions as unknown as ImageQuestion[];
        expect(stopsNow(asks, { pregnant: 'no', heart: 'unknown', before: 'yes' }).map((q) => q.key)).toEqual(['heart']);
        expect(stopsNow(asks, { pregnant: 'yes' }).map((q) => q.key)).toEqual(['pregnant']);
    });
    it('finds free times between the others, and none in the past', () => {
        const m = { id: 'm', from: '08:00', until: '10:00' };
        const rows = [row({}), row({ at: '2027-06-07 08:00', state: 'off' }), row({ machineId: 'x', at: '2027-06-07 08:00' })];
        expect(freeTimes(m, rows, 30)).toEqual(['08:00', '08:15', '08:30', '09:30']);
        expect(freeTimes(m, rows, 30, '08:20')).toEqual(['08:30', '09:30']);
    });
    it('says first who waits for a doctor', () => {
        const b = { stopped: [] as ImageRow[], waiting: [] as ImageRow[], planned: [] as ImageRow[], day: '1', today: '1' };
        expect(imagingHead({ ...b, stopped: [row({})], waiting: [row({ urgent: true })] }).title).toBe('1 person waits for a doctor');
        expect(imagingHead({ ...b, waiting: [row({ urgent: true })] }).title).toBe('1 urgent one needs a time');
        expect(imagingHead({ ...b, planned: [row({}), row({ state: 'done' })] }).title).toBe('1 still to do today');
        expect(imagingHead(b).title).toBe('Nothing is waiting');
    });
    it('asks for a dose where there is a beam, and only there', () => {
        for (const k of Object.values(imageKinds)) expect(k.dose.length > 0).toBe(k.radiation);
        for (const k of Object.values(imageKinds)) if (k.main) expect(k.dose).toContain(k.main);
        for (const q of book.questions) expect(q.todo.length, q.key).toBeGreaterThan(10);
    });
});

describe('reports about pictures', () => {
    it('says how long somebody waits, never more than it was', () => {
        expect(waitWords(1)).toBe('1 minute');
        expect(waitWords(89)).toBe('89 minutes');
        expect(waitWords(119)).toBe('1 hour');
        expect(waitWords(47 * 60 + 59)).toBe('47 hours');
        expect(waitWords(71 * 60)).toBe('2 days');
    });
    it('offers "live" only for an ultrasound', () => {
        expect(readPlaces('xray').map(([k]) => k)).toEqual(['viewer', 'station', 'film']);
        expect(readPlaces('sono').map(([k]) => k)).toContain('live');
    });
    it('puts a finding that nobody has confirmed before everything else', () => {
        const numbers = { waiting: 3, urgent: 1, late: 0, oldest: 5, middle: null };
        expect(readHead({ rows: [], unheard: [{}] as never, numbers }).title).toBe('1 finding is not confirmed');
        expect(readHead({ rows: [], unheard: [], numbers }).title).toBe('1 urgent picture waits');
        expect(readHead({ rows: [], unheard: [], numbers: { ...numbers, urgent: 0 } }).title).toBe('Everything is read');
    });
});
