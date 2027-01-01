import { describe, expect, it } from 'vitest';
import { waitAnswers } from './ask';
import { answers, findHelp } from './help';

describe('ask', () => {
    it('answers what waits out of the menu', () => {
        const list = waitAnswers([{ key: 'results', label: 'Results', count: 3 }, { key: 'claims', label: 'Claims', count: 0 }, { key: 'home', label: 'My day' }]);
        expect(list).toHaveLength(3);
        expect(findHelp(list, 'what should I do today')[0]!.answer).toBe('Results: 3.');
        expect(findHelp(list, 'any blood tests?')[0]!.answer).toBe('3 things wait for you there.');
        expect(waitAnswers([])[0]!.answer).toBe('Nothing waits for you now.');
    });
    it.each([
        ['how much is it per month', 'What does it cost?'], ['can i try it free', 'Can I try it first?'], ['we use goodx', 'I use another program today'], ['does it work during loadshedding', 'Does it work without internet?'],
        ['is it popia safe', 'Is patient data safe?'], ['i want an appointment with a doctor', 'I want to book a doctor'], ['do you take commission', 'Who takes part of my money?'], ['telemedicine', 'Can I see patients by video?'], ['discovery claims', 'Does it work with medical aids?'], ['i want to sell ultrasound machines', 'I want to sell equipment'],
    ])('the website answers "%s"', (typed, question) => expect(findHelp(answers.site, typed).slice(0, 2).map((a) => a.question)).toContain(question));
});
