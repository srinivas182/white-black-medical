import { describe, expect, it } from 'vitest';
import { shortTime } from './bed-board';
import { jobGoes, jobsHead, jobTime, leaveHead, leaveLook, leaveOpen, leaveOrder, leavesSoon, trayCounts, trayStep, type JobRow, type LeaveRow, type TrayRow } from './hospital-jobs';

const job = (o: Partial<JobRow> = {}) => ({ state: 'open', mine: false, by: null, place: 'Ward A, bed 3', goal: 'X-ray', minutes: 12, first: false, later: false, at: null, ...o }) as JobRow;
const leave = (o: Partial<LeaveRow> = {}): LeaveRow => ({ id: '1', name: 'A', number: 1, place: 'Ward A, bed 1', ward: 'Ward A', may: null, waits: null, likely: null, paper: 'given', medicines: true, ride: { kind: 'family', words: null, at: null, by: 'T' }, jobs: [], holds: [], ...o });
const hold = { id: 'h', name: 'x', who: '', words: null, by: '', at: '', minutes: 1 };
const tray = (o: Partial<TrayRow> = {}) => ({ state: 'dish', same: [], late: false, tray: null, ...o }) as unknown as TrayRow;

describe('jobs', () => {
    it('says where it goes and who has it', () => {
        expect(jobGoes(job())).toBe('Ward A, bed 3 to X-ray');
        expect([jobTime(job()), jobTime(job({ state: 'taken', by: 'Pam' })), jobTime(job({ state: 'going', mine: true })), jobTime(job({ later: true, at: '2027-01-01 14:30' }))]).toEqual([`Waits ${shortTime(12)}`, 'Pam has it', 'You are on the way', 'Not before 14:30']);
        expect(jobsHead([job(), job({ first: true })], true)).toEqual({ title: '2 jobs wait', text: '1 of them cannot wait.' });
        expect(jobsHead([job({ mine: true, state: 'taken' }), job()], true).title).toBe('You have one job');
        expect(jobsHead([job({ later: true })], false).title).toBe('Nothing waits');
    });
});
describe('going home', () => {
    it('names only what is used here', () => {
        expect(leaveOpen(leave({ paper: null, medicines: null, ride: null }))).toEqual(['Nobody knows how this person comes home']);
        expect(leaveOpen(leave({ paper: 'none', medicines: false }))).toHaveLength(2);
    });
    it('never says that somebody can go before a doctor did', () => {
        expect(leaveLook(leave()).words).toBe('Prepared. A doctor says when');
        expect(leaveLook(leave({ may: 'x' })).words).toBe('Can go');
        expect(leaveLook(leave({ may: 'x', holds: [hold] })).area).toBe('store');
        expect(leaveHead([leave({ may: 'x', ride: null }), leave({ may: 'x' }), leave()])).toEqual({ title: '2 people may go', text: 'For 1 of them something is still open.' });
    });
    it('puts whoever waits longest on top, and knows tomorrow over the end of a month', () => {
        expect(leaveOrder([leave({ id: 'a' }), leave({ id: 'b', may: 'x', waits: 5 }), leave({ id: 'c', may: 'x', waits: 90 })]).map((r) => r.id)).toEqual(['c', 'b', 'a']);
        expect([leavesSoon(leave({ ride: null, likely: '2027-02-01' }), '2027-01-31'), leavesSoon(leave({ ride: null, likely: '2027-02-02' }), '2027-01-31')]).toEqual([true, false]);
    });
});
describe('trays', () => {
    it('stops at nothing by mouth, and asks when something does not fit', () => {
        expect([trayStep(tray()), trayStep(tray({ state: 'nothing' })), trayStep(tray({ same: ['egg'] })), trayStep(tray({ late: true })), trayStep(tray({ state: 'open' })), trayStep(tray({ state: 'no' })), trayStep(tray({ state: 'no', late: true }))]).toEqual(['bring', 'stop', 'ask', 'ask', 'ask', 'none', 'ask']);
        expect(trayCounts([tray(), tray({ state: 'nothing' }), tray({ tray: { kind: 'brought', why: null, by: '', at: '' } })])).toEqual({ open: 1, brought: 1, left: 0, stop: 1 });
    });
});
