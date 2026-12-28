import data from '../inbox.json' with { type: 'json' };
import type { Person } from './follow.ts';
import type { Sign, Value } from './lab-results.ts';

export const inboxRules = data;
type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
/** now: cannot wait. odd: a new result that is not as usual. tell: read, and nobody has told the patient. unopened: shown, and the patient has not looked. */
export type InboxKind = 'now' | 'odd' | 'question' | 'result' | 'report' | 'tell' | 'unopened';
export const inboxKinds: Record<InboxKind, { title: string; area: Area }> = {
    now: { title: 'Cannot wait', area: 'support' }, odd: { title: 'Not as usual', area: 'store' }, question: { title: 'Question', area: 'day' }, result: { title: 'New result', area: 'setup' },
    report: { title: 'Picture report', area: 'control' }, tell: { title: 'Patient not told', area: 'day' }, unopened: { title: 'Not opened', area: 'centres' },
};
export interface InboxRow {
    key: string; kind: InboxKind; /** A report about a picture, and no laboratory result. */ picture?: boolean; id: string; patientId: string; patient: string; phone: string | null; what: string; /** Has rules of its own: the name does not stand in the list. */ careful: boolean; odd: boolean;
    at: string; minutes: number; /** A colleague who is away or has left. Empty: an own one. */ for: string; words: string; version: number; late: boolean; /** Cannot wait, and stands with somebody else. */ holder: string;
}
export interface StandRow { id: string; who: string; cover: string; first: string; last: string; now: boolean; may: boolean; mine: boolean }
export interface InboxPage {
    rows: InboxRow[]; all: number; today: string; numbers: { now: number; fresh: number; questions: number; tell: number }; /** For whom this person reads today. */ standing: string[]; stands: StandRow[];
    people: (Person & { doctor: boolean; away: boolean })[]; /** May write it down for others too. */ others: boolean; me: string; /** Who can get something to do. Null: not here. */ remember: Person[] | null;
    /** Tests whose results come from the old system of the laboratory. */ elsewhere: string[];
    readDays: number; weeks: { labels: string[]; inTime: number[]; late: number[]; open: number[] }; hours: number | null;
}
export interface InboxLook { id: string; test: string; version: number; born: string; sex: string; reason: string; values: Value[]; words: string; before: { at: string; values: Value[] } | null; signs: Sign[]; again: boolean; call: boolean; paper: boolean }

/** 40 minutes, 5 hours, 3 days. */
export const waits = (minutes: number): string => { const [n, w] = minutes < 60 ? [minutes, 'minute'] : minutes < 48 * 60 ? [Math.floor(minutes / 60), 'hour'] : [Math.floor(minutes / 1440), 'day']; return `${n} ${w}${n === 1 ? '' : 's'}`; };
/** Can it be read here in the list? Then the next one opens by itself. */
export const readsHere = (r: InboxRow): boolean => !r.picture && (r.kind === 'now' || r.kind === 'odd' || r.kind === 'result');
/** Which one opens after this one was read. Never one that stands with somebody else. */
export function nextToRead(rows: InboxRow[], done: string): string | null { const at = rows.findIndex((r) => r.key === done); return rows.find((r, i) => i > at && readsHere(r) && r.holder === '')?.key ?? null; }

/** Tests that are ordered together. */
export interface OrderSet { id: string; name: string; tests: string[]; names: string[]; /** One of its tests is not on the list any more. */ partly: boolean; reason: string; mine: boolean; may: boolean }
export interface QuickOrder { sets: OrderSet[]; last: { at: string; tests: string[]; names: string[]; /** Something of it has to be chosen by hand. */ partly: boolean } | null; /** May keep a set for the whole centre. */ share: boolean }
/** One tap puts all of a set in. When all are in, the same tap takes them out. */
export const tapSet = (picked: string[], set: string[]): string[] => (hasSet(picked, set) ? picked.filter((t) => !set.includes(t)) : [...new Set([...picked, ...set])]);
export const hasSet = (picked: string[], set: string[]): boolean => set.length > 0 && set.every((t) => picked.includes(t));
/** Offered when somebody has chosen tests that no set has. */
export const mayKeep = (picked: { id: string; careful?: boolean }[], sets: OrderSet[]): boolean => picked.length > 1 && picked.every((t) => !t.careful) && !sets.some((s) => s.tests.length === picked.length && hasSet(picked.map((t) => t.id), s.tests));
