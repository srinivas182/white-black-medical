import { expect, it } from 'vitest';
import { clock, freshLine, judgeLine, mayShowAgain, type LineMemory, type Sample } from './room';

const run = (m: LineMemory, ...s: Sample[]) => s.reduce(judgeLine, m);

it('takes the picture away after three weak looks, and keeps the voice', () => {
    expect(run(freshLine(true), 'weak', 'weak').picture).toBe('on');
    expect(run(freshLine(true), 'weak', 'gone', 'weak')).toMatchObject({ picture: 'off', dropped: true, voiceWeak: false });
    // One good look between them does not hide a weak line. Two do.
    expect(run(freshLine(true), 'weak', 'weak', 'good', 'weak').picture).toBe('off');
    expect(run(freshLine(true), 'weak', 'weak', 'good', 'good', 'weak').picture).toBe('on');
});

it('offers chat and phone only when the voice is weak too', () => {
    const voice = run(freshLine(true), 'weak', 'weak', 'weak');
    expect(run(voice, 'weak', 'weak', 'weak', 'weak').voiceWeak).toBe(false);
    const bad = run(voice, 'weak', 'weak', 'weak', 'weak', 'weak');
    expect(bad.voiceWeak).toBe(true);
    expect(run(bad, 'good', 'good').voiceWeak).toBe(false);
});

it('offers the picture again after a good while, and never when a person turned it off', () => {
    const voice = run(freshLine(true), 'weak', 'weak', 'weak');
    expect(mayShowAgain(run(voice, 'good', 'good'))).toBe(false);
    expect(mayShowAgain(run(voice, 'good', 'good', 'good'))).toBe(true);
    expect(mayShowAgain(run(freshLine(false), 'good', 'good', 'good'))).toBe(false);
});

it('writes the time of a call', () => expect([clock(0), clock(75), clock(3600)]).toEqual(['0:00', '1:15', '60:00']));
