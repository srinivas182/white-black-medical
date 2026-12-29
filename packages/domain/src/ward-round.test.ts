import { describe, expect, it } from 'vitest';
import { callClock, callSays, isLate, lineSays, pickable, roundHead, type CallRow, type RoundRow, type WardSet } from './ward-round';

const row = (seen: boolean) => ({ seen: seen ? { by: 'Dr A', at: '09:00' } : null }) as RoundRow;
const call = (c: Partial<CallRow>) => ({ state: 'open', left: 5, minutes: 3, mine: false, doctor: { id: 'd', name: 'Dr A' }, ...c }) as CallRow;

describe('the round', () => {
    it('puts a ward that waits before everything else', () => {
        const rows = [row(true), row(false)];
        expect(roundHead({ rows, calls: [call({ mine: true })], me: 'd' }).title).toBe('A ward waits for you');
        expect(roundHead({ rows, calls: [call({}), call({ state: 'said' })], me: 'd' }).title).toBe('One call has no answer yet');
        expect(roundHead({ rows, calls: [call({ state: 'coming' })], me: 'd' })).toEqual({ title: 'One person was not seen yet', text: '1 of 2 were seen by a doctor today.' });
        expect(roundHead({ rows: [row(true)], calls: [], me: 'd' }).title).toBe('Everybody was seen today');
        expect(roundHead({ rows: [], calls: [], me: 'd' }).title).toBe('Nobody is here now');
    });
    it('is late only against a time of the hospital', () => {
        expect(isLate(call({ left: null, minutes: 300 }))).toBe(false);
        expect(isLate(call({ left: -1 }))).toBe(true);
        expect(isLate(call({ left: -1, state: 'coming' }))).toBe(false);
        expect([callClock(call({ left: 4 })), callClock(call({ left: -12 })), callClock(call({ left: null, minutes: 0 })), callClock(call({ left: null, minutes: 180 })), callClock(call({ state: 'said', minutes: 6 }))]).toEqual(['4 min left', '12 min over the time', 'Just now', 'Waits for 3 h', 'Answer after 6 min']);
    });
    it('says every step in words', () => {
        expect(callSays(call({ left: -1 })).words).toBe('Nobody has answered');
        expect(callSays(call({ state: 'coming' })).words).toBe('Dr A comes');
        expect(lineSays({ kind: 'pass', words: null, by: 'Dr A', to: 'Dr B', at: '' })).toBe('Dr A gave it to Dr B');
        expect(lineSays({ kind: 'late', words: 'Dr C', by: null, to: null, at: '' })).toContain('Dr C');
    });
    it('offers no test that is gone, and no line that is only to think of', () => {
        const line = (kind: string, gone = false) => ({ key: kind + gone, kind, gone, words: '', test: null, due: '', outside: false });
        expect(pickable({ lines: [line('test'), line('test', true), line('task'), line('think')] } as unknown as WardSet).map((l) => l.kind)).toEqual(['test', 'task']);
    });
});
