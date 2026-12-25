import { expect, it } from 'vitest';
import templates from '../note-templates.json';
import roles from '../roles.json';
import { addPrompt, clock, firstChoice, helpPoints, putInto, sourceLines, type Draft } from './ai-note';
import { noteParts } from './note';

it('never ticks a line that has a warning', () => {
    const d: Draft = { said: [], left: [], lines: [{ part: 'plan', text: 'a', from: [0], flags: [] }, { part: 'plan', text: 'b', from: [], flags: ['new'] }] };
    expect(firstChoice(d)).toEqual([0]);
});
it('shows what was said right after, when somebody changed their mind', () => {
    const d: Draft = { said: ['a', 'b', 'c', 'd'].map((text) => ({ who: 'care', text })), left: [], lines: [] };
    expect(sourceLines(d, { part: 'plan', text: 'x', from: [1], flags: ['changed'] })).toEqual([1, 2, 3]);
    expect(sourceLines(d, { part: 'plan', text: 'x', from: [1], flags: [] })).toEqual([1]);
});
it('puts the draft below what was typed, and keeps the typed words', () => {
    expect(putInto({ reason: 'Mine ', plan: '' }, { reason: 'Cough', plan: 'Rest' })).toEqual({ reason: 'Mine\nCough', plan: 'Rest' });
});
it('adds a word to think of on its own line', () => {
    expect(addPrompt('', 'Chest')).toBe('Chest: ');
    expect(addPrompt('Pale\n', 'Chest')).toBe('Pale\nChest: ');
    expect(clock(65)).toBe('1:05');
});
it('tells the patient about saying no and about the sound', () => {
    const all = helpPoints.map((p) => p.title + p.text).join(' ');
    expect(all).toMatch(/say no/);
    expect(all).toMatch(/not kept/);
});
it('has templates only for roles and parts that exist', () => {
    const known = new Set(roles.map((r) => r.key));
    const parts = new Set<string>(noteParts.map((p) => p.key));
    for (const t of Object.values(templates)) { expect(t.for.every((r) => known.has(r))).toBe(true); expect(Object.keys(t.prompts).every((p) => parts.has(p))).toBe(true); }
});
