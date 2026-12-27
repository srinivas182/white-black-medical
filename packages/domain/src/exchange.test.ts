import { describe, expect, it } from 'vitest';
import { exchangeRules, firstTicks, inOrder, kinds, kindWords, steps, systemSays, whyOf, whyWords, type SystemForMe } from './exchange';

describe('data exchange', () => {
    it('never ticks by itself what tells more than it seems', () => {
        expect(firstTicks(kinds)).toEqual(['measured', 'results', 'allergies']);
        expect(firstTicks(['medicines'])).toEqual([]);
    });
    it('has words for each kind and each no', () => {
        expect(Object.keys(kindWords)).toEqual(kinds);
        for (const w of Object.values(whyWords)) expect(w.todo.length).toBeGreaterThan(10);
        expect(whyOf('something new').title).toBe('No answer');
    });
    it('says when a system ends', () => {
        expect([systemSays({ state: 'on', days: 90 }).words, systemSays({ state: 'on', days: 9 }).words, systemSays({ state: 'on', days: 1 }).words, systemSays({ state: 'on', days: 0 }).words, systemSays({ state: 'stopped', days: 9 }).words]).toEqual(['Can read', 'Ends in 9 days', 'Ends in 1 day', 'Ends today', 'Stopped']);
    });
    it('shows first who can read now', () => {
        const s = (id: string, yes: boolean, state: SystemForMe['state']): SystemForMe => ({ id, name: id, company: '', why: '', offers: [], until: '', state, yes: yes ? { kinds: [], way: 'app', at: '' } : null, before: false, reads: [] });
        expect(inOrder([s('over', false, 'stopped'), s('asks', false, 'on'), s('open', true, 'on')]).map((x) => x.id)).toEqual(['open', 'asks', 'over']);
    });
    it('keeps the key out of the example, and the words short', () => {
        expect(steps('https://x', 'bwm-1')[0]).toContain('YOUR_KEY');
        expect(exchangeRules.tokenMinutes).toBeLessThanOrEqual(5);
    });
});
