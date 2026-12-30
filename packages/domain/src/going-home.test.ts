import { describe, expect, it } from 'vitest';
import { dial, homeAloud, homeHead, homeLook, homeOrder, longSentences, topicKeys, type HomeRow } from './going-home';

const row = (more: Partial<HomeRow> = {}): HomeRow => ({ id: 'a', name: 'A', number: 1, place: 'Bed 1', inside: true, may: true, likely: null, gone: null, draft: false, paper: true, inApp: true, signed: true, right: 3, again: 0, waits: 0, asks: 0, given: true, read: null, medicines: true, ...more });

describe('going home', () => {
    it('says the next step, and a question comes before everything', () => {
        expect(topicKeys).toHaveLength(3);
        expect(homeLook(row()).words).toBe('Ready');
        expect(homeLook(row({ given: false })).words).toBe('Give the paper');
        expect(homeLook(row({ given: false, read: 'English' })).words).toBe('Ready');
        expect(homeLook(row({ right: 2 })).words).toBe('2 of 3 said back');
        expect(homeLook(row({ right: 1, waits: 1 })).words).toBe('Said back, listen to it');
        expect(homeLook(row({ right: 1, waits: 1, again: 1 })).words).toBe('Explain it once more');
        expect(homeLook(row({ signed: false, draft: true })).words).toBe('A doctor has to sign');
        expect(homeLook(row({ signed: false })).words).toBe('Nothing is written');
        expect(homeLook(row({ signed: false, asks: 2 })).words).toBe('2 questions wait');
    });
    it('puts questions first, then who may go, then who went without a paper', () => {
        const rows = [row({ id: 'ready' }), row({ id: 'without', inside: false, may: false, gone: '2027-01-01', signed: false }), row({ id: 'may', signed: false }), row({ id: 'asks', inside: false, asks: 1 }), row({ id: 'soon', may: false, signed: false })];
        expect(homeOrder(rows).map((r) => r.id)).toEqual(['asks', 'may', 'without', 'ready', 'soon']);
        expect(homeHead(rows).state).toBe('bad');
        expect(homeHead(rows.slice(1, 3)).title).toBe('One person may go and is not ready');
        expect(homeHead([rows[1]!]).title).toBe('One person went home without a paper');
        expect(homeHead([row()]).title).toBe('All is ready');
        expect(homeHead([]).title).toBe('Nobody goes home soon');
    });
    it('finds long sentences and never short ones', () => {
        expect(longSentences('Walk each day. Rest when you are tired.')).toEqual([]);
        expect(longSentences(`Rest. ${'word '.repeat(16).trim()}.`)).toEqual([{ words: `${'word '.repeat(16).trim()}.`, count: 16 }]);
        expect(longSentences(`${'a '.repeat(10)}\n${'b '.repeat(10)}`)).toEqual([]);
    });
    it('reads the signs aloud first, and calls clean numbers', () => {
        expect(homeAloud([{ key: 'a', kind: 'home', words: 'x' }, { key: 'b', kind: 'now', words: 'y' }], { 'title.home': 'At home', 'title.now': 'At once if', a: 'Walk', b: 'You faint.' })).toBe('At once if. You faint. At home. Walk.');
        expect(dial('011 555-0100')).toBe('tel:0115550100');
    });
});
