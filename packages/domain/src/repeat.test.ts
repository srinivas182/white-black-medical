import { describe, expect, it } from 'vitest';
import { answerArea, myOrder, parcelArea, repeatHead, spoken, tooEarly, type AskRow, type RepeatBoard } from './repeat';

const ask = (more: Partial<AskRow> = {}): AskRow => ({ id: 'a', patient: 'Zanele Dube', patientId: 'p', script: 's', number: 4, day: '2027-01-05', names: ['Exampril'], words: null, state: 'open', answer: null, newId: null, at: '2027-05-01 10:00', until: '2027-05-04 10:00', late: false, ...more });
const board = (more: Partial<RepeatBoard> = {}): RepeatBoard => ({ may: { write: true, come: true }, answerDays: 2, asks: [], answered: [], parcels: [], empty: [], numbers: { open: 0, asked: 0, answered: null, ready: null, handed: 0, parcels: 0, late: 0 }, months: { labels: [], a: [], b: [] }, ends: [], ...more });

describe('repeats', () => {
    it('shows first who may have nothing left', () => {
        const numbers = { ...board().numbers, late: 2 };
        expect(repeatHead(board({ asks: [ask(), ask({ late: true })], numbers })).title).toBe('One patient waits too long');
        expect(repeatHead(board({ asks: [ask(), ask()], numbers })).title).toBe('2 patients wait for an answer');
        expect(repeatHead(board({ numbers })).title).toBe('2 parcels were not handed over');
        expect(repeatHead(board({ empty: [{ script: 's', number: 1, patient: 'A', patientId: 'p', phone: '', due: '2027-05-01', days: 3 }] })).title).toBe('One patient has not collected the next one');
        expect(repeatHead(board()).title).toBe('Nobody waits');
    });
    it('says a code in two parts', () => expect(spoken('482913')).toBe('482 913'));
    it('gives late things the colour that stands out', () => {
        expect(parcelArea({ state: 'ready' })).toBe('centres');
        expect(parcelArea({ state: 'ready', late: true })).toBe('support');
        expect(answerArea({ state: 'yes' })).toBe('money');
        expect(answerArea({ state: 'open', late: true })).toBe('support');
    });
    it('knows only the day that the doctor wrote', () => {
        expect(tooEarly(null, '2027-05-01')).toBe(false);
        expect(tooEarly('2027-05-02', '2027-05-01')).toBe(true);
        expect(tooEarly('2027-05-01', '2027-05-01')).toBe(false);
    });
    it('puts what stands at the door on top for the patient', () => {
        const one = (more: object) => ({ code: '', link: 'l', repeat: null, asked: null, parcel: null, ...more }) as Parameters<typeof myOrder>[0];
        const parcel = (state: string) => ({ state }) as never;
        const all = [one({}), one({ repeat: [{ can: 'ask', due: null }] }), one({ code: 'x' }), one({ asked: { state: 'open' } }), one({ parcel: parcel('ready'), code: 'x' }), one({ parcel: parcel('sent') })];
        expect(all.map(myOrder)).toEqual([8, 7, 6, 4, 2, 0]);
    });
});
