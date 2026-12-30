import book from '../hospital-care.json';
import type { HelpLine } from './help';
import { ago } from './watch';

/** Hospitals in their first weeks, seen from HQ. Numbers, and words that HQ wrote itself. */
export interface CareRow {
    id: string; name: string; careId: string | null; care: string | null; wards: { live: number; of: number; next: string | null; stale: boolean } | null; open: number; urgent: number; /** Minutes the oldest question waits. */ waits: number | null;
    /** The hospital calls for help right now. */ alarm: boolean; /** Serious points of the first days of theatre and emergency. */ serious: number; calls: number; talked: string | null; next: string | null; ours: number; theirs: number; late: number;
}
export interface SupportTime { id: string; /** 1 is Monday. */ day: number; from: number; until: number; who: string }
export interface CarePlan { times: SupportTime[]; duty: { first: string | null; second: string | null } }
export interface CareBoard { today: string; rows: CareRow[]; calls: number; people: { id: string; name: string }[]; others: { id: string; name: string }[]; plan: CarePlan; mayPlan: boolean }
export interface CarePromise { id: string; talk: string; words: string; who: 'we' | 'hospital'; due: string; done: { by: string; at: string; words: string | null } | null }
export interface CareFile {
    today: string; row: CareRow; careId: string | null; people: { id: string; name: string }[]; open: HelpLine[]; calls: { id: string; at: string; taken: number | null; over: boolean }[]; weeks: string[]; asked: number[]; called: number[];
    talks: { id: string; words: string; next: string | null; by: string; at: string }[]; promises: CarePromise[]; young: string[]; starts: { key: 'theatre' | 'emergency'; state: 'none' | 'date' | 'live' | 'over' | 'back'; goes: string | null; open: number; serious: number }[];
}

export const careWords = book.rules.words;
export const mostPromises = book.rules.mostPromises;
export const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] as const;
export const promiseWho: Record<CarePromise['who'], string> = { we: 'We do it', hospital: 'The hospital does it' };

/** What we have to do for this hospital, the most pressing first. Empty: nothing that we know. */
export function careNeeds(r: CareRow, today: string): string[] {
    return [
        ...(r.alarm ? ['It calls for help now'] : []), ...(r.urgent ? [r.urgent === 1 ? 'One urgent question' : `${r.urgent} urgent questions`] : []), ...(r.serious ? ['A serious point is open in its first days'] : []), ...(r.care === null ? ['Nobody of us cares for it'] : []),
        ...(r.late ? [r.late === 1 ? 'We are late with one promise' : `We are late with ${r.late} promises`] : []),
        ...(r.talked === null ? ['Nobody has talked with it'] : r.next === null ? ['No next talk'] : r.next < today && r.talked < r.next ? ['The talk is due'] : r.next === today && r.talked < today ? ['Talk today'] : []),
        ...(r.wards?.stale ? ['Its wards were not counted'] : []),
    ];
}
/** Who needs us stands on top. Then by name: no hospital is better or worse than another. */
export function careFirst(rows: CareRow[], today: string): CareRow[] {
    const weight = (r: CareRow): number => (r.alarm ? 0 : r.urgent || r.serious ? 1 : careNeeds(r, today).length ? 2 : 3);
    return [...rows].sort((a, b) => weight(a) - weight(b) || a.name.localeCompare(b.name));
}
export const waitWords = (r: Pick<CareRow, 'open' | 'waits'>): string => (r.open === 0 ? 'None' : `${r.open}, ${r.waits === null || r.waits < 1 ? 'just now' : `waits ${ago(r.waits)}`}`);

export const clock = (m: number): string => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
/** The hours of a day in which nobody is planned. */
export function emptyHours<D extends number | string>(times: { day: D; from: number; until: number }[], day: D): { from: number; until: number }[] {
    const out: { from: number; until: number }[] = [];
    let at = 0;
    for (const t of times.filter((x) => x.day === day).sort((a, b) => a.from - b.from)) {
        if (t.from > at) out.push({ from: at, until: t.from });
        at = Math.max(at, t.until);
    }
    return at < 1440 ? [...out, { from: at, until: 1440 }] : out;
}
export const emptyMinutes = (times: SupportTime[]): number => [1, 2, 3, 4, 5, 6, 7].reduce((n, d) => n + emptyHours(times, d).reduce((m, g) => m + g.until - g.from, 0), 0);
export function emptyWords(gaps: { from: number; until: number }[]): string {
    if (gaps.length === 0) return 'Somebody is there all day and night';
    if (gaps.length === 1 && gaps[0]!.from === 0 && gaps[0]!.until === 1440) return 'Nobody, all day and night';
    return `Nobody ${gaps.map((g) => `${clock(g.from)} to ${clock(g.until)}`).join(', ')}`;
}
/** Where an urgent call goes in the empty hours. */
export function dutyWords(d: CarePlan['duty']): string {
    return d.first === null ? 'Nobody is on call this week. An urgent call goes to all super admins.' : `An urgent call goes to ${d.first}${d.second ? `, then ${d.second}` : ''}, day and night.`;
}
export function careHead(rows: CareRow[], today: string): string {
    const n = rows.filter((r) => careNeeds(r, today).length > 0).length;
    return rows.length === 0 ? 'No hospital has begun yet' : rows.some((r) => r.alarm) ? 'A hospital calls for help' : n === 0 ? 'No hospital waits for us' : n === 1 ? 'One hospital needs you' : `${n} hospitals need you`;
}
