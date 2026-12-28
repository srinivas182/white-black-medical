import { describe, expect, it } from 'vitest';
import data from '../test-words.json' with { type: 'json' };
import { isShorter, whatIsNew } from './test-words';

describe('words about common tests', () => {
    it('has fifty texts, each with a source, a name of its own and a group', () => {
        expect(data.texts).toHaveLength(50);
        expect(new Set(data.texts.map((x) => x.key)).size).toBe(50);
        const names = data.texts.flatMap((x) => [x.title, ...x.also]).map((x) => x.toLowerCase());
        expect(new Set(names).size).toBe(names.length);
        for (const x of data.texts) { expect(x.source, x.key).toMatch(/^https:\/\/(medlineplus\.gov\/lab-tests\/|connect\.medlineplus\.gov\/)/); expect(Object.keys(data.groups)).toContain(x.group); }
    });
    it('says what a test looks at, and never a range, a dose or what to do', () => {
        for (const x of data.texts) {
            const all = `${x.about} ${x.why}`;
            // A number is only fine in a name such as T3 or B12.
            expect(all.replace(/\b[A-Z][A-Za-z]*\d+\w*/g, ''), x.key).not.toMatch(/\d|%|mg|mmol/);
            expect(all, x.key).not.toMatch(/\b(you have|you should|take your|stop taking|normal|too high means|means that you)\b/i);
        }
    });
    it('keeps sentences short', () => {
        for (const x of data.texts) for (const s of `${x.about} ${x.why}`.split(/(?<=[.!?])\s+/)) expect(s.split(' ').length, `${x.key}: ${s}`).toBeLessThanOrEqual(24);
    });
    it('marks only what is new', () => {
        expect(whatIsNew('It shows the sugar.', 'It shows the sugar.')).toEqual([{ text: 'It shows the sugar.', fresh: false }]);
        expect(whatIsNew('It shows the sugar in blood.', 'It shows the sugar in your blood.')).toEqual([{ text: 'It shows the sugar in', fresh: false }, { text: 'your', fresh: true }, { text: 'blood.', fresh: false }]);
        expect(isShorter('It shows all the sugar.', 'It shows the sugar.')).toBe(true);
        expect(isShorter('It shows the sugar.', 'It shows the salt.')).toBe(false);
    });
});
