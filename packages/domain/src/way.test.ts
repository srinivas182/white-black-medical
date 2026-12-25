import { describe, expect, it } from 'vitest';
import { fromReady, inOrder, moved, oneTap, ownStep, ready, templates, waited, whatIsWrong, type WayStep } from './way';

const base = (): WayStep[] => [fromReady('identity', 'before'), fromReady('allergies', 'before'), fromReady('explain', 'with'), fromReady('note', 'after')];
const ids = (s: WayStep[] | string) => (typeof s === 'string' ? s : s.map((x) => x.id));

describe('own steps', () => {
    it('begins with templates that are allowed', () => {
        for (const t of templates) expect([t.key, whatIsWrong(t.steps)]).toEqual([t.key, null]);
    });
    it('keeps the locked steps', () => {
        for (const key of ['identity', 'allergies', 'explain', 'note']) expect(whatIsWrong(base().filter((s) => s.id !== key))).toContain('has to stay');
        expect(ready('identity')?.why).toBeTruthy();
    });
    it('moves inside a part, and into the next part', () => {
        const list = [...base(), ownStep('tea', 'before', { title: 'Tea' })];
        expect(ids(moved(list, 'tea', -1))).toEqual(['identity', 'tea', 'allergies', 'explain', 'note']);
        const down = moved(list, 'tea', 1) as WayStep[];
        expect(down.find((s) => s.id === 'tea')?.part).toBe('with');
        expect(ids(inOrder(down))).toEqual(['identity', 'allergies', 'tea', 'explain', 'note']);
    });
    it('says why a locked step cannot go further', () => {
        expect(moved(base(), 'allergies', -1)).toBe('"Ask about allergies" comes after "Who is it?".');
        expect(moved(base(), 'identity', -1)).toBe('It is the first one already.');
        expect(moved([...base(), fromReady('form', 'before')], 'form', -1)).not.toBeTypeOf('string');
        expect(moved(base(), 'note', 1)).toBe('It is the last one already.');
    });
    it('asks for a name and a sensible time', () => {
        expect(whatIsWrong([...base(), ownStep('x', 'after')])).toContain('name');
        expect(whatIsWrong([...base(), ownStep('x', 'after', { title: 'X', minutes: 1 })])).toContain('between 2 and 240');
        expect(whatIsWrong([...base(), ownStep('x', 'after', { title: 'X', minutes: Number.NaN })])).toContain('between');
    });
    it('knows what one tap finishes', () => {
        expect(oneTap({ ...ownStep('x', 'after'), answers: {} })).toBe(true);
        expect(oneTap({ ...ownStep('x', 'after', { photo: 'thing' }), answers: {} })).toBe(false);
        expect([waited(5), waited(65), waited(3000)]).toEqual(['5 min', '1 h 5 min', '2 d']);
    });
});
