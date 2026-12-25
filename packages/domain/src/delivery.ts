import rules from '../delivery.json' with { type: 'json' };

export type Duty = 'warehouse' | 'driver' | 'technician';
export type Fault = 'missing' | 'broken';
export type CheckAnswer = 'ok' | 'no' | 'not';
export type Paid = 'cash' | 'card' | 'later';
export interface SetupCheck { key: string; title: string; note: string; must: boolean; only?: string }

export const deliveryRules = rules;
export const duties = rules.duties as { key: Duty; title: string; note: string; area: 'store' | 'centres' | 'money' }[];
export const dutyTitle = (key: Duty): string => duties.find((d) => d.key === key)?.title ?? key;
export const notGiven = rules.why as { key: string; title: string }[];
export const notGivenTitle = (key: string): string => notGiven.find((w) => w.key === key)?.title ?? key;
export const setupChecks = (radiation: boolean): SetupCheck[] => (rules.checks as SetupCheck[]).filter((c) => !c.only || radiation);

/** "4,5" and "4.5" are the same. Null: this is no temperature. */
export function degrees(typed: string): number | null {
    const text = typed.trim().replace(',', '.').replace('−', '-');
    return /^-?\d{1,2}(\.\d)?$/.test(text) ? Number(text) : null;
}
export const coldWords = `${rules.cold.from} to ${rules.cold.to} °C`;
/** The phone can say no by itself, also without internet. */
export const isCold = (typed: string): boolean => { const d = degrees(typed); return d !== null && d >= rules.cold.from && d <= rules.cold.to; };

// What the delivery app reads

export interface CrewPlace { id: string; vendor: string; branch: string; duties: Duty[] }
export interface CrewHome { me: string; vendor: string; branch: string; /** Phone of the branch. */ office: string; duties: Duty[]; /** False: only what has begun can be finished. */ new: boolean; numbers: { pick: number | null; load: number | null; stops: number | null; jobs: number | null; /** Repairs and services. */ work?: number | null; /** Goods and loan machines. */ errands?: number | null }; week: { labels: string[]; values: number[] } }
export interface PickRow { id: string; number: number; centre: string; lines: number; until: string | null; day: string | null; begun: boolean; cold: boolean; problem: string | null }
export interface PickItem { id: string; name: string; code: string; unit: string; photo: string | null; batch: string; ends: string | null; amount: number; found: number; machine: boolean; serials: string[]; /** The vendor knows how many lie there. */ counted: boolean; sterile: boolean }
export interface PickFile { id: string; number: number; centre: string; until: string | null; day: string | null; cold: boolean; problem: string | null; stage: string; boxes: number; label: string; items: PickItem[] }
export interface StopItem { id: string; name: string; unit: string; amount: number; serials: string[] }
export interface Stop { id: string; number: number; centre: string; address: string; person: string; phone: string; note: string; boxes: number; cold: boolean; /** On the road. Before that it is only in the van. */ away: boolean; until: string | null; trips: number; collect: number | null; /** Do not hand it over. */ stop: string | null; items: StopItem[] }
export interface DrivingDay { toLoad: { id: string; number: number; centre: string; boxes: number; cold: boolean; day: string | null; mine: boolean }[]; stops: Stop[]; done: { id: string; number: number; centre: string; given: boolean; proof: string | null; why: string | null; at: string | null }[]; cash: number }
export interface MachineJob { id: string; number: number; order: number; product: string; centre: string; address: string; person: string; phone: string; note: string; day: string | null; unsafe: boolean; words: string | null; sent: string | null; radiation: boolean; before: Record<string, CheckAnswer> }
/** A repair or a service has the same checks as a new machine. */
export interface WorkJob extends MachineJob { kind: 'repair' | 'service' | 'check'; asked: string; /** Names or pictures of patients are inside. */ data: boolean; /** It comes home from the workshop. */ away: boolean }
export interface Errand { id: string; kind: 'return' | 'loan_out' | 'loan_back'; number: number; title: string; serial: string | null; items: { name: string; amount: number }[]; why: string | null; centre: string; address: string; person: string; phone: string; note: string; day: string; /** Delete patient data before it leaves. */ data: boolean; before: string | null }

// What the website reads

export interface Trip {
    stage: 'pick' | 'packed' | 'loaded' | 'on_way' | 'back' | 'done'; day: string | null; driver: string | null; boxes: number; cold: boolean; trips: number; /** Only for the centre, only while it is on the way. */ code: string | null;
    why: string | null; proof: 'code' | 'wait' | 'centre' | null; receiver: string | null; at: string | null; photo: boolean; short: { name: string; amount: number; fault: Fault }[]; serials: { name: string; numbers: string[] }[];
    // Only for the vendor
    problem?: string | null; words?: string | null; packer?: string | null; packed?: string | null; left?: string | null; /** When the phone had internet again. */ heard?: string | null; spot?: { lat: number; long: number; within: number } | null; temps?: number[]; paid?: Paid | null;
}
export interface Machine { id: string; number: number; product: string; stage: 'open' | 'planned' | 'unsafe' | 'done'; day: string | null; who: string | null; serial: string | null; signed: boolean; words: string | null; code: string | null; next: string | null }
export interface CertificateFile { id: string; number: number; /** Null: this is a report of a repair or a service. */ order: number | null; orderId: string | null; kind?: 'repair' | 'service' | 'check'; machine?: string; product: string; serial: string; centre: string; address: string; vendor: string; company: string; phone: string; checks: { title: string; answer: CheckAnswer }[]; reading: string | null; words: string | null; next: string | null; worker: string; at: string; signer: string | null; how: 'code' | 'wait' | 'centre'; signed: string | null; photo: boolean }

/** 123456 is easier to read as 123 456. */
export const codeWords = (code: string): string => code.replace(/^(\d{3})(\d{3})$/, '$1 $2');
/** Of all, in whole percent. Null when there is nothing to divide. */
export const share = (part: number, of: number): number | null => (of === 0 ? null : Math.round((100 * part) / of));
