import { describe, expect, it } from 'vitest';
import { byKind, employerSays, listLooks, mineSays, paperSays } from './employers';

describe('employers', () => {
    it('counts the people of a list, and names the lines without work', () => {
        expect(listLooks('Sipho Dube; 101; Driver; 0821234567\n\nAnna Smit;102\r\nLee\t\tCook')).toEqual({ people: 3, without: [2] });
        expect(listLooks('  ')).toEqual({ people: 0, without: [] });
    });
    it('says when a paper has to be looked at again', () => {
        expect(paperSays({ kind: 'fit', until: null }, '2027-05-01').words).toBe('Fit for this work');
        expect(paperSays({ kind: 'fit', until: '2027-05-11' }, '2027-05-01').words).toBe('Look again in 10 days');
        expect(paperSays({ kind: 'unfit', until: '2027-05-02' }, '2027-05-01').words).toBe('Not fit until a day');
        expect(paperSays({ kind: 'unfit', until: '2027-04-30' }, '2027-05-01').words).toBe('Its day has passed');
    });
    it('does not count a paper whose day has passed', () => {
        expect(byKind([{ kind: 'fit', until: null }, { kind: 'fit', until: '2027-04-30' }, { kind: 'limits', until: '2027-05-01' }], '2027-05-01')).toEqual([{ name: 'Fit for this work', value: 1 }, { name: 'Fit, with limits', value: 1 }]);
    });
    it('tells the worker one next step', () => {
        const p = { yes: null, old: false, open: true, before: false };
        expect(mineSays(p).words).toBe('Read it, then decide');
        expect(mineSays({ ...p, yes: { at: '', way: 'app' } }).words).toBe('Your employer can see it');
        expect(mineSays({ ...p, before: true }).words).toBe('You stopped it');
        expect(mineSays({ ...p, old: true }).words).toBe('There is a newer one');
        expect(mineSays({ ...p, open: false, yes: { at: '', way: 'app' } }).words).toBe('Closed for your employer');
    });
    it('warns before the agreement ends', () => {
        expect(employerSays({ state: 'on', left: 1 }).words).toBe('Ends in 1 day');
        expect(employerSays({ state: 'on', left: 90 }).words).toBe('Open');
    });
});
