type Area = 'centres' | 'control' | 'support' | 'store' | 'money' | 'day' | 'setup';
/** booklet: somebody first has to copy the Road to Health booklet. gone: over before the programme began, or ended with it. */
export type PlanState = 'ahead' | 'due' | 'late' | 'booklet' | 'done' | 'skip' | 'gone' | 'ended';
export interface PlanRow {
    id: string; patientId: string; patient: string; number: number; phone: string | null; kind: string; title: string; area: Area; step: string; /** Other steps that are open too. */ more: number; due: string;
    state: PlanState; /** Days after the last good day. */ days: number; lost: boolean; booked: string | null; called: { words: string; at: string; by: string } | null;
}
export interface PlanBoard {
    rows: PlanRow[]; numbers: { on: number; due: number; late: number; booklet: number; lost: number; booked: number; /** Percent. Null: nothing done yet. */ inTime: number | null };
    weeks: { labels: string[]; values: number[] }; months: { labels: string[]; inTime: number[]; after: number[] }; full: boolean; kinds: { key: string; title: string; area: Area; value: number }[]; calls: Record<string, string>;
    approved: Approved | null; version: string; lostAfter: number;
}
export interface Approved { by: string; on: string }
export interface Source { title: string; url: string }
export interface PlanWho { id: string; name: string; number: number; age: number; birthDate: string; phone: string | null; messages: string | null }
export interface PlanKind { key: string; title: string; area: Area; base: string; about: string; remind: boolean; app: boolean; sources: Source[]; steps: string[]; tasks: { key: string; title: string; months: number[]; first: number }[] }
export interface PlanShort { id: string; title: string; area: Area; state: PlanState; next: string | null }
export interface PlanForm { patient: PlanWho; young: boolean; on: string[]; plans: PlanShort[]; approved: Approved | null; version: string; kinds: PlanKind[] }
export type DoseHow = 'here' | 'before' | 'not';
export interface DoseRow { key: string; title: string; /** What the schedule says against it today. */ fits: string | null; /** There is no way around it. */ stop: boolean; how: DoseHow | null; day: string | null; batch: string; why: string }
export interface PlanStep { id: string; title: string; every: number; from: string; due: string; late: string; state: PlanState; done: string | null; by: string | null; words: string; doses: DoseRow[] }
export interface PlanFile {
    id: string; kind: string; title: string; area: Area; about: string; sources: Source[]; version: string; approved: Approved | null; patient: PlanWho; state: 'on' | 'ended'; ended: { title: string; words: string; at: string | null } | null;
    base: string; baseTitle: string; /** The birth date that stands in the file now, when it is another one. */ moved: string | null; ready: boolean; counts: boolean; agreed: { by: 'patient' | 'parent' | 'carer'; because: string };
    remind: boolean; inApp: boolean; /** There is a phone and a yes to reminders. */ mayWrite: boolean; booked: string | null; steps: PlanStep[]; stock: { id: string; name: string; batch: string; left: number }[] | null;
    whys: Record<string, string>; calls: Record<string, string>; stops: { key: string; title: string; quiet: boolean }[]; lines: { id: number; kind: string; words: string; by: string; at: string }[];
}
/** What a patient sees. */
export interface MyPlan { id: string; who: string; centre: string; centreId: string; title: string; area: Area; booked: string | null; done: number; all: number | null; steps: { id: string; title: string; day: string; state: PlanState }[] }

export const stateWords: Record<PlanState, string> = { ahead: 'Later', due: 'Due now', late: 'Late', booklet: 'Copy the booklet', done: 'Done', skip: 'Left out', gone: 'Not needed', ended: 'Ended' };
export const stateArea: Record<PlanState, Area> = { ahead: 'centres', due: 'day', late: 'support', booklet: 'control', done: 'money', skip: 'setup', gone: 'setup', ended: 'setup' };
export const yesWords = { patient: 'The patient', parent: 'A parent or guardian', carer: 'Somebody who may decide' } as const;
export const everyWords = (months: number): string => (months === 12 ? 'Once a year' : months === 1 ? 'Each month' : `Every ${months} months`);
export const lineWords: Record<string, string> = { started: 'Began', booklet: 'Copied the booklet', done: 'Done', back: 'Taken back', skipped: 'Left out', moved: 'Moved', counted: 'Counted again', called: 'Called', told: 'Reminder sent', phone: 'Messages', ended: 'Ended' };

/** Never a word that blames. */
export function lateWords(days: number): string {
    if (days <= 0) return 'In time';
    if (days < 14) return `${days} ${days === 1 ? 'day' : 'days'} over`;
    if (days < 60) return `${Math.round(days / 7)} weeks over`;
    return `${Math.round(days / 30)} months over`;
}
/** For the patient: soft, because life gets in the way. */
export const myStateWords = (state: PlanState): string => ({ done: 'Done', due: 'It is time now', late: 'You can still come' } as Partial<Record<PlanState, string>>)[state] ?? 'Later';
/** Rows that fit a filter, the latest first as they come. */
export function planRows(rows: PlanRow[], only: 'all' | 'late' | 'due' | 'booklet' | 'call', kind: string): PlanRow[] {
    return rows.filter((r) => (!kind || r.kind === kind) && (only === 'all' || (only === 'call' ? r.state === 'late' && !r.booked : r.state === only)));
}
