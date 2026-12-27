import { describe, expect, it } from 'vitest';
import book from '../imaging.json' with { type: 'json' };
import { freeTimes, imageKinds, imagingHead, stopsNow, type ImageQuestion, type ImageRow } from './imaging';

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
