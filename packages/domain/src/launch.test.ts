import { describe, expect, it } from 'vitest';
import rules from '../launch.json' with { type: 'json' };
import { launchHead, share, type LaunchDoor } from './launch';

const door = (more: Partial<LaunchDoor>): LaunchDoor => ({ key: 'pilot', title: 'The first centre', note: '', open: false, since: null, says: '', done: 0, of: 2, yes: [], needs: 2, stopped: null, waits: null, mine: false, fell: [], ...more });
describe('launch', () => {
    it('says the next thing, and what fell first', () => {
        expect(launchHead([door({ done: 1 })]).title).toBe('The first centre: 1 step to go');
        expect(launchHead([door({ done: 2 })]).title).toBe('The first centre: ready for a yes');
        expect(launchHead([door({ done: 2, yes: [{ name: 'A', at: '' }] })]).note).toContain('One more person has');
        expect(launchHead([door({ open: true, fell: ['A backup'] }), door({ key: 'web' })]).area).toBe('support');
        expect(launchHead([door({ open: true })]).title).toBe('Everything is open');
        expect(share(1, 3)).toBe('33 of 100 who looked');
    });
    it('has each check once, behind a door that exists', () => {
        const keys = rules.checks.map((c) => c.key);
        expect(new Set(keys).size).toBe(keys.length);
        expect(rules.checks.every((c) => rules.doors.some((d) => d.key === c.door))).toBe(true);
    });
});
