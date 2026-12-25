import { expect, test } from 'vitest';
import rules from '../safety.json' with { type: 'json' };
import { breachLetter, harms, incidentKinds, levelWords } from './safety';

test('each kind has steps, each step a time, and each harm a level', () => {
    for (const k of rules.kinds) expect(rules.steps[k.steps as keyof typeof rules.steps].length).toBeGreaterThan(1);
    for (const list of Object.values(rules.steps)) { expect(list.every((s) => s.hours > 0)).toBe(true); expect(new Set(list.map((s) => s.key)).size).toBe(list.length); }
    for (const h of harms) expect(levelWords[h.level]).toBeDefined();
    expect(incidentKinds).toHaveLength(5);
});

test('a privacy breach always goes to the regulator and to the people', () => {
    expect(rules.steps.privacy.map((s) => s.key)).toEqual(expect.arrayContaining(['stop', 'regulator', 'people']));
});

test('the letter has what the law wants, and leaves out what nobody knows', () => {
    const l = { centre: 'Sunrise', day: '5 January 2027', what: 'A paper was lost.', doing: 'We look for it.', advice: 'Tell us if somebody calls you.', who: ' ', phone: '011 555 0100' };
    expect(breachLetter(l)).toContain('What you can do: Tell us');
    expect(breachLetter(l)).not.toContain('Who has or had it');
    expect(breachLetter({ ...l, who: 'A taxi driver' })).toContain('Who has or had it: A taxi driver');
});
