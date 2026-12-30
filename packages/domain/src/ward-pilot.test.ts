import { describe, expect, it } from 'vitest';
import { filled, itemTitle, itemValue, pilotHead, sameShare, talkClock, type PilotBoard, type PilotHead } from './ward-pilot';

const pilot: PilotHead = { id: 'p', ward: 'Ward A', system: 'OldCare', from: '2027-01-01', to: '2027-01-14', day: 3, days: 14, begun: 'x', stopped: null, paused: false, least: 10, minutes: 15, words: '', by: '', doctor: 'A', nurse: 'B' };
const counts = { charts: 0, lines: 0, same: 0, open: 0, care: 0, tasks: 0 };
const board = (more: object = {}) => ({ pilot, ready: [], counts, talk: {} as PilotBoard['talk'], missing: ['days'] as PilotBoard['missing'], signs: [], ...more });
const sign = (kind: 'doctor' | 'nurse', old = false) => ({ kind, name: 'x', words: '', at: '', charts: 1, old });

describe('a ward beside its old system', () => {
    it('shows what matters most first', () => {
        expect(pilotHead(board({ pilot: null })).title).toBe('One ward first, beside the old system');
        expect(pilotHead(board({ pilot: { ...pilot, begun: null }, ready: [{ key: 'a', words: 'x', done: null }] })).title).toBe('One thing is not ready');
        expect(pilotHead(board({ pilot: { ...pilot, paused: true }, counts: { ...counts, care: 2 } })).title).toBe('It is paused');
        expect(pilotHead(board({ counts: { ...counts, care: 2 }, talk: null })).title).toBe('2 differences could have harmed');
        expect(pilotHead(board({ talk: null })).title).toBe('Today nobody has talked yet');
        expect(pilotHead(board()).title).toBe('Day 3 of 14');
        expect(pilotHead(board({ missing: [] })).title).toBe('The two leads can look at it');
    });
    it('needs both signatures, and an old one does not count', () => {
        expect(pilotHead(board({ missing: [], signs: [sign('doctor'), sign('nurse')] })).title).toBe('Both leads have signed');
        expect(pilotHead(board({ missing: [], signs: [sign('doctor'), sign('nurse', true)] })).title).toBe('The two leads can look at it');
    });
    it('never calls a ward safe', () => {
        for (const m of [{}, { missing: [] }, { missing: [], signs: [sign('doctor'), sign('nurse')] }, { pilot: null }]) { const h = pilotHead(board(m)); expect(`${h.title} ${h.text}`.toLowerCase()).not.toContain('safe'); }
    });
    it('never rounds up', () => expect([sameShare(0, 0), sameShare(996, 1000), sameShare(5, 5)]).toEqual(['None yet', '99%', '100%']));
    it('says one thing of a chart in words', () => {
        expect(itemTitle({ kind: 'pulse', words: '' })).toBe('Pulse');
        expect(itemValue('temperature', '37.4')).toBe('37,4 °C');
        expect(itemTitle({ kind: 'given', words: 'Trialin 5 mg' })).toBe('Trialin 5 mg');
    });
    it('leaves out empty lines, and counts the minutes of a talk', () => {
        expect(filled([{ id: '1', kind: 'pulse', words: '', value: '', at: '' }, { id: '2', kind: 'pulse', words: '', value: '80', at: '' }])).toHaveLength(1);
        expect(talkClock(299)).toEqual({ text: '04:59', over: false });
        expect(talkClock(300).over).toBe(true);
    });
});
