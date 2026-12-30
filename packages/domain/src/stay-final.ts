import type { BillLookAt } from './money-day';
import data from '../stay-final.json' with { type: 'json' };
import type { MoneyState } from './patient-money';
import type { SpecialPatient } from './specialists';
import type { StayUnit } from './stay-prices';
import { t } from './words';

type Area = 'centres' | 'day' | 'money' | 'support' | 'control' | 'setup' | 'store';
export const finalRules = data.rules;
export type FinalState = 'write' | 'draft' | 'here' | 'closed' | 'none';
export interface FinalRow { id: string; number: number; name: string; /** Null: still here. */ gone: string | null; days: number | null; aid: boolean; died: boolean; state: FinalState; /** Things without a price that nobody has answered. */ open: number; total: number | null; bill: number | null; /** What the patient pays now. */ due: number | null; money: MoneyState | null; held: number }
export interface FinalBoard { rows: FinalRow[]; mayClose: boolean; /** Compares with the old system. */ mayCheck?: boolean; chart: { labels: string[]; went: number[]; closed: number[] } }
export interface FinalItem { id: string; name: string; unit: StayUnit }
export interface FinalLine { item: string; name: string; unit: StayUnit; count: number; cents: number; found: number; why: string }
export interface FinalLeft { key: string; name: string; count: number; unit: string; why: string }
export interface FinalFile {
    id: string; number: number; here: boolean; died: boolean; from: string; until: string | null; nights: number; patient: SpecialPatient; /** The file that the bill belongs to. */ file: string; aid: string | null; live: boolean; /** The bill was taken back. */ back: boolean;
    found: { counts: Record<string, number>; holes: Omit<FinalLeft, 'why'>[]; /** Counted by a person, not by the program. */ typed: string[] }; fits: string | null; lists: { id: string; name: string; prices: Record<string, number> }[]; items: FinalItem[];
    none: { why: string; by: string; at: string } | null;
    draft: { id: string; list: string; lines: FinalLine[]; left: FinalLeft[]; words: string | null; total: number; by: string; at: string; stops: string | null; vat: { id: string; name: string }[] } | null;
    closed: { bill: string; number: number; total: number; open: number; due: number; state: MoneyState; aid: number; part: number | null; by: string; at: string; lines: FinalLine[]; left: FinalLeft[]; words: string | null } | null;
    others: { id: string; number: number; day: string; total: number; lines: string[] }[]; told: { least: number; most: number } | null; held: number; admission: string | null; address: { above: number; ours: boolean } | null;
    /** Paying in parts. Null: not here. */ plan: { owes: number; has: boolean; today: string } | null; can: { write: boolean; close: boolean; vat: boolean }; /** One of the first bills. Null: nobody has to look. */ look?: BillLookAt | null; mayLook?: boolean;
}
/** One line while somebody works on it. */
export interface WorkLine { item: string; count: string; why: string }

export const finalLook: Record<FinalState, { area: Area; words: string }> = {
    write: { area: 'day', words: 'To write' }, draft: { area: 'support', words: 'Draft, to check' }, here: { area: 'centres', words: 'Goes home soon' }, closed: { area: 'money', words: 'Bill is made' }, none: { area: 'setup', words: 'No bill from here' },
};
export type FinalFilter = 'open' | 'here' | 'closed' | 'none';
export const finalShown = (rows: FinalRow[], f: FinalFilter): FinalRow[] => rows.filter((r) => (f === 'open' ? r.state === 'write' || r.state === 'draft' : r.state === f));
export const unitCount = (n: number, unit: string): string => ({ night: n === 1 ? '1 night' : `${n} nights`, day: n === 1 ? '1 day' : `${n} days`, minute: n === 1 ? '1 minute' : `${n} minutes`, once: n === 1 ? 'Once' : `${n} times` })[unit] ?? `${n} ${unit}`;

