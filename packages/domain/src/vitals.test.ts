import { describe, expect, it } from 'vitest';
import { farOutside, newest, shownValues, trendFrom, trendOf, type VitalSet } from './vitals';

const set = (id: string, at: string, values: VitalSet['values'], more: Partial<VitalSet> = {}): VitalSet => ({ id, at, values, by: 'Nurse', note: null, points: {}, why: null, corrects: null, old: false, gone: false, ...more });

describe('vitals', () => {
    it('shows blood pressure as one, with units', () => {
        expect(shownValues({ systolic: 142, diastolic: 88, temperature: 36.8, oxygen: 98, pain: 0, awake: 'alert' }, { systolic: 2 }).map((s) => [s.text, s.points])).toEqual([['142/88 mmHg', 2], ['36,8 °C', 0], ['98%', 0], ['0 of 10', 0], ['Awake', 0]]);
    });

    it('leaves crossed-out lines out of the newest value and the trend', () => {
        const sets = [set('c', '2027-01-05 09:00', { pulse: 80 }, { corrects: 'b' }), set('b', '2027-01-05 09:00', { pulse: 180 }, { old: true }), set('a', '2027-01-01 08:00', { pulse: 70 })];
        expect(newest(sets, 'pulse')).toMatchObject({ value: 80, set: { id: 'c' } });
        expect(newest(sets, 'weight')).toBeNull();
        expect(trendOf(sets, ['pulse'])).toEqual({ labels: ['1 Jan', '5 Jan'], lines: [[70, 80]] });
    });

    it('names what was far outside, only of the newest day', () => {
        const old = set('a', '2027-01-01 08:00', { pulse: 140 }, { points: { pulse: 3 } });
        expect(farOutside([old])).toBe('Pulse 140 a minute');
        // Only the temperature was measured after it: the pulse is not forgotten.
        expect(farOutside([set('c', '2027-01-01 08:10', { temperature: 37 }), old])).toBe('Pulse 140 a minute');
        expect(farOutside([set('d', '2027-01-01 08:20', { pulse: 84 }), old])).toBeNull();
        expect(farOutside([set('b', '2027-01-02 08:00', { pulse: 80 }), old])).toBeNull();
    });

    it('gives two of one day different names', () => {
        const { labels } = trendOf([set('b', '2027-01-05 11:00', { pulse: 80 }), set('a', '2027-01-05 09:00', { pulse: 70 })], ['pulse']);
        expect(labels).toEqual(['5 Jan 09:00', '5 Jan 11:00']);
        expect(trendFrom([[36.6, 38.2]])).toBe(35);
        expect(trendFrom([[158, 136], [96, 84]])).toBe(60);
    });
});
