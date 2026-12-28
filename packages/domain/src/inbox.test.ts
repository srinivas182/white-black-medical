import { expect, it } from 'vitest';
import { hasSet, mayKeep, nextToRead, readsHere, tapSet, waits, type InboxRow, type OrderSet } from './inbox';

const row = (key: string, kind: InboxRow['kind'], more: Partial<InboxRow> = {}): InboxRow => ({ key, kind, id: key, patientId: 'p', patient: 'P', phone: null, what: 'Sugar', careful: false, odd: false, at: '', minutes: 1, for: '', words: '', version: 1, late: false, holder: '', ...more });

it('puts a set in with one tap, and takes it out with the same one', () => {
    expect(tapSet(['a'], ['a', 'b'])).toEqual(['a', 'b']);
    expect(tapSet(['a', 'b', 'c'], ['a', 'b'])).toEqual(['c']);
    expect(hasSet([], [])).toBe(false);
});
it('offers to keep a set only for new ones, and never with a test that has rules of its own', () => {
    const sets = [{ tests: ['a', 'b'] }] as OrderSet[];
    const t = (id: string, careful = false) => ({ id, careful });
    expect(mayKeep([t('a')], [])).toBe(false);
    expect(mayKeep([t('a'), t('b')], sets)).toBe(false);
    expect(mayKeep([t('a'), t('b'), t('c')], sets)).toBe(true);
    expect(mayKeep([t('a'), t('h', true)], [])).toBe(false);
});
it('opens the next result, and leaves out questions, pictures and what stands with somebody else', () => {
    const rows = [row('1', 'now'), row('2', 'now', { holder: 'Dr B' }), row('3', 'question'), row('4', 'report', { picture: true }), row('5', 'result')];
    expect(nextToRead(rows, '1')).toBe('5');
    expect(nextToRead(rows, '5')).toBeNull();
    expect(readsHere(row('6', 'now', { picture: true }))).toBe(false);
});
it('says how long something waits', () => { expect([waits(1), waits(59), waits(60), waits(47 * 60), waits(48 * 60)]).toEqual(['1 minute', '59 minutes', '1 hour', '47 hours', '2 days']); });
