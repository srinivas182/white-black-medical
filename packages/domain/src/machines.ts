import rules from '../machines.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';

export type WorkKind = 'repair' | 'service' | 'check';
export type GoodsState = 'good' | 'used' | 'broken' | 'parts';
export type MachineStage = 'use' | 'out' | 'away' | 'gone';
export type JobStage = 'asked' | 'priced' | 'agreed' | 'planned' | 'unsafe' | 'away' | 'done' | 'refused' | 'cancelled';
export type LoanStage = 'offered' | 'agreed' | 'out' | 'back' | 'lost' | 'no' | 'cancelled';
interface Word<K extends string = string> { key: K; title: string; note?: string }

export const machineRules = rules;
export const outWhys = rules.outWhys as Word[];
export const workKinds = rules.kinds as Word<WorkKind>[];
export const goodsStates = rules.states as Word<GoodsState>[];
export const looks = rules.looks as Word<'as_said' | 'fine' | 'not_as_said'>[];
export const goesTo = rules.goesTo as Word<'shelf' | 'maker' | 'repair' | 'destroy'>[];
const title = (list: Word[], key: string | null): string => list.find((w) => w.key === key)?.title ?? '';
export const kindTitle = (key: string): string => title(workKinds, key);
export const stateTitle = (key: string | null): string => title(goodsStates, key);
export const lookTitle = (key: string | null): string => title(looks, key);
export const goesToTitle = (key: string | null): string => title(goesTo, key);

/** "in 12 days", "today", "3 days late". */
export const dueWords = (days: number | null): string => (days === null ? 'No day set' : days < 0 ? `${-days} ${days === -1 ? 'day' : 'days'} late` : days === 0 ? 'Today' : days === 1 ? 'Tomorrow' : `In ${days} days`);

/** What a stage means, in the eyes of each side. */
export const jobWords: Record<JobStage, { centre: string; vendor: string; area: Area }> = {
    asked: { centre: 'Waits for the vendor', vendor: 'Answer it', area: 'day' }, priced: { centre: 'Look at the price', vendor: 'The centre decides', area: 'store' }, agreed: { centre: 'The vendor plans a day', vendor: 'Plan a technician', area: 'centres' },
    planned: { centre: 'A technician comes', vendor: 'Planned', area: 'centres' }, unsafe: { centre: 'Not safe', vendor: 'Not safe, go again', area: 'support' }, away: { centre: 'In the workshop', vendor: 'In your workshop', area: 'control' },
    done: { centre: 'Done', vendor: 'Done', area: 'money' }, refused: { centre: 'The vendor said no', vendor: 'You said no', area: 'support' }, cancelled: { centre: 'Cancelled', vendor: 'Cancelled', area: 'setup' },
};
export const loanWords: Record<LoanStage, { title: string; area: Area }> = {
    offered: { title: 'Offered', area: 'day' }, agreed: { title: 'It comes', area: 'centres' }, out: { title: 'With the centre', area: 'store' }, back: { title: 'Went back', area: 'money' }, lost: { title: 'Lost', area: 'support' }, no: { title: 'Not needed', area: 'setup' }, cancelled: { title: 'Taken back', area: 'setup' },
};

/** The same day, some months on. Never a day that does not exist. */
export function monthsOn(from: string, months: number): string {
    const [y = 0, m = 1, d = 1] = from.split('-').map(Number);
    const last = new Date(Date.UTC(y, m - 1 + months + 1, 0));
    return `${last.getUTCFullYear()}-${String(last.getUTCMonth() + 1).padStart(2, '0')}-${String(Math.min(d, last.getUTCDate())).padStart(2, '0')}`;
}

export interface MachineRow { id: string; name: string; serial: string; place: string; stage: MachineStage; next: string | null; service: string | null; check: string | null; due: 'late' | 'soon' | 'fine' | null; days: number | null; why: string | null; whyWords: string | null; since: string | null; radiation: boolean; /** It belongs to a vendor. */ lent: boolean }
export interface MachineBoard {
    numbers: { all: number; out: number; late: number; soon: number }; machines: (MachineRow & { job: { id: string; number: number; stage: JobStage; day: string | null; vendor: string } | null; sign: boolean })[];
    months: { labels: string[]; values: number[] }; /** Set up by a technician, not in the list yet. */ found: number; may: { keep: boolean };
}
export interface DoorNote { at: string; state: GoodsState; words: string | null; by: string; signer: string; proof: 'code' | 'wait' | 'centre' }
export interface LoanFile { id: string; number: number; name: string; serial: string; stage: LoanStage; value: number; terms: string; due: string; late: boolean; day: string | null; who: string | null; crew: string | null; code: string | null; data: boolean; erased: boolean | null; out: DoorNote | null; back: DoorNote | null; branch: string }
export interface JobFile {
    id: string; number: number; kind: WorkKind; machine: string; product: string; serial: string | null; stage: JobStage; asked: string; at: string; vendor: string; phone: string; centre: string; late: boolean; answerBy: string; warranty: string | null; inWarranty: boolean; /** Repaired by the same vendor in the last 3 months. */ again: boolean;
    price: number | null; vat: number | null; priceWords: string | null; priceUntil: string | null; ended: boolean; reason: string | null; radiation: boolean; data: boolean; erased: boolean | null; away: boolean; day: string | null; who: string | null; words: string | null; next: string | null; signed: boolean; photo: boolean; code: string | null; loan: LoanFile | null;
}
export interface CentreJob extends JobFile { mayYes: boolean }
export interface Door { address: string; person: string; phone: string; note: string }
export interface VendorJob extends JobFile { door: Door | null; branch: string | null; branchName: string | null; technician: string | null; problem: string | null }
export interface MachineFile extends MachineRow {
    got: string | null; warranty: string | null; inWarranty: boolean; serviceMonths: number; checkMonths: number; data: boolean; helper: string; vendor: { id: string; name: string; phone: string; helps: boolean } | null; whyNotUse: string | null; setup: { id: string; order: string; number: number } | null;
    jobs: CentreJob[]; loan: (LoanFile & { for: string }) | null; lines: { id: number; kind: 'added' | 'changed' | 'out' | 'use' | 'asked' | 'visit' | 'away' | 'service' | 'gone'; words: string; by: string; at: string }[]; door: Door; may: { keep: boolean; buy: boolean };
}
export interface CrewName { id: string; name: string; branch: string; technician: boolean }
export interface ServicePage {
    numbers: { answer: number; plan: number; due: number; loans: number }; jobs: VendorJob[]; due: { product: string; serial: string; centre: string; address: string; phone: string; person: string; on: string }[]; loans: (LoanFile & { centre: string; job: string })[];
    machines: { id: string; name: string; serial: string; value: number; good: string; data: boolean; stage: 'home' | 'away' | 'repair'; branch: string; branchName: string }[]; crew: CrewName[]; branches: { id: string; name: string }[]; today: string;
    days: { day: string; who: string; stops: { id: string; number: number; product: string; centre: string; address: string; phone: string; person: string }[] }[]; weeks: { labels: string[]; repair: number[]; service: number[] };
}
/** The way of goods back to the vendor. */
export interface WayBack { goods: boolean; day: string | null; who: string | null; code: string | null; crew: string | null; taken: string | null; state: GoodsState | null; stateWords: string | null; proof: 'code' | 'none' | null; photo: boolean; looked: 'as_said' | 'fine' | 'not_as_said' | null; lookedAt: string | null; lookedWords: string | null; goesTo: string | null; /** Number of the credit note. */ note: string | null }
