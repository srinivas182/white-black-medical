import { expect, test } from 'vitest';
import { between, centsOf, checkHead, checksShown, cleanAmount, fileHead, readPaste, typedAgain, typedSum, type CheckRow } from './bill-check';

const items = [{ id: 'n', name: 'Night in Ward A' }, { id: 'p', name: 'Pack' }];
const row = (more: Partial<CheckRow>): CheckRow => ({ id: 'a', number: 1, name: 'A', gone: '2027-09-20', state: 'open', open: 1, ours: 100, theirs: 150, made: false, old: false, at: '2027-09-20', ...more });

test('reads what was copied from the old system, and never guesses an amount', () => {
    const text = 'Description\tQty\tAmount\nNIGHT  ward a\t2\tR 4 201.00\n0123\tPack\t1\t1,500.01\n\nWard charges\nDiscount\t1\t(50,00)\nStrange;3;1,520\n';
    const { lines, left } = readPaste(text, { 'night ward a': 'n', discount: null }, items);
    expect(left).toBe(2);
    expect(lines).toEqual([
        { words: 'NIGHT  ward a', count: '2', amount: '4201.00', item: 'n' }, { words: 'Pack', count: '1', amount: '1500.01', item: 'p' },
        { words: 'Discount', count: '1', amount: '-50,00', item: 'none' }, { words: 'Strange', count: '3', amount: '1,520', item: '' },
    ]);
    expect(centsOf('1,520')).toBeNull();
    expect(typedSum(lines)).toBe(420_100 + 150_001 - 5_000);
    expect(cleanAmount('12,345,678.90')).toBe('12345678.90');
});
test('typed again it is the same', () => {
    const again = typedAgain([{ words: 'x', count: null, cents: -5_005, item: null }, { words: 'y', count: 2, cents: 7, item: 'n' }]);
    expect(again.map((l) => centsOf(l.amount))).toEqual([-5_005, 7]);
    expect(again[0]).toMatchObject({ count: '', item: 'none' });
});
test('the largest difference stands first, and plus and minus do not hide each other', () => {
    const rows = [row({ id: 's', state: 'same', theirs: 100 }), row({ id: 'a' }), row({ id: 'b', theirs: 20 }), row({ id: 't', state: 'todo', ours: null, theirs: null })];
    expect(checksShown(rows, 'work').map((r) => r.id)).toEqual(['b', 'a', 't']);
    expect(checksShown(rows, 'done').map((r) => r.id)).toEqual(['s']);
    expect(between(rows)).toBe(130);
    expect(checkHead({ rows, signs: [], fixes: [] }).title).toBe('2 bills are different');
});
test('equal totals with different lines are not called the same', () => {
    const line = { spot: 'a', item: 'a', name: 'A', unit: null, words: [], ours: null, theirs: null, off: 5, each: null, state: 'ours' as const, print: '', open: true, reason: null };
    expect(fileHead({ bill: true, made: false, old: false, ours: 100, theirs: { total: 100, by: '', at: '', lines: [] }, rows: [line, { ...line, off: -5 }] }, String).text).toBe('The totals are the same by chance.');
});
