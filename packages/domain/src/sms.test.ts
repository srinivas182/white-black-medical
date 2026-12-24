import { describe, expect, it } from 'vitest';
import { fillBlanks, missingBlanks, smsCount } from './sms';

describe('own texts', () => {
    it('fills the blanks and leaves unknown ones', () => {
        expect(fillBlanks('{centre}: {day}, {what}', { centre: 'Sunrise', day: 'Mon 4 Jan' })).toBe('Sunrise: Mon 4 Jan, {what}');
        expect(missingBlanks('{centre}: come', ['centre', 'day', 'time'])).toEqual(['day', 'time']);
    });

    it('counts like the services do', () => {
        expect(smsCount('a'.repeat(160))).toBe(1);
        expect(smsCount('a'.repeat(161))).toBe(2);
        expect(smsCount('a'.repeat(307))).toBe(3);
        expect(smsCount('€'.repeat(80))).toBe(1);
        expect(smsCount('€'.repeat(81))).toBe(2);
        // ê is common in Afrikaans and not in the simple alphabet.
        expect(smsCount('ê'.repeat(70))).toBe(1);
        expect(smsCount(`ê${'a'.repeat(70)}`)).toBe(2);
    });
});
