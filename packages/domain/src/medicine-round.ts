import type { NextToGive } from './ward-ease';
import type { AllergyNote } from './hospital-day';
import type { MedicineWords } from './stay-medicines';
import type { CupboardStock } from './ward-stock';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';

/** due: the time has come. late, missed: only by the signed minutes of the hospital. ready: prepared, a second person looks. */
export type SlotState = 'soon' | 'due' | 'late' | 'missed' | 'ready' | 'given' | 'refused' | 'not';
export type GiveKind = 'given' | 'refused' | 'not' | 'later';
export type WhyNot = 'away' | 'sick' | 'none' | 'mouth' | 'doctor' | 'other';
/** What needs words of a person before it is written down. */
export type GiveNeed = 'allergy' | 'mouth' | 'early' | 'after' | 'scan';
export interface GiveSlot { due: string; state: SlotState; /** Minutes since the time. Below zero: still to come. */ minutes: number; /** Somebody said that it comes later. */ later: string | null }
export interface RoundSlot extends GiveSlot { medicine: string; title: string; how: string; /** A doctor has to do something first. */ closed?: 'asked' | 'unsigned' | null }
export interface RoundRow { id: string; name: string; place: string | null; ward: string; nurse: string | null; mine: boolean; /** May have nothing by mouth. */ nothing: boolean; slots: RoundSlot[] }
export interface RoundRule { id: string; source: string; early: number | null; late: number | null; missed: number | null; schedules: string[]; words: string[]; by: string; made: string; at: string; signed: { by: string; at: string } | null }
export interface RoundCan { give: boolean; rule: boolean; sign: boolean }
export interface RoundReady { id: string; stay: string; name: string; place: string | null; medicine: string; by: string; mine: boolean; at: string; second: string | null }
export interface GivingBoard {
    at: string; me: string; elsewhere: number; scans: boolean; rule: RoundRule | null; /** Rules of others that wait for a signature. */ drafts: number; rows: RoundRow[]; ready: RoundReady[];
    day: { given: number; refused: number; not: number; scanned: number; alone: number }; chart: { labels: string[]; given: number[]; not: number[]; /** Nobody wrote anything. */ open: number[] }; can: RoundCan;
}
export interface GiveLine extends MedicineWords {
    id: string; two: boolean; inTheWay: ('allergy' | 'mouth')[]; closed: 'asked' | 'unsigned' | null; last: { at: string; by: string } | null;
    need: { given: number; most: number | null; last: string | null; /** Null: possible now. */ next: string | null } | null; slots: GiveSlot[];
}
export interface GiveRow {
    id: string; title: string; how: string; kind: GiveKind; why: WhyNot | null; words: string | null; amount: string | null; due: string | null; at: string; written: string; by: string; made: string; mine: boolean; two: boolean; second: string | null; scanned: boolean; batch: string; taken: boolean;
    reasons: Partial<Record<GiveNeed | 'alone', string>>; undone: { by: string; at: string; words: string } | null;
}
export interface GiveSheet {
    /** Who waits for a medicine next. Null: nobody, or not here. */ next?: NextToGive | null;
    id: string; open: boolean; patient: { id: string; name: string; birthDate: string; age: number; number: number }; place: string | null; at: string; me: string; allergies: AllergyNote[]; nothing: { words: string | null } | null; scans: boolean; rule: RoundRule | null;
    lines: GiveLine[]; loose: RoundSlot[]; /** Older than a day, and nobody wrote anything. */ old: number; ready: GiveRow[]; gives: GiveRow[]; cupboards: { id: string; name: string; locked: boolean; stock: CupboardStock[] }[]; can: RoundCan;
}
export interface GivingRules { me: string; can: RoundCan; rules: RoundRule[] }

export const slotLook: Record<SlotState, { area: Area; words: string }> = {
    soon: { area: 'centres', words: 'Later' }, due: { area: 'day', words: 'Now' }, late: { area: 'store', words: 'Late' }, missed: { area: 'store', words: 'Missed' }, ready: { area: 'control', words: 'Prepared' },
    given: { area: 'money', words: 'Given' }, refused: { area: 'setup', words: 'Refused' }, not: { area: 'setup', words: 'Not given' },
};
export const whyNot: Record<WhyNot, string> = { away: 'Is not here', sick: 'Is sick or vomits', none: 'The medicine is not here', mouth: 'Nothing by mouth', doctor: 'A doctor said no', other: 'Something else' };
export const whyWords = (w: WhyNot): boolean => w === 'doctor' || w === 'other';
export const needWords: Record<GiveNeed, { title: string; ask: string }> = {
    allergy: { title: 'The same word stands in the allergies', ask: 'Which doctor did you ask, and what was said?' }, mouth: { title: 'Nothing by mouth for this patient', ask: 'Who allowed it?' }, early: { title: 'It is not time yet', ask: 'Why is it given earlier?' },
    after: { title: 'Written down later', ask: 'Why is it written down later?' }, scan: { title: 'Band and box were not both scanned', ask: 'Why not?' },
};
export const openSlot = (s: Pick<GiveSlot, 'state'>): boolean => s.state === 'due' || s.state === 'late' || s.state === 'missed';
export const isLateSlot = (s: Pick<GiveSlot, 'state'>): boolean => s.state === 'late' || s.state === 'missed';

