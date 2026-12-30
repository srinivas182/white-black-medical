import { describe, expect, it } from 'vitest';
import { cellHero, flows, flowSays, packNew, placeName, type CountryCellPage, type PlaceLine } from './country-cell';

const line = (answer: string): PlaceLine => ({ id: 'a', answer, words: 'w', source: 's', by: 'B', checked: 'C', mine: false });
const page: CountryCellPage = { code: 'XT', title: 'Testland', test: true, own: true, here: 'xt-1', checked: 0, points: 26, steps: [{ key: 'program', title: 'The country is in the program', next: 'Bring it in', todo: 'x', done: true, words: '' }, { key: 'kit', title: 'Every point is checked', next: 'Check every point', todo: 'Send the papers', done: false, words: '0 of 26' }], rule: { now: null, waits: null }, flows: [], cells: [], pack: null, last: null, others: [] };

describe('a country and its cell', () => {
    it('names places in words', () => {
        expect([placeName('ZA'), placeName('many'), placeName('none')]).toEqual(['South Africa', 'Several countries', 'Not used']);
        expect(Object.keys(flows).length).toBeGreaterThan(10);
        expect(flowSays.against[0]).toBe('Against the rule');
    });
    it('says one thing at a time, and what is against the rule first', () => {
        expect(cellHero(page)).toEqual({ title: 'Check every point', text: 'Send the papers' });
        const pack = { id: 'p', cell: 'za-1', by: 'A', mine: false, kinds: [{ key: 'days', title: 'Free days', rows: [{ title: 'a', more: '', state: 'new' as const }, { title: 'b', more: '', state: 'same' as const }] }] };
        expect(packNew(pack.kinds)).toBe(1);
        expect(cellHero({ ...page, pack }).title).toBe('Compare what cell za-1 knows');
        expect(cellHero({ ...page, pack: { ...pack, mine: true } }).title).toBe('Check every point');
        const flow = { key: 'backup', state: 'against' as const, now: line('US'), waits: null };
        expect(cellHero({ ...page, pack, rule: { now: line('stay'), waits: null }, flows: [flow] })).toMatchObject({ title: 'Backups: against the rule' });
        expect(cellHero({ ...page, flows: [{ ...flow, now: line('none') }] }).text).toContain('switched on');
        expect(cellHero({ ...page, steps: [] }).title).toBe('Everything is ready');
    });
});
