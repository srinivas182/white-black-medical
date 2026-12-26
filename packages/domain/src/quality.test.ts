import { expect, it } from 'vitest';
import book from '../quality.json';
import { causes, fineArea, hands, percent, startLists, usualWords } from './quality';

it('counts in whole percent, and nothing seen is nothing fine', () => {
    expect([percent(2, 3), percent(5, 5), percent(0, 0)]).toEqual([67, 100, 0]);
    expect([fineArea(80), fineArea(79), fineArea(59)]).toEqual(['money', 'day', 'support']);
    expect([usualWords(0), usualWords(1.5), usualWords(2)]).toEqual(['none', '1,5', '2']);
});

it('has the five moments, and looks for reasons in the work and never in a person', () => {
    expect(hands).toHaveLength(5);
    expect(Object.values(causes).join(' ')).not.toMatch(/fault|blame|careless|guilty/i);
    expect(new Set([...startLists.room.lines, ...startLists.tools.lines]).size).toBe(startLists.room.lines.length + startLists.tools.lines.length);
});

it('names no illness: the centre writes its own list, from the official one', () => {
    expect(JSON.stringify(book.infection)).not.toMatch(/tuberc|measles|cholera|covid|influenza|hepat|malaria|MRSA/i);
    expect(book.infection.link).toMatch(/^https:\/\/www\.nicd\.ac\.za\//);
});
