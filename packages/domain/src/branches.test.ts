import { expect, it } from 'vitest';
import { hoursWords, lastsWords } from './order';

it('says times and supplies in plain words', () => {
    expect([1, 4, 9].map(hoursWords)).toEqual(['1 working hour', '4 working hours', '1 working day']);
    expect([null, 0, 1, 40, 900].map(lastsWords)).toEqual(['Nothing went out in 4 weeks', 'Empty today', 'Enough for about 1 day', 'Enough for about 40 days', 'Enough for more than 6 months']);
});
