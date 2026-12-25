import { expect, it } from 'vitest';
import { emptyBody, farNow, findInStory, valuesInWords } from './note';
import type { Entry } from './passport';

const line = (change: Partial<Entry>): Entry => ({ id: '1', kind: 'note', at: '2027-01-05 09:00', title: 'Note', text: null, values: null, items: [], centre: 'Sun Practice', by: 'Dr Mokoena', corrected: false, visit: null, ended: null, ...change });
const vitals = line({ kind: 'vitals', title: 'Measured', values: { systolic: 190, diastolic: 110, pulse: 80 }, points: { systolic: 3 } });

it('finds words in notes, names and centres, all of them together', () => {
    const story = [line({ parts: [{ key: 'think', title: '', text: 'Common cold' }] }), line({ kind: 'treatment', title: 'Wound dressing', items: [{ name: 'Gauze', count: 1, batch: '' }] })];
    expect(findInStory(story, 'COLD mokoena')).toHaveLength(1);
    expect(findInStory(story, 'gauze')[0]!.title).toBe('Wound dressing');
    expect(findInStory(story, 'cold gauze')).toHaveLength(0);
    expect(findInStory(story, ' ')).toHaveLength(2);
});

it('writes the values of today, and only of today', () => {
    expect(valuesInWords([vitals], '2027-01-05')).toBe('Blood pressure 190/110 mmHg, Pulse 80 a minute');
    expect(valuesInWords([vitals], '2027-01-06')).toBe('');
});

it('says what is far outside only when the levels are on', () => {
    expect(farNow([vitals], true)).toEqual(['Blood pressure 190/110 mmHg']);
    expect(farNow([vitals], false)).toEqual([]);
});

it('knows an empty note', () => { expect([emptyBody({}), emptyBody({ plan: '  ' }), emptyBody({ plan: 'Rest' })]).toEqual([true, true, false]); });