/** What the last draft says, or what the program found. A thing that is new since the draft stands there too. */
export function firstLines(f: Pick<FinalFile, 'draft' | 'found'>): WorkLine[] {
    const old = f.draft?.lines ?? [];
    const kept = old.map((l) => ({ item: l.item, count: String(l.count === l.found ? (f.found.counts[l.item] ?? 0) : l.count), why: l.count === l.found && f.found.counts[l.item] !== undefined ? '' : l.why }));
    return [...kept, ...Object.entries(f.found.counts).filter(([id]) => !old.some((l) => l.item === id)).map(([id, n]) => ({ item: id, count: String(n), why: '' }))];
}
/** The sum counts only what has a price. Nothing without one can be on the bill. */
export function finalSum(lines: WorkLine[], prices: Record<string, number>): { total: number; missing: string[] } {
    const on = lines.filter((l) => Number(l.count) > 0);
    return { total: on.reduce((n, l) => n + Number(l.count) * (prices[l.item] ?? 0), 0), missing: on.filter((l) => prices[l.item] === undefined).map((l) => l.item) };
}
/** A number that is not the one the program found needs a reason. */
export const needsWhy = (l: WorkLine, found: Record<string, number>): boolean => Number(l.count) !== (found[l.item] ?? 0);

export function finalHead(rows: FinalRow[]): { title: string; text: string } {
    const open = finalShown(rows, 'open');
    if (open.length === 0) return { title: 'Every stay has its bill', text: 'New ones come here when somebody goes home.' };
    const old = Math.max(...open.map((r) => r.days ?? 0));
    return { title: open.length === 1 ? '1 stay has no bill yet' : `${open.length} stays have no bill yet`, text: old === 0 ? 'All of them went home today.' : `The oldest has waited ${old === 1 ? '1 day' : `${old} days`}.` };
}
/** What the patient pays of the bill in all: now, and before. A deposit counts too. */
export const ownWhole = (c: { total: number; open: number; aid: number; due: number }): number => c.due + Math.max(0, c.total - c.open - c.aid);
/** The next thing to do after closing. */
export function finalNext(f: Pick<FinalFile, 'closed' | 'held' | 'died' | 'aid'>): string {
    const c = f.closed!;
    if (f.died) return 'Talk with the family first, and give them the paper. Nothing goes out by itself.';
    if (c.due > 0 && f.held > 0) return 'Use the deposit first.';
    if (c.due > 0) return 'Talk about how to pay: now, or in parts.';
    if (c.open > 0) return f.aid ? 'Send the claim. The patient pays nothing until the medical aid has answered and you have written down the own part.' : 'The patient pays nothing now.';
    return 'Everything is settled.';
}

/** What a patient reads above the lines of the bill of a stay. */
export interface MyStayBill { from: string; until: string; nights: number; words: string | null; told: { least: number; most: number } | null }
/** Mine: all that this person pays of the bill, with what is paid already. */
export function myStayWords(s: MyStayBill, mine: number, money: (cents: number) => string, day: (iso: string) => string): { stay: string; told: string | null } {
    const stay = s.nights === 0 ? t`Your stay on ${day(s.from)}.` : s.nights === 1 ? t`Your stay from ${day(s.from)} to ${day(s.until)}, 1 night.` : t`Your stay from ${day(s.from)} to ${day(s.until)}, ${s.nights} nights.`;
    if (!s.told) return { stay, told: null };
    const said = s.told.least === s.told.most ? t`We told you before: about ${money(s.told.most)} for you to pay.` : t`We told you before: between ${money(s.told.least)} and ${money(s.told.most)} for you to pay.`;
    return { stay, told: mine > s.told.most ? `${said} ${t`It is more now. Ask the desk why, before you pay.`}` : said };
}
/** "3 nights at R2 000 each", in the language of the patient. */
export function myUnit(quantity: number, unit: string | null | undefined, price: string): string | null {
    const n = { night: quantity === 1 ? t`1 night` : t`${quantity} nights`, day: quantity === 1 ? t`1 day` : t`${quantity} days`, minute: quantity === 1 ? t`1 minute` : t`${quantity} minutes` }[unit ?? ''];
    return n ? t`${n}, ${price} each` : quantity > 1 ? t`${quantity} times, ${price} each` : null;
}
