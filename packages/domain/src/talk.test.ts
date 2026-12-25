import { describe, expect, it } from 'vitest';
import { advicePromises, endsFor, personWords, tookWords } from './talk';

describe('ask another doctor', () => {
    it('says how long it took', () => expect([null, 0.2, 1, 5.4, 72].map(tookWords)).toEqual(['None yet', '12 min', '1 hour', '5 hours', '3 days']));
    it('shows no name when there is none', () => expect([personWords({ age: '51 years', sex: 'male' }), personWords({ name: 'Sipho Khumalo', age: '51 years', sex: 'male' })]).toEqual(['51 years, male', 'Sipho Khumalo, 51 years, male']));
    it('offers only an end that fits', () => { expect(endsFor(false)).toEqual(['none']); expect(endsFor(true)).not.toContain('none'); });
    it('says who stays responsible', () => expect(advicePromises.map((p) => p.text).join(' ')).toContain('stays responsible'));
});
