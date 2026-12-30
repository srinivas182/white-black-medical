import { describe, expect, it } from 'vitest';
import { dangersShown, pointsShown, reviewHead, reviewWeights, seriousOpen, type Danger, type ReviewPoint } from './safety-review';

const p = (weight: ReviewPoint['weight'], state: ReviewPoint['state']) => ({ weight, state }) as ReviewPoint;
const d = (number: number, more: Partial<Danger> = {}): Danger => ({ number, danger: 'Wrong patient', answer: 'Band', state: 'Built, tested', open: false, tested: true, ...more });

describe('review of safety', () => {
    it('counts what is repaired until somebody else has looked', () => {
        expect(seriousOpen([p('serious', 'open'), p('serious', 'fixed'), p('serious', 'closed'), p('small', 'open')])).toBe(2);
        expect(reviewHead({ points: [p('serious', 'fixed')], reviewed: true }).good).toBe(false);
    });
    it('never says that it is good without somebody from outside', () => {
        expect(reviewHead({ points: [], reviewed: false })).toMatchObject({ title: 'Nobody from outside has looked yet', good: false });
        expect(reviewHead({ points: [p('small', 'open')], reviewed: true }).good).toBe(true);
    });
    it('finds a danger by its number and by words', () => {
        const all = [d(1), d(2, { danger: 'Wrong side', open: true, tested: false })];
        expect(dangersShown(all, 'all', '2').map((x) => x.number)).toEqual([2]);
        expect(dangersShown(all, 'all', 'PATIENT')).toHaveLength(1);
        expect([dangersShown(all, 'open', '').length, dangersShown(all, 'untested', '').length]).toEqual([1, 1]);
        expect(pointsShown([p('small', 'kept'), p('small', 'open')], 'kept')).toHaveLength(1);
    });
    it('says of each weight what it means', () => { for (const w of Object.values(reviewWeights)) expect(w.note.length).toBeGreaterThan(20); });
});
