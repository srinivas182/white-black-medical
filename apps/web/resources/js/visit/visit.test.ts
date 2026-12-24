import { describe, expect, it } from 'vitest';
import { book, checkIn, checkVitals, finishVisit, pay, saveVitals, startVisit, waited, waiting, type Result, type Visit } from './visit';

const base = { id: 'v1', patientId: 'p1', doctorId: 'd1', time: '10:40', type: 'centre', reason: 'Cough' } as const;
const good = { upper: 124, lower: 80, pulse: 72, temperature: 36.8, oxygen: 98 };
const must = (r: Result): Visit[] => {
    if (!r.ok) throw new Error(r.reason);
    return r.visits;
};

describe('first visit', () => {
    it('goes from booking to payment in order', () => {
        let v = must(book([], base));
        v = must(checkIn(v, 'v1', '10:32'));
        v = must(saveVitals(v, 'v1', good));
        v = must(startVisit(v, 'v1'));
        v = must(finishVisit(v, 'v1', ' Mild cold ', 'Rest'));
        v = must(pay(v, 'v1', 'card'));
        expect(v[0]).toMatchObject({ stage: 'done', note: 'Mild cold', paidBy: 'card', arrivedAt: '10:32' });
    });

    it('stops every step that comes too early or twice', () => {
        const booked = must(book([], base));
        expect(saveVitals(booked, 'v1', good).ok).toBe(false);
        expect(startVisit(booked, 'v1').ok).toBe(false);
        expect(finishVisit(booked, 'v1', 'x', '').ok).toBe(false);
        expect(pay(booked, 'v1', 'cash').ok).toBe(false);
        const arrived = must(checkIn(booked, 'v1', '10:32'));
        expect(checkIn(arrived, 'v1', '10:33')).toEqual({ ok: false, reason: 'This person is already checked in.' });
    });

    it('never books one doctor twice at the same time', () => {
        const one = must(book([], base));
        expect(book(one, { ...base, id: 'v2', patientId: 'p2' }).ok).toBe(false);
        expect(book(one, { ...base, id: 'v2', doctorId: 'd2' }).ok).toBe(true);
    });

    it('asks for a reason and for the findings', () => {
        expect(book([], { ...base, reason: '  ' }).ok).toBe(false);
        const open: Visit[] = [{ ...base, stage: 'with-doctor' }];
        expect(finishVisit(open, 'v1', ' ', 'Rest').ok).toBe(false);
    });

    it('lets a doctor open one visit at a time', () => {
        const list: Visit[] = [{ ...base, stage: 'with-doctor' }, { ...base, id: 'v2', stage: 'ready' }];
        expect(startVisit(list, 'v2')).toEqual({ ok: false, reason: 'Finish the open visit first.' });
    });

    it('catches typing mistakes in the checks', () => {
        expect(checkVitals(good)).toBeNull();
        expect(checkVitals({ ...good, upper: 1240 })).toContain('1240');
        expect(checkVitals({ ...good, pulse: Number.NaN })).toContain('empty');
        expect(checkVitals({ ...good, upper: 80, lower: 90 })).toContain('higher');
    });

    it('puts the longest wait first', () => {
        const list: Visit[] = [
            { ...base, stage: 'arrived', arrivedAt: '10:10' },
            { ...base, id: 'v2', stage: 'arrived', arrivedAt: '09:58' },
        ];
        expect(waiting(list, 'arrived').map((v) => v.id)).toEqual(['v2', 'v1']);
        expect(waited(list[1]!, '10:20')).toBe(22);
    });

    it('says so when the visit is gone', () => {
        expect(pay([], 'nope', 'card').ok).toBe(false);
    });
});
