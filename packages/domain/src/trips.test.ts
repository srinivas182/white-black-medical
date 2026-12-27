import { describe, expect, it } from 'vitest';
import { ageOn, cardWords, handoverOf, lineWords, mayForget, nextTime, spacedCode, taps, tripEnds, tripMeasures, tripView, valueWords, whoWords, type KeptTrip, type NewLine, type TripLine, type TripPage } from './trips';

const line = (key: string, kind: TripLine['kind'], body: Record<string, unknown>, at: string, gone = false): TripLine => ({ key, kind, body, at, clock: at.slice(11, 16), gone, late: false });
const page = (now: Partial<TripPage> = {}): TripPage => ({ id: 'i', number: 1, state: 'on', name: '', age: '', crew: 'Themba', own: true, started: '', toUs: false, due: null, ended: null, taken: null, key: 'k', who: { name: '', age: '', sex: 'unknown' }, mine: true, read: 1, centre: 'Sunrise', mayTake: false, filed: null, card: null, lines: [], ...now });
const kept = (now: Partial<KeptTrip> = {}): KeptTrip => ({ key: 'k', started: '2027-07-05T10:00:00Z', page: null, waiting: [], refused: [], ...now });
const draft = (key: string, kind: NewLine['kind'], body: Record<string, unknown>, at = '2027-07-05T10:05:00Z'): NewLine => ({ key, kind, body, at });

describe('the buttons', () => {
    it('have one word each, and medicine asks which one', () => {
        expect(new Set(taps.map((t) => t.key)).size).toBe(taps.length);
        expect(taps.filter((t) => t.ask).map((t) => t.key)).toEqual(['medicine']);
        expect(taps.every((t) => t.key.length <= 9 && t.title.length <= 24)).toBe(true);
        expect(taps.filter((t) => t.group === 'time').every((t) => t.key.length <= 8)).toBe(true);
        expect(Object.keys(tripEnds).every((k) => k.length <= 8)).toBe(true);
        expect(tripMeasures).toHaveLength(8);
    });
    it('offer the next time, also when one was forgotten', () => {
        expect(nextTime([])?.key).toBe('called');
        expect(nextTime([line('a', 'tap', { tap: 'there' }, '2027-07-05T10:00:00Z')])?.key).toBe('leave');
        expect(nextTime([line('a', 'tap', { tap: 'there' }, '2027-07-05T10:00:00Z', true)])?.key).toBe('called');
        expect(nextTime([line('a', 'tap', { tap: 'door' }, '2027-07-05T10:00:00Z')])).toBeNull();
    });
});

describe('the handover', () => {
    it('shows the newest value and the one before, and nothing that was taken back', () => {
        const h = handoverOf([
            line('a', 'values', { values: { systolic: 90, diastolic: 60, pulse: 120 } }, '2027-07-05T10:00:00Z'),
            line('b', 'values', { values: { systolic: 100, diastolic: 65, awake: 'voice' } }, '2027-07-05T10:10:00Z'),
            line('c', 'tap', { tap: 'oxygen', words: '' }, '2027-07-05T10:11:00Z'),
            line('d', 'tap', { tap: 'shock', words: '' }, '2027-07-05T10:12:00Z', true),
        ]);
        expect(h.measured).toEqual([{ title: 'Blood pressure', now: '100/65', clock: '10:10', before: '90/60' }, { title: 'Pulse', now: '120 a minute', clock: '10:00', before: null }, { title: 'Awake', now: 'Reacts to voice', clock: '10:10', before: null }]);
        expect(h.did.map((d) => d.text)).toEqual(['Gave oxygen']);
    });
    it('reads a line as words', () => {
        expect(lineWords({ kind: 'tap', body: { tap: 'medicine', words: 'Aspirin, 1 tablet, chewed' } })).toBe('Gave medicine: Aspirin, 1 tablet, chewed');
        expect(valueWords({ systolic: 120, diastolic: 80, oxygen: 97 })).toEqual(['Blood pressure 120/80 mmHg', 'Oxygen 97 %']);
    });
    it('says when the card names no allergy', () => {
        expect(cardWords({ allergies: [], medicines: ['A'], illnesses: [], more: '', contacts: [], name: '', birthDate: '', until: '' })).toContain('Allergies: nothing is written.');
    });
});

describe('without internet', () => {
    it('puts what waits beside what the server knows', () => {
        const t = kept({ page: page({ lines: [line('a', 'tap', { tap: 'there' }, '2027-07-05T10:01:00Z')] }), waiting: [draft('w', 'who', { name: '', age: '40', sex: 'male' }), draft('u', 'undo', { key: 'a' }), draft('a', 'tap', { tap: 'there' }), draft('b', 'tap', { tap: 'oxygen' }, '2027-07-05T10:00:30Z')] });
        const v = tripView(t);
        expect(v.lines.map((l) => [l.key, l.gone])).toEqual([['b', false], ['a', true]]);
        expect(whoWords(v.who)).toBe('Unknown man or boy, about 40');
        expect(v.state).toBe('on');
    });
    it('is handed over on the phone before the server knows it', () => {
        const t = kept({ waiting: [draft('h', 'handed', { name: 'Sister Dlamini', job: 'Nurse', place: 'City Hospital' })] });
        expect(tripView(t)).toMatchObject({ state: 'handed', takenBy: 'Sister Dlamini' });
        expect(mayForget(t)).toBe(false);
        expect(mayForget(kept({ page: page({ state: 'handed' }) }))).toBe(true);
        expect(mayForget(kept({ page: page({ state: 'handed' }), refused: [{ line: draft('x', 'words', { words: 'x' }), why: 'late' }] }))).toBe(false);
    });
});

it('counts whole years', () => { expect(ageOn('1974-03-22', new Date(2027, 2, 21))).toBe('52'); expect(ageOn('1974-03-22', new Date(2027, 2, 22))).toBe('53'); });
it('writes the number in blocks of four', () => { expect(spacedCode('123456789012')).toBe('1234 5678 9012'); });
