import { describe, expect, it } from 'vitest';
import { daysSay, paidShare, stayClaimHead, stayClaimSays, stayClaimShown, type StayClaimRow, type StayTime } from './stay-claims';

const row = (more: Partial<StayClaimRow> = {}): StayClaimRow => ({ id: 'a', patient: 'A', stay: 1, bill: 1, scheme: 'x', day: '2027-01-01', cents: 100, state: 'open', doctor: null, confirmed: false, problems: [], days: 90, answer: null, paid: 0, said: null, ...more });
const time = (more: Partial<StayTime> = {}): StayTime => ({ stay: 1, from: '2027-01-01', left: '2027-01-05', nights: 4, state: 'over', until: '2027-01-05', number: '', typed: '', ...more });

describe('claims of stays', () => {
    it('says whose turn it is', () => {
        expect(stayClaimSays(row()).words).toBe('Name a doctor');
        expect(stayClaimSays(row({ doctor: 'Dr B' })).words).toBe('The doctor confirms the codes');
        expect(stayClaimSays(row({ doctor: 'Dr B', confirmed: true, problems: ['stay_code', 'stay_days'] })).words).toBe('1 to repair');
        expect(stayClaimSays(row({ doctor: 'Dr B', confirmed: true, problems: ['stay_days'] })).words).toBe('Look, then finish it');
        expect(stayClaimSays(row({ state: 'given', answer: 'less' })).words).toBe('Pays a part');
    });
    it('sorts them by what has to be done', () => {
        const rows = [row(), row({ state: 'given' }), row({ state: 'given', answer: 'less' }), row({ state: 'given', answer: 'paid' })];
        expect([stayClaimShown(rows, 'todo').length, stayClaimShown(rows, 'sent').length, stayClaimShown(rows, 'short').length, stayClaimShown(rows, 'all').length]).toEqual([1, 1, 1, 4]);
        expect(stayClaimHead(rows)).toEqual({ title: '1 claim of a stay is not sent yet', text: 'None of them is in a hurry.' });
        expect(stayClaimHead([row({ days: 3 }), row({ days: -2 })]).text).toBe('2 have 30 days or less.');
    });
    it('compares days, and never promises money', () => {
        expect(daysSay(time()).area).toBe('money');
        expect(daysSay(time({ until: '2027-01-02' })).words).toBe('The stay was 3 days longer than the yes.');
        expect(daysSay(time({ state: 'none', until: null })).words).toContain('No yes');
        for (const t of [time(), time({ until: null, state: 'open' }), time({ state: 'no' })]) expect(daysSay(t).words).not.toMatch(/pay/);
    });
    it('has no share where nothing was asked', () => expect([paidShare({ asked: 0, paid: 0 }), paidShare({ asked: 300, paid: 100 })]).toEqual([null, 33]));
});
