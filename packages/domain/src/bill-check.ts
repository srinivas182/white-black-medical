import data from '../bill-check.json' with { type: 'json' };
import type { StayUnit } from './stay-prices';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type WhyKey = keyof typeof data.reasons;
export const whys = data.reasons as Record<WhyKey, { title: string; next: string; breaks: boolean; words: boolean }>;
export const whyList = Object.entries(whys).map(([k, w]) => [k, w.title] as [WhyKey, string]);

/** bill: ours is not written yet. todo: the old one is not typed yet. clear: different, and somebody knows why. */
export type CheckState = 'bill' | 'todo' | 'open' | 'clear' | 'same';
export interface CheckRow { id: string; number: number; name: string; gone: string; state: CheckState; open: number; ours: number | null; theirs: number | null; /** Our bill has a number, and never changes. */ made: boolean; /** A price on it was repaired since. */ old: boolean; at: string | null }
export interface PriceSign { list: string; listName: string; item: string; name: string; unit: StayUnit | null; ours: number; theirs: number; bills: number; off: number }
export interface PriceFixRow { id: string; name: string; unit: StayUnit; list: string; before: number; /** Null: I say yes, so I type it from the paper. */ cents: number | null; words: string; by: string; at: string; mine: boolean; state: 'asks' | 'yes' | 'no'; answer: { by: string; at: string; words: string | null } | null; also: string[] }
export interface CheckBoard { rows: CheckRow[]; signs: PriceSign[]; fixes: PriceFixRow[]; /** So many bills in a row said the same, counted from the newest stay. */ row: number; chart: { labels: string[]; same: number[]; clear: number[]; open: number[] }; can: { yes: boolean; write: boolean } }
export type LineState = 'same' | 'price' | 'count' | 'both' | 'ours' | 'theirs';
export interface CheckLine { spot: string; item: string | null; name: string; unit: StayUnit | null; words: string[]; ours: { count: number; each: number; cents: number } | null; theirs: { count: number | null; cents: number } | null; off: number; each: number | null; state: LineState; print: string; open: boolean; reason: { key: WhyKey; words: string | null; by: string; at: string } | null }
export interface OldLine { words: string; count: number | null; cents: number; item: string | null }
export interface AidRow { scheme: string; does: string; asked: number; paid: number; own: number; lines: number; good: boolean }
export interface CheckFile {
    id: string; number: number; patient: string; from: string; until: string; bill: boolean; made: boolean; old: boolean; list: string | null; ours: number | null; theirs: { total: number; by: string; at: string; lines: OldLine[] } | null; rows: CheckLine[];
    items: { id: string; name: string }[]; /** What the other system calls it, in small letters. Null: nothing like it here. */ names: Record<string, string | null>; aids: { here: boolean; rows: AidRow[] | null }; can: { yes: boolean; write: boolean };
}

export const checkLook: Record<CheckState, { area: Area; words: string }> = { bill: { area: 'setup', words: 'Our bill is missing' }, todo: { area: 'day', words: 'Type the old bill' }, open: { area: 'store', words: 'Different' }, clear: { area: 'centres', words: 'Different, and clear why' }, same: { area: 'money', words: 'The same to the cent' } };
export const lineLook: Record<LineState, { area: Area; words: string }> = { same: { area: 'money', words: 'The same' }, price: { area: 'store', words: 'Other price' }, count: { area: 'day', words: 'Other number' }, both: { area: 'store', words: 'Other price and number' }, ours: { area: 'control', words: 'Only on ours' }, theirs: { area: 'control', words: 'Only on the old one' } };

const order: Record<CheckState, number> = { open: 0, todo: 1, bill: 2, clear: 3, same: 4 };
export type CheckFilter = 'work' | 'open' | 'done' | 'all';
export const checksShown = (rows: CheckRow[], f: CheckFilter): CheckRow[] => rows.filter((r) => f === 'all' || (f === 'open' ? r.state === 'open' : (r.state === 'same' || r.state === 'clear') === (f === 'done'))).sort((a, b) => order[a.state] - order[b.state] || Math.abs((b.theirs ?? 0) - (b.ours ?? 0)) - Math.abs((a.theirs ?? 0) - (a.ours ?? 0)));
export const compared = (rows: CheckRow[]): CheckRow[] => rows.filter((r) => r.state === 'same' || r.state === 'clear' || r.state === 'open');
/** What lies between the two on bills that nobody has explained, plus and minus not taken together. */
export const between = (rows: CheckRow[]): number => rows.filter((r) => r.state === 'open').reduce((n, r) => n + Math.abs((r.theirs ?? 0) - (r.ours ?? 0)), 0);

