import { expect, it } from 'vitest';
import { canReadAgain, different, linkSays, pickSays, sayStep, settingsText, type LinkSide, type SayRow } from './lab-machines';

const row = (more: Partial<SayRow> = {}): SayRow => ({ id: '1', machine: 'M', machineId: 'm', right: true, sample: 'A', rows: [], came: '', waits: 0, reasons: [], hard: false, open: false, work: 'w', version: 0, test: 'T', patient: 'P', tube: 'gold', urgent: false, typed: {}, ...more });
const reason = (key: string, hard = false) => ({ key, words: key, next: '', hard });

it('says what a person can do with a message', () => {
    expect(sayStep(row())).toBe('confirm');
    expect(sayStep(row({ right: false }))).toBe('wait');
    expect(sayStep(row({ reasons: [reason('flag')] }))).toBe('look');
    expect(sayStep(row({ right: false, hard: true, reasons: [reason('unit', true)] }))).toBe('hand');
    expect(pickSays([row(), row({ right: false })], 'wait')).toHaveLength(1);
    expect(canReadAgain(row({ reasons: [reason('here', true)] }))).toBe(true);
    expect(canReadAgain(row({ reasons: [reason('late', true)] }))).toBe(false);
});

it('says since when a machine is silent, and that people type by hand', () => {
    const side: LinkSide = { state: 'silent', beat: '2027-05-02 08:10', lastMessage: null, queue: 0, trouble: '' };
    expect(linkSays(side, (a) => a.slice(11)).words).toBe('Nothing heard since 08:10. Look at the computer beside it, and type by hand');
    expect(linkSays({ ...side, state: 'on', queue: 3 }, String).words).toBe('No message yet. 3 still wait on the computer there');
    for (const state of ['quiet', 'trouble', 'never', 'stopped', 'off'] as const) expect(linkSays({ ...side, state, trouble: 'x' }, String).pill).not.toBe('');
});

it('finds where person and machine differ', () => {
    const v = (key: string, value: string) => ({ key, name: key, value });
    expect(different([v('a', '5.4'), v('b', '5.4'), v('c', 'Found'), v('d', '<0.5'), v('e', '')], { a: '5.40', b: '5.6', c: 'Not found', d: '<0.5', e: '0' })).toEqual([{ name: 'b', here: '5.4', machine: '5.6' }, { name: 'c', here: 'Found', machine: 'Not found' }, { name: 'e', here: '', machine: '0' }]);
});

it('writes settings that the small program can read', () => {
    expect(JSON.parse(settingsText({ address: 'https://x/api', name: 'Ünit (1)', way: 'astm' }, 'k'))).toEqual({ address: 'https://x/api', machines: [{ name: 'nit 1', key: 'k', way: 'astm', listen: 4001 }] });
});
