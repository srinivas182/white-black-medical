import { describe, expect, it } from 'vitest';
import start from '../start.json' with { type: 'json' };
import { ago, long, planned, topics } from './training';

describe('training', () => {
    it('counts the time of the topics, with a break after two hours', () => {
        expect(planned([])).toBe(0);
        expect(planned(['safe'])).toBe(30);
        expect(planned(['desk', 'nurse'])).toBe(105);
        expect(planned(['desk', 'nurse', 'doctor'])).toBe(180);
        expect(planned(topics.map((t) => t.key))).toBeLessThanOrEqual(480);
    });
    it('says time in words', () => {
        expect([long(45), long(60), long(95), long(0)]).toEqual(['45 min', '1 h', '1 h 35 min', '0 min']);
        expect([ago(0), ago(1), ago(47), ago(72)]).toEqual(['under an hour', '1 hour', '47 hours', '3 days']);
    });
    it('has something to show and something to try in each topic', () => {
        expect(topics.every((t) => t.show.length > 1 && t.try.length > 0)).toBe(true);
        expect(start.practice.tasks.length).toBeGreaterThan(5);
    });
});
