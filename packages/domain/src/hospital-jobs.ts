import data from '../hospital-jobs.json' with { type: 'json' };
import type { KitchenList, Tray } from './hospital-day';
import { shortTime } from './bed-board';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type JobGroup = keyof typeof data.groups;
export type RideKind = keyof typeof data.rides;
export type LeftWhy = keyof typeof data.left;
export const jobGroups = data.groups as Record<JobGroup, string>;
export const rideKinds = data.rides as Record<RideKind, string>;
export const leftWhy = data.left as Record<LeftWhy, string>;
export const groupArea: Record<JobGroup, Area> = { carry: 'control', clean: 'day', kitchen: 'store', other: 'centres' };

export interface JobKindRow { id: string; name: string; group: JobGroup; /** A patient is taken somewhere. */ person: boolean; words: string; minutes: number | null }
export interface JobRow {
    id: string; kind: string; group: JobGroup; person: boolean; how: string; state: 'open' | 'taken' | 'going'; mine: boolean; by: string | null; place: string; goal: string; needs: string | null; first: boolean; at: string | null; /** Planned for later. */ later: boolean; /** This person has no bed here any more. */ gone: boolean; minutes: number; late: boolean;
    /** Only for whoever has the job. */ who: { name: string; born: string } | null; back: { words: string | null; by: string } | null; asker: string; asked: string;
}
export interface JobBoard { at: string; rows: JobRow[]; kinds: JobKindRow[]; clean: number; people: { id: string; name: string; place: string }[]; done: { today: number; middle: number | null }; chart: { labels: string[]; done: number[]; minutes: number[] }; byKind: { name: string; value: number }[]; can: { ask: boolean; do: boolean; setup: boolean; clean: boolean; trays: boolean } }
export interface LeaveReasonRow { id: string; name: string; who: string; active: boolean }
export interface JobSetupPage { kinds: JobKindRow[]; reasons: LeaveReasonRow[] }
export interface TrayRow extends Tray { tray: { kind: 'brought' | 'left'; why: string | null; by: string; at: string } | null }
export interface TrayPage extends Omit<KitchenList, 'rows'> { rows: TrayRow[] }
export interface LeaveRow {
    id: string; name: string; number: string | number; place: string; ward: string; may: string | null; waits: number | null; likely: string | null; /** Null: not used here. */ paper: 'none' | 'signed' | 'given' | null; medicines: boolean | null;
    ride: { kind: RideKind; words: string | null; at: string | null; by: string } | null; jobs: { kind: string; state: string }[]; holds: { id: string; name: string; who: string; words: string | null; by: string; at: string; minutes: number }[];
}
export interface LeavePage { at: string; today: string; rows: LeaveRow[]; elsewhere: number; reasons: LeaveReasonRow[]; kinds: JobKindRow[]; gone: number; why: { name: string; people: number; hours: number }[]; chart: { labels: string[]; hours: number[]; people: number[] }; can: { write: boolean; ask: boolean; setup: boolean; paper: boolean } }

export const jobGoes = (r: JobRow): string => [r.place, r.goal].filter(Boolean).join(' to ');
export function jobTime(r: JobRow): string {
    if (r.later) return `Not before ${r.at!.slice(11)}`;
    if (r.state === 'open') return `Waits ${shortTime(r.minutes)}`;
    return r.mine ? (r.state === 'going' ? 'You are on the way' : 'You have it') : `${r.by} has it`;
}
export function jobsHead(rows: JobRow[], does: boolean): { title: string; text: string } {
    const mine = rows.filter((r) => r.mine).length;
    const open = rows.filter((r) => r.state === 'open' && !r.later);
    if (does && mine > 0) return { title: mine === 1 ? 'You have one job' : `You have ${mine} jobs`, text: open.length === 0 ? 'Nothing else waits.' : `${open.length} more ${open.length === 1 ? 'waits' : 'wait'}.` };
    if (open.length === 0) return { title: 'Nothing waits', text: 'New jobs come by themselves.' };
    const first = open.filter((r) => r.first).length;
    return { title: open.length === 1 ? '1 job waits' : `${open.length} jobs wait`, text: first > 0 ? `${first} of them cannot wait.` : 'The one that waits longest is on top.' };
}

/** What stands before this person can go. Parts that are not used here are not named. */
export function leaveOpen(r: LeaveRow): string[] {
    return [r.paper === 'none' && 'Page for home is not signed', r.paper === 'signed' && 'Page for home is not given yet', r.medicines === false && 'No medicine list for home', r.ride === null && 'Nobody knows how this person comes home'].filter((x): x is string => typeof x === 'string');
}
export function leaveLook(r: LeaveRow): { area: Area; words: string } {
    if (r.holds.length > 0) return { area: 'store', words: r.holds.length === 1 ? 'Something holds back' : `${r.holds.length} things hold back` };
    const open = leaveOpen(r).length;
    if (open > 0) return { area: 'day', words: open === 1 ? '1 thing is open' : `${open} things are open` };
    return r.may ? { area: 'money', words: 'Can go' } : { area: 'centres', words: 'Prepared. A doctor says when' };
}
/** Who may go or will soon. The others are found with one tap. */
export const leavesSoon = (r: LeaveRow, today: string): boolean => r.may !== null || r.holds.length > 0 || r.ride !== null || (r.likely !== null && r.likely <= nextDay(today));
export const leaveOrder = (all: LeaveRow[]): LeaveRow[] => [...all].sort((a, b) => Number(b.may !== null) - Number(a.may !== null) || (b.waits ?? 0) - (a.waits ?? 0) || (a.likely ?? '9').localeCompare(b.likely ?? '9') || a.place.localeCompare(b.place, undefined, { numeric: true }));
export function leaveHead(rows: LeaveRow[]): { title: string; text: string } {
    const may = rows.filter((r) => r.may !== null);
    const held = may.filter((r) => r.holds.length > 0 || leaveOpen(r).length > 0).length;
    if (may.length === 0) return { title: 'Nobody may go yet', text: 'Prepare whoever goes tomorrow.' };
    return { title: may.length === 1 ? '1 person may go' : `${may.length} people may go`, text: held === 0 ? 'Nothing is open for them.' : held === may.length && held > 1 ? 'For all of them something is still open.' : `For ${held} of them something is still open.` };
}
function nextDay(d: string): string { const x = new Date(`${d}T12:00:00Z`); x.setUTCDate(x.getUTCDate() + 1); return x.toISOString().slice(0, 10); }

/** Bring it, ask first, never, or nobody wants one. */
export const trayStep = (t: Tray): 'bring' | 'ask' | 'stop' | 'none' => (t.state === 'nothing' ? 'stop' : t.state === 'no' && !t.late ? 'none' : t.state !== 'dish' || t.same.length > 0 || t.late ? 'ask' : 'bring');
export function trayCounts(rows: TrayRow[]): { open: number; brought: number; left: number; stop: number } {
    return { open: rows.filter((r) => !r.tray && ['bring', 'ask'].includes(trayStep(r))).length, brought: rows.filter((r) => r.tray?.kind === 'brought').length, left: rows.filter((r) => r.tray?.kind === 'left').length, stop: rows.filter((r) => trayStep(r) === 'stop').length };
}
