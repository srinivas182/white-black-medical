import type { AnswerKind, ClaimState, Problem, ProblemKey } from './claims';
import { stops } from './claims';
import type { PaperKind } from './proof';

type Area = 'centres' | 'day' | 'money' | 'support' | 'control' | 'setup' | 'store';
export type StayPart = 'nights' | 'theatre' | 'implants' | 'other';
export const stayParts: Record<StayPart, string> = { nights: 'Nights', theatre: 'Time in the theatre', implants: 'Stays in the body', other: 'All the rest' };
export interface PartSum { part: StayPart; asked: number; paid: number }
export interface StayClaimRow {
    id: string; patient: string; stay: number; bill: number; scheme: string; /** The last day of the stay. */ day: string; cents: number; state: ClaimState; /** Null: nobody is named. */ doctor: string | null; confirmed: boolean;
    problems: ProblemKey[]; /** Until it has to be sent. */ days: number; answer: AnswerKind | null; paid: number; said: number | null;
}
export interface StayClaimBoard { rows: StayClaimRow[]; parts: PartSum[]; may: { work: boolean }; /** Things on the price list without a code. */ codes: number }
export type PaperThere = { state: 'there' | 'part' | 'missing' | 'none'; have: number; all: number };
export type StayPaper = Extract<PaperKind, 'stay' | 'theatre' | 'implants' | 'opnote' | 'home'>;
export interface StayImplant { id: string; name: string; amount: number; unit: string; batch: string; serial: string; vendor: string | null; settled: boolean }
export interface StayTime { stay: number; from: string | null; left: string | null; nights: number; state: 'none' | 'no' | 'open' | 'over' | 'today' | 'tomorrow' | 'ok'; /** The last day that the medical aid gave. */ until: string | null; number: string; /** The number on the claim. */ typed: string }
export interface StayClaimFile {
    id: string; bill: number; billStay: string; state: ClaimState; confirmed: boolean; cents: number; paid: number; scheme: string; patient: { id: string; name: string; number: number; birthDate: string }; died: boolean; today: string; until: string; days: number;
    doctor: string | null; doctors: { id: string; name: string; operated: boolean }[]; problems: Problem[]; time: StayTime; operations: { id: string; day: string; signed: boolean; implants: StayImplant[] }[]; papers: Record<StayPaper, PaperThere>; /** Papers and letters are open here. */ proof: boolean;
    lines: { part: StayPart; name: string; count: number; cents: number }[]; answer: { kind: AnswerKind; day: string; cents: number; words: string; parts: PartSum[]; short: { name: string; missing: number; words: string }[] } | null; may: { work: boolean };
}
export interface StayCodesPage { items: { id: string; name: string; unit: string; code: string }[] }

export type StayClaimFilter = 'todo' | 'sent' | 'short' | 'all';
const isShort = (r: Pick<StayClaimRow, 'answer'>) => r.answer === 'less' || r.answer === 'none' || r.answer === 'needs';
export const stayClaimShown = (rows: StayClaimRow[], f: StayClaimFilter): StayClaimRow[] =>
    rows.filter((r) => f === 'all' || (f === 'todo' ? r.state === 'open' || r.state === 'ready' : f === 'short' ? r.state === 'given' && isShort(r) : (r.state === 'given' || r.state === 'going') && r.answer === null));

const answers: Record<AnswerKind, { area: Area; words: string }> = { paid: { area: 'money', words: 'Pays all of it' }, less: { area: 'store', words: 'Pays a part' }, none: { area: 'support', words: 'Pays nothing' }, needs: { area: 'day', words: 'Wants to know more' } };
/** One word for where it is, and whose turn it is. */
export function stayClaimSays(r: Pick<StayClaimRow, 'state' | 'doctor' | 'confirmed' | 'problems' | 'answer'>): { area: Area; words: string } {
    if (r.answer && r.state === 'given') return answers[r.answer];
    if (r.state === 'given') return { area: 'centres', words: 'The medical aid has it' };
    if (r.state === 'going') return { area: 'setup', words: 'On its way' };
    if (r.state === 'ready') return { area: 'money', words: 'Ready to send' };
    if (r.state !== 'open') return { area: 'control', words: 'No claim' };
    if (r.doctor === null) return { area: 'support', words: 'Name a doctor' };
    if (!r.confirmed) return { area: 'day', words: 'The doctor confirms the codes' };
    const n = stops(r.problems.map((key) => ({ key, about: '' }))).length;
    return n > 0 ? { area: 'support', words: `${n} to repair` } : { area: 'money', words: 'Look, then finish it' };
}

export function stayClaimHead(rows: StayClaimRow[]): { title: string; text: string } {
    const open = stayClaimShown(rows, 'todo');
    const late = open.filter((r) => r.days <= 30).length;
    if (open.length === 0) return { title: 'Every claim of a stay is sent', text: 'New ones come here when the bill of a stay is closed.' };
    return { title: open.length === 1 ? '1 claim of a stay is not sent yet' : `${open.length} claims of stays are not sent yet`, text: late === 0 ? 'None of them is in a hurry.' : late === 1 ? 'One has 30 days or less.' : `${late} have 30 days or less.` };
}

/** Compares the days of the stay with the yes. It never says what a medical aid will pay. */
export function daysSay(t: StayTime): { area: Area; words: string } {
    if (t.state === 'none') return { area: 'store', words: 'No yes of the medical aid stands on this stay.' };
    if (t.state === 'no') return { area: 'support', words: 'The medical aid said no.' };
    if (t.until === null || t.left === null) return { area: 'centres', words: 'There is a yes, without a last day.' };
    const over = Math.round((Date.parse(t.left) - Date.parse(t.until)) / 86_400_000);
    return over <= 0 ? { area: 'money', words: 'The stay was not longer than the yes.' } : { area: 'support', words: over === 1 ? 'The stay was 1 day longer than the yes.' : `The stay was ${over} days longer than the yes.` };
}

export const paperSays: Record<PaperThere['state'], { area: Area; words: string }> = { there: { area: 'money', words: 'Is there' }, part: { area: 'store', words: 'Not complete' }, missing: { area: 'support', words: 'Is missing' }, none: { area: 'control', words: 'Not in this stay' } };
/** The part of the whole that was paid. Null: nothing was asked for. */
export const paidShare = (p: Pick<PartSum, 'asked' | 'paid'>): number | null => (p.asked === 0 ? null : Math.round((100 * p.paid) / p.asked));
