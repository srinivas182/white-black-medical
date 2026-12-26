import { describe, expect, it } from 'vitest';
import data from '../start.json' with { type: 'json' };
import { columnsLack, guideSteps } from './start';

describe('old list of patients', () => {
    it('asks for a name and a birth date or ID', () => {
        expect(columnsLack(['first_name', 'birth_date'])).toContain('last name');
        expect(columnsLack(['full_name', 'phone'])).toContain('birth date');
        expect(columnsLack(['full_name', 'id_number', null])).toBeNull();
        expect(columnsLack(['first_name', 'last_name', 'birth_date', 'phone', 'phone'])).toContain('Two columns');
    });
    it('knows each heading only once', () => {
        const all = Object.values(data.import.fields).flatMap((f) => f.names);
        expect(new Set(all).size).toBe(all.length);
    });
});

it('lets nobody skip what a visit needs', () => expect(guideSteps.filter((s) => s.skip).map((s) => s.key)).toEqual(['messages', 'practice']));
