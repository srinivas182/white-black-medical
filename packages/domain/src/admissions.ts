import type { SpecialPatient } from './specialists';
import type { BandSize } from './ward-access';
import data from '../wards.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type PermissionState = 'asked' | 'yes' | 'part' | 'no';
export type BandState = 'yes' | 'unknown' | 'none';
export type DepositWay = 'cash' | 'card' | 'bank_transfer';
export const permissionStates = data.permissions as Record<PermissionState, string>;
export const documents = data.documents as Record<string, string>;
export const depositWays: Record<DepositWay, string> = { cash: 'Cash', card: 'Card', bank_transfer: 'Bank transfer' };

export interface Stands { state: PermissionState; /** The days are over. */ late: boolean }
export interface AdmissionRow { kind: 'plan' | 'stay'; id: string; name: string; number: number; state: 'comes' | 'here' | 'gone'; day: string; place: string | null; /** Null: not here yet. */ band: BandState | null; /** Has a medical aid. */ aid: boolean; permission: Stands | null; asked: number; held: number; things: number }
export interface AdmissionCan { admit: boolean; permission: boolean; deposit: boolean; cash: boolean; bills: boolean; setup: boolean; plan: boolean }
export interface AdmissionBoard { rows: AdmissionRow[]; /** People of other wards. Not named. */ elsewhere: number; today: string; chart: { labels: string[]; with: number[]; without: number[] }; can: AdmissionCan }
export interface MoneyLine { id: string; number: number; way: string; cents: number; /** To a bill, or back from one. */ bill: boolean; note: string | null; by: string; at: string }
export interface KeptThing { id: string; what: string; kept: string; by: string; witness: string; at: string; back: { to: string; by: string; witness: string | null; at: string } | null }
export interface AdmissionFile {
    id: string; patient: SpecialPatient; state: 'comes' | 'here' | 'gone' | 'off'; stay: string | null; number: number | null; plan: string | null; day: string; aid: { name: string; number: string } | null; stands: Stands | null;
    permissions: { id: number; state: PermissionState; number: string | null; until: string | null; days: number | null; who: string | null; words: string | null; by: string; at: string }[];
    asks: { id: number; cents: number; words: string | null; by: string; at: string }[]; /** What the own rule of the hospital proposes. Null: no rule. */ proposal: { /** Null: there is no estimate yet. */ cents: number | null; percent: number | null } | null; money: MoneyLine[]; held: Partial<Record<DepositWay, number>>; bills: { id: string; number: number; open: number }[];
    bands: { id: string; code: string; known: boolean; fits: string[]; told: 'patient' | 'other' | 'nobody'; words: string | null; by: string; at: string; ended: string | null; why: string | null }[];
    things: KeptThing[]; team: { id: string; name: string }[]; can: AdmissionCan; today: string;
}
export interface BandPaper { id: string; centre: string; known: boolean; name: string; born: string; file: number; code: string; /** The same code as a square. */ picture: string; size: BandSize }

/** Read aloud and typed in three parts. */
export const shownBand = (code: string): string => `${code.slice(0, 3)} ${code.slice(3, 6)} ${code.slice(6)}`;
export const heldAll = (held: Partial<Record<DepositWay, number>>): number => Object.values(held).reduce((a, b) => a + b, 0);

/** Everything that is open for one person, the most important first. */
export function admissionLooks(r: Pick<AdmissionRow, 'state' | 'band' | 'aid' | 'permission' | 'asked' | 'held' | 'things'>): { area: Area; words: string }[] {
    const looks: { area: Area; words: string }[] = [];
    if (r.state === 'gone') {
        if (r.things > 0) looks.push({ area: 'support', words: r.things === 1 ? 'Give 1 thing back' : `Give ${r.things} things back` });
        if (r.held > 0) looks.push({ area: 'support', words: 'A deposit is still here' });
        return looks;
    }
    if (r.band === 'none') looks.push({ area: 'support', words: 'No band' });
    if (r.band === 'unknown') looks.push({ area: 'support', words: 'Not known who it is' });
    if (r.permission?.state === 'no') looks.push({ area: 'support', words: 'Medical aid said no' });
    else if (r.permission?.late) looks.push({ area: 'support', words: 'Permission is over' });
    else if (r.permission?.state === 'asked') looks.push({ area: 'day', words: 'Medical aid: no answer' });
    else if (r.aid && !r.permission) looks.push({ area: 'day', words: 'Medical aid: not asked' });
    if (r.asked > r.held) looks.push({ area: 'day', words: r.held > 0 ? 'Deposit: a part' : 'Deposit: open' });
    return looks;
}

export function standsWords(s: Stands | null, aid: boolean): { area: Area; words: string } {
    if (!s) return aid ? { area: 'day', words: 'Nobody has asked yet' } : { area: 'control', words: 'No medical aid' };
    if (s.late) return { area: 'support', words: 'The days are over. Ask again' };
    return { asked: { area: 'day' as const, words: 'No answer yet' }, yes: { area: 'money' as const, words: 'Said yes' }, part: { area: 'day' as const, words: 'Said yes for a part' }, no: { area: 'support' as const, words: 'Said no' } }[s.state];
}
