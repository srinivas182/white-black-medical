import { describe, expect, it } from 'vitest';
import { comingLook, daysWords, firstForm, nightsWords, stayDays, stayNights, staySteps } from './stay-ahead';

const paper = (answer: boolean | null) => ({ id: 'a', title: 'A', body: 'B', no: 'C', answer, at: null });

describe('a stay that is planned', () => {
    it('shows a no before everything else, also when all is answered', () => {
        expect(comingLook({ form: true, papers: 0, no: 1, ready: true })).toEqual({ area: 'support', words: 'Said no to a paper' });
        expect(comingLook({ form: true, papers: 0, no: 0, ready: true }).words).toBe('Ready');
        expect(comingLook({ form: false, papers: 2, no: 0, ready: false }).words).toBe('Open: form, 2 papers');
        expect(comingLook({ form: true, papers: 1, no: 0, ready: false }).words).toBe('Open: 1 paper');
    });
    it('counts a no as an answer', () => {
        expect(staySteps({ form: true, papers: [paper(true), paper(false), paper(null)] })).toEqual([3, 4]);
        expect(staySteps({ form: false, papers: [] })).toEqual([0, 1]);
    });
    it('begins with the passport, and never writes over what was sent', () => {
        const own = { medicines: 'Tablet A', allergies: 'Nuts' };
        expect(firstForm({ health: null, about: null, own }).medicines).toBe('Tablet A');
        expect(firstForm({ health: { medicines: '', allergies: '', more: '' }, about: null, own }).medicines).toBe('');
    });
    it('writes days and nights in words', () => {
        expect([0, 1, 5].map(daysWords)).toEqual(['Today', 'Tomorrow', 'In 5 days']);
        expect([0, 1, 5].map(stayDays)).toEqual(['Today', 'Tomorrow', 'In 5 days']);
        expect([null, 0, 1, 3].map(nightsWords)).toEqual(['Nobody can say how long', 'Home on the same day', 'About 1 night', 'About 3 nights']);
        expect([stayNights(null), stayNights(2)]).toEqual([null, 'You stay about 2 nights.']);
    });
});
