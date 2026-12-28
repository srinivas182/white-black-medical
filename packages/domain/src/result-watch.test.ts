import { describe, expect, it } from 'vitest';
import updates from '../updates.json' with { type: 'json' };
import { functionState, needs, toImprove, watchHead, watchRules, type FunctionRow, type LookRow, type WatchPage } from './result-watch';
import { isBetter, rate } from './test-words';

const look = (verdict: LookRow['verdict'], title = 'A'): LookRow => ({ key: 'call', title, about: '', verdict, value: null, of: null, limit: null, source: '', by: '', on: null });
const fn = (more: Partial<FunctionRow>): FunctionRow => ({ key: 'x', title: '', state: 'running', percent: 0, next: 10, has: 0, of: 9, ready: 0, stops: null, law: '', why: [], ...more });
const page = (more: Partial<WatchPage>): WatchPage => ({ counted: '2027-01-01 05:00', looks: [look('good')], functions: [], held: [], heldMore: 0, weeks: { labels: [], shown: [], opened: [], asked: [], stuck: [], waits: [], hidden: 0 }, texts: [], leastCentres: 5, enough: 100, days: 14, maySet: true, mayUpdate: true, ...more });

describe('results for everyone', () => {
    it('says the worst thing first', () => {
        expect(watchHead(page({ counted: null })).title).toBe('Nothing was counted yet');
        expect(watchHead(page({ looks: [look('none'), look('bad', 'Too late')] })).title).toBe('Too late');
        expect(watchHead(page({ looks: [look('none')] })).title).toBe('1 limit is not decided');
        expect(watchHead(page({ functions: [fn({}), fn({ stops: 'x' })] })).title).toBe('1 function can go to more centres');
        expect(watchHead(page({ functions: [fn({ state: 'done' })] })).title).toBe('Every centre has all of it');
    });
    it('compares only with enough readers, and never calls chance a difference', () => {
        expect(isBetter({ opened: 20, stuck: 0 }, { opened: 900, stuck: 90 }, 100)).toBe('few');
        expect(isBetter({ opened: 400, stuck: 8 }, { opened: 400, stuck: 60 }, 100)).toBe('better');
        expect(isBetter({ opened: 400, stuck: 60 }, { opened: 400, stuck: 8 }, 100)).toBe('worse');
        expect(isBetter({ opened: 120, stuck: 6 }, { opened: 120, stuck: 8 }, 100)).toBe('same');
        expect(isBetter({ opened: 100, stuck: 0 }, { opened: 100, stuck: 0 }, 100)).toBe('same');
        expect(rate({ opened: 300, stuck: 10 })).toBe(3.3);
        expect(rate({ opened: 0, stuck: 0 })).toBe(0);
    });
    it('puts texts first that fail most', () => {
        const t = (key: string, opened: number, stuck: number) => ({ key, title: key, opened, asked: 0, stuck });
        expect(toImprove([t('a', 200, 4), t('b', 200, 20), t('c', 10, 9), t('d', 500, 0)], 100).map((x) => x.key)).toEqual(['b', 'a']);
    });
    it('holds no limit of ours, and only functions that exist', () => {
        expect(JSON.stringify(watchRules.numbers)).not.toContain('limit');
        const known = updates.updates.map((u) => u.key);
        expect(watchRules.keys.every((k) => known.includes(k))).toBe(true);
        expect([...Object.values(watchRules.numbers), ...Object.values(needs)].flatMap((n) => n.for).every((k) => watchRules.keys.includes(k))).toBe(true);
    });
    it('names where a function stands', () => {
        expect([fn({}), fn({ percent: 50 }), fn({ state: 'paused' }), fn({ state: 'ready' })].map((f) => functionState(f).words)).toEqual(['First centres', '50% of centres', 'Paused', 'Not started']);
    });
});
