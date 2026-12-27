import { describe, expect, it } from 'vitest';
import data from '../inspect.json' with { type: 'json' };
import { daysWords, inspectionHead, lookedAt, subjectTitle, type InspectionBoard } from './inspect';

describe('inspectors', () => {
    it('offers only lists that exist, and names the law of each office', () => {
        for (const o of Object.values(data.offices.ZA)) {
            expect(o.law).toMatch(/Act, section \d+/);
            for (const s of o.shows) expect(Object.keys(data.subjects)).toContain(s);
        }
    });
    it('says first what is late', () => {
        const b = { may: { keep: true, see: true }, visits: [], numbers: { late: 1, open: 3 } } as unknown as InspectionBoard;
        expect(inspectionHead(b).title).toBe('1 finding is late');
        expect(inspectionHead({ ...b, numbers: { ...b.numbers, late: 0, open: 0 } }).title).toBe('Nothing is open');
    });
    it('uses plain words', () => {
        expect([daysWords(-1), daysWords(0), daysWords(1), daysWords(5)]).toEqual(['1 day late', 'Today', '1 day left', '5 days left']);
        expect([lookedAt({ what: 'file', file: 2 }), lookedAt({ what: 'licences', file: null }), subjectTitle('other')]).toEqual(['Read patient 2', 'Read: Licences and registrations', 'Something else']);
    });
});
