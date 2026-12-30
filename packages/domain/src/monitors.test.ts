import { describe, expect, it } from 'vitest';
import { clockTicks, driftWords, gapMinutes, minutesFrom, monitorSettings, newest, numbersHead, numberTable, shownTime, signKeys, signs, spanWords, type MonitorWith, type SignLine } from './monitors';

const link = (more: Partial<MonitorWith> = {}): MonitorWith => ({ id: '1', monitor: 'Monitor 1', place: 'A', since: '2027-09-09 09:00', by: 'Z', till: null, ended: null, wrong: false, sure: true, compared: null, state: 'on', drift: 0, quiet: 0, last: null, missing: [], ...more });
const line = (points: SignLine['points'], key: SignLine['key'] = 'pulse'): SignLine => ({ key, title: signs[key].title, unit: signs[key].units[0]!, points });

describe('numbers from monitors', () => {
    it('says first what somebody has to do', () => {
        const say = (links: MonitorWith[], open = true) => numbersHead({ links, open, signs: [] }).state;
        expect([say([]), say([], false), say([link()]), say([link({ sure: false })]), say([link({ quiet: gapMinutes, sure: false })]), say([link({ missing: ['Pulse'] })]), say([link({ till: 'x', quiet: null })])]).toEqual(['none', 'over', 'on', 'compare', 'quiet', 'missing', 'none']);
        expect(numbersHead({ links: [link({ quiet: 4 }), link({ quiet: 9 })], open: true, signs: [] }).title).toBe('Nothing has come for 9 minutes');
    });
    it('never shows an old number as if it was now', () => {
        const at = '2027-09-09 10:00';
        expect(newest({ at, signs: [line([['2027-09-09 09:58', 70, 'monitor', false], ['2027-09-09 09:59', 30, 'monitor', true]])] })[0]).toMatchObject({ value: 70, ago: 2 });
        expect(newest({ at, signs: [line([['2027-09-09 09:50', 70, 'monitor', false]])] })[0]).toMatchObject({ value: null, ago: 10 });
        expect(newest({ at, signs: [line([['2027-09-09 09:50', 120, 'monitor', false]], 'upper')] })[0]?.value).toBe(120);
        expect(newest({ at, signs: [line([['2027-09-09 09:59', 70, 'monitor', true]])] })).toEqual([]);
    });
    it('counts over midnight', () => {
        expect(minutesFrom('2027-09-09 23:50', '2027-09-10 00:20')).toBe(30);
        expect(shownTime({ at: '2027-09-10 00:30', signs: [], links: [link({ since: '2027-09-09 23:20' }), link({ since: '2027-09-09 10:00', wrong: true })] })).toEqual({ from: '2027-09-09 23:20', minutes: 70 });
        expect(clockTicks('2027-09-09 23:20', 70, 5)).toEqual([{ at: 10, words: '23:30' }, { at: 25, words: '23:45' }, { at: 40, words: '00:00' }, { at: 55, words: '00:15' }, { at: 70, words: '00:30' }]);
    });
    it('puts one minute on one line, and leaves empty what did not come', () => {
        const rows = numberTable([line([['a1', 1, 'monitor', false], ['a2', 2, 'monitor', false]]), line([['a2', 9, 'monitor', false], ['a2', 8, 'typed', false]], 'oxygen')]);
        expect(rows.map((r) => [r.at, r.cells.map((c) => c.map((p) => p[1]))])).toEqual([['a2', [[2], [9, 8]]], ['a1', [[1], []]]]);
    });
    it('speaks plainly', () => {
        expect([spanWords(0), spanWords(1), spanWords(119), spanWords(125), spanWords(120)]).toEqual(['less than a minute', '1 minute', '119 minutes', '2 hours 5 min', '2 hours']);
        expect([driftWords(130), driftWords(-3600)]).toEqual(['2 minutes behind', '60 minutes ahead']);
        expect(JSON.parse(monitorSettings('https://x', 'p', 'k', 60))).toEqual({ address: 'https://x/api/monitors/p/say', key: 'k', every: 60 });
        expect(signKeys).toHaveLength(8);
    });
});
