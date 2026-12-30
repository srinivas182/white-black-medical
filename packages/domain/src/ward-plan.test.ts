import { describe, expect, it } from 'vitest';
import { callFirst, hospitalNeeds, oneHead, planHead, sameDay, wardCounts, wardNeeds, type HospitalRow, type WardRow } from './ward-plan';

const ward = (name: string, more: Partial<WardRow> = {}): WardRow => ({ id: name, name, state: 'none', back: false, goes: null, late: false, moved: 0, done: 0, of: 3, champions: 0, asked: 0, gaps: [], signs: 0, open: 0, ...more });
const hospital = (name: string, more: Partial<HospitalRow> = {}): HospitalRow => ({ id: name, name, wards: 4, live: 1, pilot: 0, dated: 1, late: 0, back: 0, open: 0, next: null, stale: false, ...more });
const spoken = (d: string) => d;

describe('ward by ward', () => {
    it('counts, and names the next ward', () => {
        const wards = [ward('A', { state: 'live', open: 2 }), ward('B', { state: 'date', goes: '2027-10-12' }), ward('C', { state: 'pilot', goes: '2027-10-11' }), ward('D')];
        expect(wardCounts(wards)).toEqual({ live: 1, pilot: 1, date: 1, none: 1, open: 2 });
        expect(planHead({ wards }, spoken)).toEqual({ title: '1 of 4 wards work with it', text: 'Next: C, 2027-10-11.' });
        expect(planHead({ wards: [ward('B', { state: 'date', goes: '2027-10-01', late: true })] }, spoken).text).toContain('has passed');
        expect(planHead({ wards: [] }, spoken).title).toBe('No ward is written down yet');
        expect(planHead({ wards: [ward('A', { state: 'live' })] }, spoken).title).toBe('Every ward works with it');
    });
    it('says when two wards begin on one day', () => {
        const on = (n: string, goes: string) => ward(n, { state: 'date', goes });
        expect(sameDay([on('A', '2027-10-12'), on('B', '2027-10-12'), on('C', '2027-10-13'), ward('D')])).toEqual([{ day: '2027-10-12', wards: ['A', 'B'] }]);
    });
    it('says what is missing, and never that a ward is safe', () => {
        expect(wardNeeds(ward('B', { goes: '2027-10-12', done: 1, gaps: ['Night'], signs: 1 }))).toEqual(['2 of 3 not ready', 'No champion: Night', 'One lead has signed']);
        expect(wardNeeds(ward('B', { of: 0 }))).toEqual(['The list is not written']);
        expect(wardNeeds(ward('A', { state: 'live', signs: 0 }))).toEqual([]);
        const all = oneHead({ ward: ward('B', { state: 'date', goes: '2027-10-12' }), missing: [], today: '2027-10-12' }, spoken);
        expect(all).toEqual({ title: 'Today is the day', text: 'What you wanted is done. A person says if it begins.' });
        expect(JSON.stringify(all)).not.toMatch(/safe/i);
        expect(oneHead({ ward: ward('B', { state: 'date', goes: '2027-10-12' }), missing: ['early', 'ready'], today: '2027-10-01' }, spoken).text).toBe('One thing is still missing.');
        expect(oneHead({ ward: ward('B', { back: true }), missing: ['date'], today: '2027-10-01' }, spoken).title).toContain('went back');
    });
    it('puts hospitals on top that need a call, and ranks nobody by speed', () => {
        const rows = [hospital('Zebra', { late: 1 }), hospital('Beta', { live: 4 }), hospital('Alpha', { live: 0, dated: 0 }), hospital('Delta', { live: 1 })];
        expect(callFirst(rows).map((r) => r.name)).toEqual(['Alpha', 'Zebra', 'Beta', 'Delta']);
        expect([hospitalNeeds(rows[0]!), hospitalNeeds(rows[1]!), hospitalNeeds(rows[2]!), hospitalNeeds(hospital('X', { back: 1 }))]).toEqual(['1 day has passed', null, 'No ward has a day', '1 went back']);
    });
});