const long = (m: number): string => m < 60 ? `${m} min` : m % 60 === 0 ? `${m / 60} h` : `${Math.floor(m / 60)} h ${m % 60} min`;
/** Only the time that went by. If it is late, the hospital says. */
export const sinceWords = (minutes: number): string => minutes === 0 ? 'now' : minutes > 0 ? `${long(minutes)} ago` : `in ${long(-minutes)}`;
/** "08:00", and with the day when it is not today. */
export const dueTime = (due: string, now: string): string => due.slice(0, 10) === now.slice(0, 10) ? due.slice(11, 16) : due.slice(0, 10) < now.slice(0, 10) ? `yesterday ${due.slice(11, 16)}` : `tomorrow ${due.slice(11, 16)}`;

/** Who has something now, the longest wait first. */
export const roundNow = (rows: RoundRow[]): RoundRow[] => rows.filter((r) => r.slots.some(openSlot)).sort((a, b) => Math.max(...b.slots.map((s) => s.minutes)) - Math.max(...a.slots.map((s) => s.minutes)));
/** What comes, by the hour. */
export function roundHours(rows: RoundRow[]): { hour: string; people: { row: RoundRow; slots: RoundSlot[] }[] }[] {
    const hours = [...new Set(rows.flatMap((r) => r.slots.filter((s) => s.state === 'soon').map((s) => s.due.slice(0, 13))))].sort();
    return hours.map((hour) => ({ hour, people: rows.map((row) => ({ row, slots: row.slots.filter((s) => s.state === 'soon' && s.due.startsWith(hour)) })).filter((p) => p.slots.length > 0) }));
}
export function givingHead(rows: RoundRow[], ready: RoundReady[]): { title: string; text: string } {
    const now = rows.flatMap((r) => r.slots.filter(openSlot));
    const people = roundNow(rows).length;
    const late = now.filter(isLateSlot).length;
    const second = ready.filter((r) => !r.mine && r.second === null).length;
    const text = [late > 0 && `${late} ${late === 1 ? 'is' : 'are'} late.`, second > 0 && `${second} ${second === 1 ? 'waits' : 'wait'} for you as the second person.`].filter(Boolean).join(' ');
    if (now.length === 0) return { title: second > 0 ? 'A colleague needs a second pair of eyes' : 'Nothing to give now', text: text || 'What comes next stands below.' };
    return { title: `${now.length} to give now, ${people} ${people === 1 ? 'patient' : 'patients'}`, text: text || 'Open a patient. Then the band, then the box.' };
}

/** What a person has to write about, as the server will ask it too. */
export function givingNeeds(l: Pick<GiveLine, 'inTheWay'>, slot: Pick<GiveSlot, 'minutes'> | null, how: { scans: boolean; scanned: boolean; after: boolean }, rule: Pick<RoundRule, 'early'> | null): GiveNeed[] {
    return [...l.inTheWay, ...(how.after ? ['after' as const] : slot !== null && -slot.minutes > (rule?.early ?? 0) ? ['early' as const] : []), ...(how.scans && !how.scanned ? ['scan' as const] : [])];
}
/** The time that a tap means: the oldest open one of today, else the next. */
export const nextSlot = (slots: GiveSlot[]): GiveSlot | null => slots.find(openSlot) ?? slots.find((s) => s.state === 'soon') ?? null;
/** First what is open, then what comes. Stopped by a question comes last, it cannot be given anyway. */
export const lineOrder = (lines: GiveLine[]): GiveLine[] => [...lines].sort((a, b) => rank(a) - rank(b));
const rank = (l: GiveLine): number => (l.slots.some(openSlot) ? 0 : l.need ? 2 : l.slots.some((s) => s.state === 'soon') ? 1 : 3) + (l.closed ? 4 : 0);

export const closedWords: Record<'asked' | 'unsigned', { title: string; text: string }> = {
    asked: { title: 'Stop. The pharmacist waits for an answer', text: 'A doctor has to answer first.' }, unsigned: { title: 'Stop. The signature does not fit', text: 'Do not give it. Call the doctor.' },
};
export function giveSays(g: GiveRow): string {
    if (g.kind === 'given') return g.amount ? `Given, ${g.amount}` : 'Given';
    if (g.kind === 'refused') return g.words ? `Refused: ${g.words}` : 'Refused';
    if (g.kind === 'later') return `Later: ${g.words}`;
    return `Not given: ${[g.why && whyNot[g.why], g.words].filter(Boolean).join('. ')}`;
}
export const ruleSays = (r: RoundRule): string[] => [
    r.early === null ? 'Any time before the hour needs a reason' : `Up to ${r.early} minutes before needs no reason`, r.late === null ? 'Nothing is called late' : `Late after ${r.late} minutes`, r.missed === null ? 'Nothing is called missed' : `Missed after ${r.missed} minutes`,
    r.schedules.length + r.words.length === 0 ? 'No medicine needs a second person' : `A second person for: ${[...r.schedules.map((s) => `Schedule ${s}`), ...r.words].join(', ')}`,
];
/** Rows of the paper: what is open, and the hours until somebody prints again. */
export const paperSlots = (l: Pick<GiveLine, 'slots'>): GiveSlot[] => l.slots.filter((s) => openSlot(s) || s.state === 'soon' || s.state === 'ready');
