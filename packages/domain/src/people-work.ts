import data from '../people-work.json' with { type: 'json' };

const of = <T>(x: unknown): T => x as T;

/* ---------- People ---------- */
export type LeaveKind = 'yearly' | 'sick' | 'family' | 'parent' | 'study' | 'unpaid' | 'other';
export type LeaveState = 'asked' | 'yes' | 'no' | 'back';
export const leaveKinds = of<Record<LeaveKind, string>>(data.leave.kinds);
export const paperAfterDays = data.leave.paperAfterDays;
export const starterTrainings = data.trainings;
export interface LeaveRow { id: string; personId: string; person: string; kind: LeaveKind; first: string; last: string; days: number; state: LeaveState; words: string; answer: string; cover: string | null; proof: boolean; mine: boolean; /** What still has nobody. */ open: number }
/** Work of somebody who is away. No name of a patient for people who may not see patients. */
export interface CoverLine { id: string; kind: 'visit' | 'round' | 'talk' | 'call' | 'follow'; day: string; time: string; patient: string | null; words: string }
export interface Left { yearly: { of: number; used: number }; sick: { of: number; used: number }; from: string }
export interface StaffRow { id: string; name: string; roles: string; started: string | null; last: string | null; week: number; yearly: number; left: Left; away: string | null; missing: number; papers: number; /** Work after the last day that still has nobody. */ open: number }
export interface Learned { id: string; training: string; person: string; personId: string; day: string; ends: string | null; proof: string; state: 'good' | 'soon' | 'ended' }
export interface Training { id: string; title: string; months: number | null; have: number; need: number; /** Who still has to do it. */ missing: { id: string; name: string }[] }
export interface StaffPaper { id: string; who: string; person: string; kind: string; title: string; ends: string; left: number; state: 'good' | 'soon' | 'ended' }
export interface PeopleBoard {
    numbers: { away: number; asked: number; open: number; renew: number };
    leaves: LeaveRow[]; people: StaffRow[]; trainings: Training[]; learned: Learned[]; papers: StaffPaper[];
    weeks: { labels: string[]; values: number[] }; today: string;
}
export interface MyWork { leaves: LeaveRow[]; left: Left; papers: StaffPaper[]; learned: Learned[]; todo: string[]; today: string; started: string | null }

export const coverWords: Record<CoverLine['kind'], string> = { visit: 'Visit', round: 'Home visit', talk: 'Private talk', call: 'Call back', follow: 'To do for a patient' };
/** Monday to Friday between two days, both counted. A person can correct it. */
export function workDays(first: string, last: string, perWeek = 5): number {
    let n = 0;
    for (let d = Date.parse(`${first}T00:00:00Z`); d <= Date.parse(`${last}T00:00:00Z`); d += 86_400_000) {
        const day = new Date(d).getUTCDay() || 7;
        if (day <= Math.max(perWeek, 1)) n++;
    }
    return n;
}

/* ---------- Calls ---------- */
export type CallAbout = 'book' | 'change' | 'bill' | 'paper' | 'question' | 'other' | 'care' | 'cover';
export const callAbout = of<Record<CallAbout, string>>(data.calls.about);
export const callChoices = of<CallAbout[]>(data.calls.choose);
export type Proof = 'id' | 'file' | 'aid' | 'phone';
export const proofs = of<Record<Proof, string>>(data.calls.proofs);
export type CallTry = 'no' | 'busy' | 'voice' | 'asked';
export const callTries = of<Record<CallTry, string>>(data.calls.tries);
export type CallEnd = 'helped' | 'booked' | 'moved' | 'cancelled' | 'gone' | 'wrong';
export const callEnds = of<Record<CallEnd, string>>(data.calls.ends);
export const triesBeforeGone = data.calls.triesBeforeGone;
/** A missed call has no name: then the number is what a person looks for. */
export const NO_NAME = 'No name yet';
export const callTitle = (c: { name: string; phone: string | null }): string => (c.name === NO_NAME && c.phone ? c.phone.replace(/^(\+27)(\d\d)(\d{3})(\d{4})$/, '0$2 $3 $4') : c.name);
export interface CallRow { id: string; name: string; phone: string | null; about: CallAbout; way: 'in' | 'out' | 'missed'; state: 'open' | 'done'; ended: CallEnd | null; next: string | null; part: string; late: boolean; tries: number; owner: string | null; mine: boolean; at: string }
export interface CallBoard {
    rows: CallRow[]; done: CallRow[]; numbers: { now: number; open: number; today: number; first: number | null };
    days: { labels: string[]; in: number[]; back: number[] }; about: { name: string; value: number }[]; onlyCalls: boolean;
}
export interface CallFile {
    call: CallRow & { words: string; proven: boolean; provenUntil: string | null; wrongs: number; shut: boolean; known: boolean };
    /** Only after the check. */ patient: { name: string; first: string; fileId: string | null } | null;
    visits: { id: string; day: string; time: string; person: string }[];
    lines: { id: string; words: string; note: string; by: string; at: string }[];
    team: { id: string; name: string }[]; number: string; emergency: { title: string; number: string }[]; today: string; last: string; books: boolean; guard: boolean;
}
