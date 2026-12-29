import { describe, expect, it } from 'vitest';
import { daysInWords, newsKinds, newsText, newsTopics, shownNewsCode, visitsOn, type NewsKind } from './family-news';

describe('news for the family', () => {
    it('has a sentence for each kind, and each belongs to a yes', () => {
        for (const kind of Object.keys(newsKinds) as NewsKind[]) {
            expect(newsTopics).toContain(newsKinds[kind].topic);
            expect(newsText({ kind, words: 'Slept well' }, 'Nomvula').length).toBeGreaterThan(5);
        }
        expect(newsText({ kind: 'word', words: 'Slept well' }, 'Nomvula')).toBe('Slept well');
    });
    it('says days in words', () => expect([[1, 2, 3, 4, 5, 6, 7], [1, 2, 3, 4, 5], [6, 7], [1, 3, 5]].map(daysInWords)).toEqual(['Each day', 'Mon to Fri', 'Sat, Sun', 'Mon, Wed, Fri']));
    it('knows what counts today', () => {
        const v = { hours: [{ days: [1, 2, 3, 4, 5], from: '15:00', until: '16:00' }, { days: [6, 7], from: '10:00', until: '12:00' }], people: 2, words: '', breaks: [{ from: '2027-09-08', until: '2027-09-09', words: 'No visits, we paint' }] };
        expect(visitsOn(v, '2027-09-06').hours.map((h) => h.from)).toEqual(['15:00']);
        expect(visitsOn(v, '2027-09-12').hours.map((h) => h.from)).toEqual(['10:00']);
        expect(visitsOn(v, '2027-09-09').different).toBe('No visits, we paint');
        expect(visitsOn(v, '2027-09-10').different).toBeNull();
    });
    it('shows the code in two parts', () => expect(shownNewsCode('012345')).toBe('012 345'));
});
