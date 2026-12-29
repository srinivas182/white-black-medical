import { describe, expect, it } from 'vitest';
import { hoursOf, leftWords, nextStop, operationHead, operationLook, operationOrder, operationSteps, type MyOperationRow, type OperationRow } from './before-operation';

const row = (more: Partial<OperationRow> = {}): OperationRow => ({ id: '1', name: 'A', number: 1, day: '2027-01-05', days: 5, at: '2027-01-05 09:00', what: 'x', inApp: true, wants: false, answers: true, times: true, read: 'English', no: false, noSeen: false, tell: 0, unseen: null, asks: 0, ready: true, ...more });

describe('before an operation, at home', () => {
    it('counts only what the hospital has asked', () => {
        const mine = { stops: [], questions: [], read: null, timesRead: true, said: null } as unknown as MyOperationRow;
        expect(operationSteps(mine)).toEqual([0, 1]);
        expect(operationSteps({ ...mine, stops: [{ key: '1', minutes: 60, until: null, stamp: null }], timesRead: true, read: 'isiZulu' })).toEqual([2, 2]);
    });
    it('names what ends next, and never one that is over', () => {
        const stop = (key: string, stamp: number | null) => ({ key, minutes: 1, until: '', stamp });
        expect(nextStop({ stops: [stop('a', 900), stop('b', 500), stop('c', 90)] }, 100)?.key).toBe('b');
        expect(nextStop({ stops: [stop('a', null)] }, 100)).toBeNull();
    });
    it('rounds the time that is left down', () => {
        expect([leftWords(119), leftWords(7_559), leftWords(7_200), leftWords(3 * 86_400 + 5)]).toEqual(['1 min', '2 h 5 min', '2 h', '3 days']);
        expect(hoursOf(90)).toBe('1.5');
    });
});

describe('for the hospital', () => {
    it('says a refusal before everything else', () => {
        expect(operationLook(row({ no: true, unseen: 4, tell: 1 })).words).toBe('Does not want it');
        expect(operationLook(row({ unseen: 4, tell: 2, ready: false })).words).toBe('2 answers need you');
        expect(operationLook(row({ ready: false, times: false, read: null })).words).toBe('Open: hours, reading');
    });
    it('puts people first who come tomorrow and do not know until when to eat', () => {
        const rows = [row({ id: 'a', wants: true }), row({ id: 'b', days: 1, times: false, day: '2027-01-01' }), row({ id: 'c', day: '2027-01-02' })];
        expect(operationOrder(rows).map((r) => r.id)).toEqual(['b', 'a', 'c']);
        expect(operationHead({ rows }).state).toBe('bad');
        expect(operationHead({ rows }).text).toContain('One more thing waits');
    });
});
