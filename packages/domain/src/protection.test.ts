import { describe, expect, it } from 'vitest';
import rules from '../protection.json' with { type: 'json' };
import { protectionHead } from './protection';

const page = (n: Partial<{ checksOpen: number; stepsOpen: number; drillsDue: number }>, late = 0) => ({ numbers: { checksOpen: 0, stepsOpen: 0, drillsDue: 0, leaving: 0, erased: 0, ...n }, breaches: late ? [{ late } as never] : [] });
describe('protection', () => {
    it('says the worst thing first', () => {
        expect(protectionHead(page({ checksOpen: 2, stepsOpen: 3, drillsDue: 1 }, 1)).title).toBe('1 step of a breach is late');
        expect(protectionHead(page({ checksOpen: 2, stepsOpen: 3 })).title).toBe('A breach is open');
        expect(protectionHead(page({ checksOpen: 1, drillsDue: 1 })).title).toBe('1 setting of this server is not safe yet');
        expect(protectionHead(page({ drillsDue: 2 })).title).toBe('2 practices to do');
        expect(protectionHead(page({})).good).toBe(true);
    });
    it('has the duties of the law for both kinds of data', () => {
        const of = (w: string) => rules.steps.filter((s) => s.for.includes(w)).map((s) => s.key);
        expect(of('centres')).toEqual(['stop', 'who', 'centres', 'better']);
        expect(of('own')).toEqual(['stop', 'who', 'regulator', 'people', 'better']);
        expect(rules.steps.filter((s) => s.key !== 'better').every((s) => s.hours <= 72)).toBe(true);
    });
});
