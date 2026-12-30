import { describe, expect, it } from 'vitest';
import { careFirst, careHead, careNeeds, dutyWords, emptyHours, emptyMinutes, emptyWords, waitWords, type CareRow } from './hospital-care';

const row = (r: Partial<CareRow> = {}): CareRow => ({ id: 'a', name: 'Hillside', careId: 'p', care: 'Naledi', wards: { live: 1, of: 4, next: null, stale: false }, open: 0, urgent: 0, waits: null, alarm: false, serious: 0, calls: 0, talked: '2027-10-01', next: '2027-10-08', ours: 0, theirs: 0, late: 0, ...r });
const time = (day: number, from: number, until: number) => ({ id: `${day}${from}`, day, from, until, who: 'Naledi' });
const today = '2027-10-04';

describe('hospitals in their first weeks', () => {
    it('says what we have to do, the most pressing first', () => {
        expect(careNeeds(row(), today)).toEqual([]);
        expect(careNeeds(row({ alarm: true, care: null, late: 2 }), today)).toEqual(['It calls for help now', 'Nobody of us cares for it', 'We are late with 2 promises']);
        expect(careNeeds(row({ next: '2027-10-03' }), today)).toEqual(['The talk is due']);
        expect(careNeeds(row({ next: today }), today)).toEqual(['Talk today']);
        expect(careNeeds(row({ next: null }), today)).toEqual(['No next talk']);
        expect(careNeeds(row({ talked: null, next: null }), today)).toEqual(['Nobody has talked with it']);
        // Talked today, and the next talk is today as well: not twice.
        expect(careNeeds(row({ talked: today, next: today }), today)).toEqual([]);
        expect(careNeeds(row({ wards: { live: 1, of: 2, next: null, stale: true } }), today)).toEqual(['Its wards were not counted']);
    });
    it('puts a call on top, and the others by name', () => {
        const rows = [row({ id: '1', name: 'Zola' }), row({ id: '2', name: 'Acacia' }), row({ id: '3', name: 'Yarrow', urgent: 1 }), row({ id: '4', name: 'Vlei', alarm: true })];
        expect(careFirst(rows, today).map((r) => r.id)).toEqual(['4', '3', '2', '1']);
        expect(careHead(rows, today)).toBe('A hospital calls for help');
        expect(careHead([row()], today)).toBe('No hospital waits for us');
        expect(careHead([], today)).toBe('No hospital has begun yet');
    });
    it('shows the hours in which nobody is there', () => {
        const times = [time(1, 480, 1020), time(1, 960, 1440), time(2, 0, 420)];
        expect(emptyHours(times, 1)).toEqual([{ from: 0, until: 480 }]);
        expect(emptyWords(emptyHours(times, 1))).toBe('Nobody 00:00 to 08:00');
        expect(emptyWords(emptyHours(times, 2))).toBe('Nobody 07:00 to 24:00');
        expect(emptyWords(emptyHours(times, 3))).toBe('Nobody, all day and night');
        expect(emptyWords(emptyHours([time(4, 0, 1440)], 4))).toBe('Somebody is there all day and night');
        expect(emptyMinutes([1, 2, 3, 4, 5, 6, 7].map((d) => time(d, 0, 1440)))).toBe(0);
    });
    it('says where an urgent call goes', () => {
        expect(dutyWords({ first: null, second: null })).toContain('all super admins');
        expect(dutyWords({ first: 'Naledi', second: 'Sipho' })).toBe('An urgent call goes to Naledi, then Sipho, day and night.');
        expect(waitWords({ open: 2, waits: 125 })).toBe('2, waits 2 h');
        expect(waitWords({ open: 0, waits: null })).toBe('None');
    });
});
