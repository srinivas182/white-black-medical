import { describe, expect, it } from 'vitest';
import data from '../after-care.json' with { type: 'json' };
import { afterHead, afterLook, daysAgo, shown, type AfterRow, type AfterState } from './after-care';

const row = (state: AfterState, more: Partial<AfterRow> = {}): AfterRow => ({ id: state, number: 1, name: 'A', age: '', known: true, came: '', left: '', days: 0, state, team: state === 'team' || state === 'care', payer: null, watch: null, ...more });

describe('money after an emergency', () => {
    it('gives the desk what it can do, and leaves the rest alone', () => {
        const all = (Object.keys(afterLook) as AfterState[]).map((s) => row(s));
        expect(shown(all, 'mine').map((r) => r.state)).toEqual(['unknown', 'payer', 'bill', 'give', 'asked']);
        expect(shown(all, 'team').map((r) => r.state)).toEqual(['care', 'team']);
        expect(shown(all, 'waits').map((r) => r.state)).toEqual(['care', 'waits']);
        expect(shown([row('billed', { watch: { on: '2027-01-01', now: true } })], 'mine')).toHaveLength(1);
    });
    it('puts a day that has come first, only for the desk', () => {
        const open = [row('waits', { watch: { on: '2027-01-01', now: true } }), row('team')];
        expect(afterHead({ open, can: { care: false, bill: true } }).title).toBe('One day has come');
        expect(afterHead({ open, can: { care: true, bill: false } }).title).toBe('One waits for your words');
        expect(afterHead({ open: [], can: { care: true, bill: true } }).title).toBe('Nothing waits for you');
    });
    it('delivers no last day and no price of anybody', () => {
        expect(JSON.stringify(data.payers)).not.toMatch(/\d/);
        expect([daysAgo(0), daysAgo(1), daysAgo(9)]).toEqual(['today', 'yesterday', '9 days ago']);
    });
});
