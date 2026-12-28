import { describe, expect, it } from 'vitest';
import { setupDone, setupHead, type SetupStep } from './cell-setup';

const step = (key: string, state: SetupStep['state'], who: SetupStep['who'] = 'program'): SetupStep => ({ key, who, title: `Title ${key}`, todo: `Do ${key}`, state, words: '', by: '', at: null });

describe('the way to a new cell', () => {
    it('says first what broke, then what is open', () => {
        expect(setupHead([step('a', 'open'), step('b', 'failed')])).toEqual({ title: 'It failed: Title b', text: 'Do b', next: 'b' });
        expect(setupHead([step('a', 'done'), step('b', 'stopped')]).title).toBe('It stopped: Title b');
        expect(setupHead([step('a', 'done'), step('b', 'open')])).toEqual({ title: 'Next: Title b', text: 'Do b', next: 'b' });
        expect(setupHead([step('a', 'done')]).next).toBeNull();
    });
    it('counts for each who does it', () => {
        const all = [step('a', 'done'), step('b', 'open', 'person'), step('c', 'done', 'person')];
        expect([setupDone(all), setupDone(all, 'person'), setupDone(all, 'program')]).toEqual([[2, 3], [1, 2], [1, 1]]);
    });
});