export function checkHead(b: Pick<CheckBoard, 'rows' | 'signs' | 'fixes'>): { title: string; text: string } {
    const n = (k: CheckState) => b.rows.filter((r) => r.state === k).length;
    const asks = b.fixes.filter((f) => f.state === 'asks' && !f.mine).length;
    if (b.signs.length > 0) return { title: b.signs.length === 1 ? 'One price is behind the differences' : `${b.signs.length} prices are behind the differences`, text: 'Look at the price agreement. Repair it once, and it is right on every bill.' };
    if (asks > 0) return { title: asks === 1 ? 'A price waits for a second person' : `${asks} prices wait for a second person`, text: 'Type it from the paper. The page compares.' };
    if (n('open') > 0) return { title: n('open') === 1 ? 'One bill is different' : `${n('open')} bills are different`, text: 'Open it, and write why.' };
    if (n('todo') > 0) return { title: n('todo') === 1 ? 'One old bill has to be typed' : `${n('todo')} old bills have to be typed`, text: 'Paste it from the old system, or type it.' };
    if (n('bill') > 0) return { title: 'Our bills come first', text: 'Write them on the page of the stays. Then they can be compared.' };
    return b.rows.length === 0 ? { title: 'Nobody has gone home yet', text: 'Every stay that ends stands here.' } : { title: 'Every bill is compared', text: 'Nothing is open.' };
}

export interface TypedLine { words: string; count: string; amount: string; item: string }
export const blank: TypedLine = { words: '', count: '1', amount: '', item: '' };
const plain = (s: string): string => s.trim().replace(/\s+/g, ' ').toLowerCase();

/** "R 2 450.00" and "1,520.00" can be read. "1,520" could be one or one thousand, so it stays as it is and a person looks. */
export function cleanAmount(cell: string): string {
    const s = cell.replace(/[\sR]/gi, '').replace(/^\((.*)\)$/, '-$1');
    return /^-?\d{1,3}(,\d{3})+\.\d{2}$/.test(s) ? s.replaceAll(',', '') : s;
}
const isAmount = (cell: string): boolean => /^-?\d+([.,]\d{1,2})?$/.test(cleanAmount(cell)) || /^-?\d{1,3}(,\d{3})+$/.test(cleanAmount(cell));

/** What a thing is here: as somebody said it before, else the same name. Empty: a person has to choose. */
export function guessItem(words: string, names: CheckFile['names'], items: CheckFile['items']): string {
    const p = plain(words);
    return Object.hasOwn(names, p) ? names[p] ?? 'none' : items.find((i) => plain(i.name) === p)?.id ?? '';
}

/** Copied from the old system: name, how many, and the amount in the last column. A line without an amount, such as a heading, is left out and counted. */
export function readPaste(text: string, names: CheckFile['names'], items: CheckFile['items']): { lines: TypedLine[]; left: number } {
    const lines: TypedLine[] = [];
    let left = 0;
    for (const row of text.split(/\r?\n/)) {
        if (row.trim() === '') continue;
        const cells = row.split(row.includes('\t') ? '\t' : ';').map((c) => c.trim()).filter((c) => c !== '');
        const words = cells.find((c) => /\p{L}{2}/u.test(c) && !isAmount(c));
        const at = cells.findLastIndex(isAmount);
        if (!words || at < 1) { left++; continue; }
        const count = cells.slice(cells.indexOf(words) + 1, at).find((c) => /^\d{1,6}$/.test(c)) ?? '';
        lines.push({ words: words.slice(0, 120), count, amount: cleanAmount(cells[at]!), item: guessItem(words, names, items) });
    }
    return { lines, left };
}
/** Cents, or null when nobody can read it for sure. */
export function centsOf(typed: string): number | null {
    const m = /^(-?)(\d{1,7})(?:[.,](\d{1,2}))?$/.exec(typed.replace(/\s/g, ''));
    return m ? (m[1] ? -1 : 1) * (Number(m[2]) * 100 + Number((m[3] ?? '').padEnd(2, '0'))) : null;
}
export const typedSum = (lines: TypedLine[]): number => lines.reduce((n, l) => n + (centsOf(l.amount) ?? 0), 0);
export const typedAgain = (lines: OldLine[]): TypedLine[] => lines.map((l) => ({ words: l.words, count: l.count === null ? '' : String(l.count), amount: `${l.cents < 0 ? '-' : ''}${Math.floor(Math.abs(l.cents) / 100)},${String(Math.abs(l.cents) % 100).padStart(2, '0')}`, item: l.item ?? 'none' }));

export function fileHead(f: Pick<CheckFile, 'bill' | 'theirs' | 'ours' | 'rows' | 'old' | 'made'>, money: (cents: number) => string): { title: string; text: string; area: Area } {
    if (!f.bill) return { title: 'Our bill is not written yet', text: 'Write it first. Then type the old one.', area: 'setup' };
    if (f.theirs === null || f.ours === null) return { title: 'Type the bill of the old system', text: 'You see ours after that. So nobody copies.', area: 'day' };
    const open = f.rows.filter((r) => r.open).length;
    const off = f.theirs.total - f.ours;
    if (f.old && !f.made) return { title: 'A price was repaired', text: 'Write the bill again with it. The old draft stays readable.', area: 'day' };
    if (open > 0) return { title: open === 1 ? 'One line is different' : `${open} lines are different`, text: off === 0 ? 'The totals are the same by chance.' : `The old bill is ${money(Math.abs(off))} ${off > 0 ? 'higher' : 'lower'}.`, area: 'store' };
    return f.rows.every((r) => r.state === 'same') ? { title: 'The same to the cent', text: `Both say ${money(f.ours)}.`, area: 'money' } : { title: 'Different, and clear why', text: off === 0 ? 'The totals are the same.' : `The old bill is ${money(Math.abs(off))} ${off > 0 ? 'higher' : 'lower'}.`, area: 'centres' };
}
