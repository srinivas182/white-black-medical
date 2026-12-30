import { describe, expect, it } from 'vitest';
import { afterCheck, afterHead, afterOpen, afterOrder, doorWords, type AfterRow } from './after-home';

const row = (more: Partial<AfterRow>): AfterRow => ({ id: 'a', name: 'A', number: 1, gone: '2027-01-01', inApp: false, check: 'done', due: '2027-01-03', tries: 0, things: 0, thingsLate: 0, report: 'read', questions: 0, ...more });

describe('after going home', () => {
    it('puts whoever may be in danger first, and then whoever waits longest', () => {
        const rows = [row({ name: 'done' }), row({ name: 'new', check: 'call', due: '2027-01-09' }), row({ name: 'old', check: 'call', due: '2027-01-05' }), row({ name: 'late', thingsLate: 1 }), row({ name: 'bad', check: 'look' }), row({ name: 'asked', questions: 1 })];
        expect(afterOrder(rows).map((r) => r.name)).toEqual(['bad', 'asked', 'old', 'new', 'late', 'done']);
    });
    it('says the most urgent thing on top, and never that all is well with somebody', () => {
        expect(afterHead([row({ check: 'look' }), row({ check: 'call' })], true)).toMatchObject({ state: 'bad', title: 'One answer worries' });
        expect(afterHead([row({ check: 'call' }), row({ check: 'lost' })], true).title).toBe('Call 2 people today');
        expect(afterHead([row({})], true)).toMatchObject({ state: 'good', title: 'Nobody waits for a call' });
        expect(afterHead([], false).state).toBe('look');
    });
    it('knows what is open', () => {
        expect(afterOpen(row({}))).toBe(false);
        expect(afterOpen(row({ things: 1 }))).toBe(true);
        expect(afterOpen(row({ report: 'yes' }))).toBe(true);
        expect(afterOpen(row({ check: 'soon' }))).toBe(false);
    });
    it('counts the calls that nobody took', () => {
        expect(afterCheck({ check: 'call', tries: 2 }).words).toBe('Call again, 2 times not reached');
        expect(afterCheck({ check: 'call', tries: 0 }).words).toBe('Call today');
    });
    it('tells the patient what the other doctor did', () => {
        expect(doorWords({ state: 'open', read: null, took: null })).toBe('Has not opened it yet');
        expect(doorWords({ state: 'open', read: 'x', took: { by: 'Dr A', at: 'x' } })).toBe('Has read it, and goes on with your care');
    });
});
