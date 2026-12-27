import type { ScriptItem } from './script';
import data from '../repeat.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type AskState = keyof typeof data.answers;
export type ParcelState = keyof typeof data.parcels;
export type MissKey = keyof typeof data.misses;
export type Bringer = keyof typeof data.bringers;
/** What a patient can do for one medicine. */
export type Can = 'ask' | 'left' | 'visit' | 'newer' | 'old' | 'stopped';
export const { answers, parcels, misses, bringers } = data;
export const repeatRules = { answerDays: data.answerDays, keepDays: data.keepDays, carryMinutes: data.carryMinutes, mostEvery: data.mostEvery };

export interface AskRow { id: string; patient: string; patientId: string; script: string; number: number; day: string; names: string[]; /** What has changed. Null: nothing, says the patient. */ words: string | null; state: AskState; answer: string | null; newId: string | null; at: string; until: string; late: boolean; by?: string }
export interface ParcelRow { id: string; script: string; number: number; patient: string; pharmacy: string; phone: string; state: ParcelState; way: 'counter' | 'home'; bringer: string; since: string; end: string; noCode: string; late: boolean }
export interface EmptyRow { script: string; number: number; patient: string; patientId: string; phone: string; due: string; days: number }
export interface RepeatBoard {
    may: { write: boolean; come: boolean }; answerDays: number; asks: AskRow[]; answered: AskRow[]; parcels: ParcelRow[]; empty: EmptyRow[];
    numbers: { open: number; asked: number; answered: number | null; ready: number | null; handed: number; parcels: number; late: number }; months: { labels: string[]; a: number[]; b: number[] }; ends: { name: string; value: number }[];
}
/** The question of a patient, above the form of a new prescription. */
export interface AskStart { id: string; words: string | null; names: string[]; /** What stood on the old one, to change and to sign. */ items: ScriptItem[] }
export interface MyAsk { state: AskState; answer: string | null; until: string; names: string[] }
export interface MyParcel { state: ParcelState; way: 'counter' | 'home'; pharmacy: string; phone: string; bringer: string; since: string; receiver: string; taker: string; why: string; /** Only the patient sees it. */ code: string; names: string[] }
export interface MyRepeat { link: string; /** Null: the centre does not have it. */ repeat: { can: Can; due: string | null }[] | null; asked: MyAsk | null; parcel: MyParcel | null }
export interface PharmacyParcel { state: ParcelState; way: 'counter' | 'home'; cold: boolean; since: string; receiver: string; bringer: { name: string; kind: Bringer } | null; why: string; locked: boolean; carry: string; picture: string; items: string[] }
export interface PharmacyNext { on: boolean; lines: { due: string | null; held: number }[]; parcel: PharmacyParcel | null }
export interface DropPage { state: ParcelState; pharmacy: string; phone: string; cold: boolean; bringer: string; receiver: string | null; locked: boolean }

const looks: Record<ParcelState, Area> = { ready: 'centres', sent: 'setup', miss: 'support', done: 'money', back: 'control' };
export const parcelArea = (p: { state: ParcelState; late?: boolean }): Area => (p.late ? 'support' : looks[p.state]);
const answerLooks: Record<AskState, Area> = { open: 'day', yes: 'money', no: 'store', come: 'support', off: 'control' };
export const answerArea = (a: { state: AskState; late?: boolean }): Area => (a.late ? 'support' : answerLooks[a.state]);

/** 482 913 is easier to say than 482913. */
export const spoken = (code: string): string => `${code.slice(0, 3)} ${code.slice(3)}`;

/** What the centre should look at first. */
export function repeatHead(b: RepeatBoard): { title: string; note: string } {
    const late = b.asks.filter((a) => a.late).length;
    if (late > 0) return { title: late === 1 ? 'One patient waits too long' : `${late} patients wait too long`, note: `You promise an answer in ${b.answerDays} working days. Somebody may have no medicine left.` };
    if (b.asks.length > 0) return { title: b.asks.length === 1 ? 'One patient waits for an answer' : `${b.asks.length} patients wait for an answer`, note: 'Yes is a new prescription with your signature. No, or come first, needs a word.' };
    if (b.numbers.late > 0) return { title: b.numbers.late === 1 ? 'One parcel was not handed over' : `${b.numbers.late} parcels were not handed over`, note: 'Call the patient, or the pharmacy.' };
    if (b.empty.length > 0) return { title: b.empty.length === 1 ? 'One patient has not collected the next one' : `${b.empty.length} patients have not collected the next one`, note: 'The day that the doctor wrote is over. Maybe a call helps.' };
    return { title: 'Nobody waits', note: 'New questions of patients stand here at once.' };
}

/** What stands to the pharmacist before giving something too early. Empty: it is fine. */
export const tooEarly = (due: string | null, today: string): boolean => due !== null && today < due;

/** What the patient should see first: something at the door, then ready, an answer, what can be collected, what can be asked for. */
export function myOrder(s: { code: string } & MyRepeat): number {
    const p = s.parcel?.state;
    const a = s.asked?.state;
    return p === 'sent' ? 0 : p === 'miss' ? 1 : p === 'ready' ? 2 : a === 'come' || a === 'no' ? 3 : a === 'open' ? 4 : p === 'done' || p === 'back' ? 5 : s.code ? 6 : s.repeat?.some((r) => r.can === 'ask') ? 7 : 8;
}
