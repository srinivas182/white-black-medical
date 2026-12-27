import type { Keep } from './lab';
import data from '../collect.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type PickupState = keyof typeof data.states;
export type PickupStep = 'way' | 'door' | 'done' | 'away' | 'no' | 'cannot';
export type Warmth = keyof typeof data.warmth;
export type NoTemp = keyof typeof data.noTemp;
export const pickupStates = data.states as Record<PickupState, string>;
export const noTemp = data.noTemp as Record<NoTemp, string>;
export const warmthWords = data.warmth as Record<Warmth, string>;
export const collectRules = { carryMinutes: data.carryMinutes, mostHours: data.mostHours };

export interface PickupRow {
    id: string; patientId: string; patient: string; phone: string | null; whoId: string; who: string; day: string; from: string; until: string; state: PickupState; address: string; careful: string; why: string;
    /** The patient asks for another time. */ wish: string; /** Tubes that wait. */ left: number; taken: number; late: boolean;
}
export interface CollectDay { today: string; visits: PickupRow[] }
export interface Collector { id: string; name: string; /** A registration stands under Safety, and is good today. */ registered: boolean }
export interface WayBag { id: string; lab: string; keep: Keep; holder: string; since: string; expected: string; late: boolean; there: boolean; tubes: number; watch: '' | 'open' | 'seen'; degrees: number | null; warmth: Warmth }
export interface OutsideRow { id: string; patient: string; test: string; lab: string; phone: string; state: 'todo' | 'typed'; since: string; due: string | null; late: boolean; typedBy: string; urgent: boolean }
export interface LabSide { id: string; name: string; tubes: number; refused: number; lost: number; measured: number; warm: number; results: number; /** The middle one, from arrival to result. */ hours: number | null }
export interface LabLimits { id: string; name: string; keeps: { keep: Keep; low: number; high: number; copied: string }[] }
export interface CollectBoard {
    now: string; today: string; me: string; may: { plan: boolean; go: boolean; see: boolean; type: boolean; setUp: boolean; decide: boolean };
    visits: PickupRow[]; toPlan: { id: string; name: string; file: number; tubes: number }[]; team: Collector[]; bags: WayBag[]; /** Null: results are not typed here. */ results: OutsideRow[] | null;
    numbers: { today: number; inTime: number; visits: number; watch: number; late: number }; months: { labels: string[]; a: number[]; b: number[] }; labs: LabSide[]; limits: LabLimits[] | null;
    people: { name: string; visits: number; inTime: number }[];
}
export interface PickupForm { patient: { id: string; name: string; phone: string | null }; tubes: number; today: string; last: string; team: Collector[]; address: string; careful: string; messages: boolean }
export interface Hand { id: number; step: 'out' | 'carry' | 'lab'; giver: string; taker: string; degrees: number | null; noTemp?: string; low?: number | null; high?: number | null; warmth: Warmth; at: string }
export interface BagWay { hands: Hand[]; watch: '' | 'open' | 'seen'; words: string; by: string; low: number | null; high: number | null; code: string }
export interface CarryPage { centre: string; phone: string; lab: string; labPhone: string; keep: Keep; tubes: number; expected: string; late: boolean; low: number | null; high: number | null; there: boolean; hands: Hand[] }
export interface MyVisit { id: string; link: string; who: string; centre: string; day: string; from: string; until: string; state: PickupState; /** Who comes. */ comes: string; address: string; wish: string }

const looks: Record<PickupState, Area> = { plan: 'day', way: 'setup', door: 'centres', done: 'money', away: 'support', no: 'support', cannot: 'support', off: 'control' };
export const pickupArea = (p: { state: PickupState; late?: boolean }): Area => (p.late ? 'support' : looks[p.state]);
export const isOpen = (p: { state: PickupState }): boolean => p.state === 'plan' || p.state === 'way' || p.state === 'door';
export const warmArea = (w: Warmth): Area => (w === 'ok' ? 'money' : w === 'warm' || w === 'cold' ? 'support' : 'control');
/** 4,5 and 4.5 are the same. Null: this is no number. */
export function plainDegrees(typed: string): string | null {
    const t = typed.trim().replace(',', '.').replace('−', '-');
    return /^-?\d{1,2}(\.\d)?$/.test(t) ? t : null;
}
export const degreesWords = (d: number): string => `${d.toFixed(1).replace(/\.0$/, '')} °C`;
export const limitWords = (low: number | null | undefined, high: number | null | undefined): string => (low == null || high == null ? '' : `${degreesWords(low).replace(' °C', '')} to ${degreesWords(high)}`);
/** 30 hours is "1.3 days", 5 hours stays "5 hours". */
export const hoursWords = (h: number): string => (h < 24 ? `${Math.max(1, Math.round(h))} ${Math.round(h) <= 1 ? 'hour' : 'hours'}` : `${(h / 24).toFixed(1).replace(/\.0$/, '')} days`);

export function collectHead(b: CollectBoard): { title: string; note: string } {
    const mine = b.visits.filter((v) => v.whoId === b.me && isOpen(v) && v.day <= b.today).length;
    const wishes = b.may.plan ? b.visits.filter((v) => v.wish && v.state === 'plan').length : 0;
    if (b.numbers.watch) return { title: b.numbers.watch === 1 ? 'One bag was too warm or too cold' : `${b.numbers.watch} bags were too warm or too cold`, note: 'Ask the laboratory if the tubes are still good. A person decides.' };
    if (b.numbers.late) return { title: b.numbers.late === 1 ? 'One result does not come' : `${b.numbers.late} results do not come`, note: 'Call the laboratory.' };
    if (wishes) return { title: wishes === 1 ? 'A patient asks for another time' : `${wishes} patients ask for another time`, note: 'Change the visit, or call.' };
    if (mine) return { title: mine === 1 ? 'You have one visit' : `You have ${mine} visits`, note: 'The next one stands first.' };
    return b.may.plan && b.toPlan.length ? { title: b.toPlan.length === 1 ? 'One patient has to give a sample' : `${b.toPlan.length} patients have to give a sample`, note: 'They can come here, or somebody goes there.' } : { title: 'Everything is on its way', note: 'No bag is too warm, and no result is late.' };
}
/** What a person at the door can do now. */
export const nextSteps = (p: { state: PickupState }): PickupStep[] => (p.state === 'plan' ? ['way', 'door'] : p.state === 'way' ? ['door'] : p.state === 'door' ? ['done', 'away', 'no', 'cannot'] : []);
/** For the patient: only where the visit is. */
export const mySays: Record<PickupState, string> = { plan: 'Somebody comes to you', way: 'Somebody is on the way to you', door: 'Somebody is at your door', done: 'Done. Thank you', away: 'Nobody opened. The centre calls you', no: 'You said no. That is fine', cannot: 'It did not work today. The centre calls you', off: 'Cancelled' };
