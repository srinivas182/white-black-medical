type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
import type { MoveKind } from './shelf';
import type { SpecialPatient } from './specialists';

export type StockState = 'good' | 'soon' | 'ended' | 'pulled';
export interface CupboardThing { id: string; name: string; unit: string; left: number; least: number | null; full: number | null; low: boolean; coming: number }
export interface CupboardStock { id: string; item: string; name: string; unit: string; book: boolean; medicine: boolean; batch: string; ends: string | null; count: number; state: StockState }
export interface CupboardTrip { id: string; name: string; unit: string; batch: string; ends: string | null; amount: number; from: string; to: string; back: boolean; by: string; at: string; minutes: number; received: { amount: number; by: string; at: string; words: string | null } | null }
export interface CupboardLine { id: number; at: string; kind: MoveKind; item: string; name: string; unit: string; batch: string; where: string; amount: number; words: string | null; by: string; second: string | null; patient: string | null }
export interface CupboardRow { id: string; name: string; ward: string; locked: boolean; things: number; low: CupboardThing[]; soon: number; /** Ended or pulled back, and still there. */ bad: number; coming: number; counted: { at: string; by: string; differences: number } | null }
export interface CupboardCan { use: boolean; fill: boolean; setup: boolean; costs: boolean; prices: boolean }
export interface CupboardBoard {
    at: string; me: string; wards: { id: string; name: string }[]; cupboards: CupboardRow[]; receive: CupboardTrip[]; /** Less arrived than was sent. */ missing: CupboardTrip[]; away: CupboardTrip[]; seconds: CupboardLine[];
    chart: { labels: string[]; taken: number[]; thrown: number[] }; can: CupboardCan; /** Things that were used, without a word about the price. */ charges: number;
}
export interface Cupboard {
    id: string; name: string; ward: string; locked: boolean; at: string; today: string; items: CupboardThing[]; stock: CupboardStock[]; patients: { id: string; name: string; place: string | null }[]; receive: CupboardTrip[]; away: CupboardTrip[]; seconds: CupboardLine[];
    lines: (CupboardLine & { /** In this cupboard, after this line. */ balance: number; waits: boolean })[]; counts: { at: string; by: string; lines: number; differences: number }[]; shelf: { id: string; name: string; unit: string; there: number; ask: number }[]; things: { id: string; name: string; unit: string }[]; can: CupboardCan;
}
export interface StockUseRow { id: string; day: string; at: string; item: string; name: string; unit: string; batch: string; amount: number; by: string; waits: boolean; undone: { by: string; at: string; words: string } | null }
export interface ChargeDay { day: string; cents: number; without: number; lines: { name: string; count: number; unit: string; /** Null: nobody has said what it costs. */ cents: number | null; free: boolean }[] }
export interface StayItems {
    id: string; open: boolean; patient: SpecialPatient; place: string | null; today: string; me: string; uses: StockUseRow[]; cupboards: { id: string; name: string; locked: boolean; stock: CupboardStock[] }[];
    costs: { list: string | null; cents: number; without: number; days: ChargeDay[] } | null; can: CupboardCan;
}
export interface ChargeItem { id: string; name: string; unit: string; used: number; people: number; state: 'open' | 'free' | 'price' | 'gone'; price: string | null; by: { name: string; at: string } | null }
export interface ChargePage { today: string; prices: { id: string; name: string }[]; items: ChargeItem[]; stays: { id: string; name: string; number: number; list: string | null; cents: number; without: number; today: number }[] }

export const stockLook: Record<StockState, { area: Area; words: string }> = {
    good: { area: 'money', words: 'Good' }, soon: { area: 'day', words: 'Ends soon, use it first' }, ended: { area: 'store', words: 'Has ended' }, pulled: { area: 'store', words: 'Pulled back' },
};
export const canUse = (s: Pick<CupboardStock, 'state' | 'count'>): boolean => s.count > 0 && (s.state === 'good' || s.state === 'soon');

/** What stands on top of the page. */
export function cupboardHead(b: Pick<CupboardBoard, 'cupboards' | 'receive' | 'missing' | 'seconds'>): { title: string; text: string } {
    if (b.cupboards.length === 0) return { title: 'No cupboard yet', text: 'Open the first one, and write what should lie in it.' };
    const jobs = b.receive.length + b.missing.length + b.seconds.length;
    const low = b.cupboards.reduce((n, c) => n + c.low.length, 0);
    const bad = b.cupboards.reduce((n, c) => n + c.bad, 0);
    const more = [low > 0 && `${low} ${low === 1 ? 'thing runs' : 'things run'} low`, bad > 0 && `${bad} ${bad === 1 ? 'batch has' : 'batches have'} to go back`].filter(Boolean).join(', ');
    return { title: jobs === 0 ? 'Nothing waits for you' : `${jobs} ${jobs === 1 ? 'thing waits' : 'things wait'} for you`, text: more === '' ? 'Every cupboard has enough.' : `${more}.` };
}

/** One tap takes one. Never more than what lies there. */
export function tap(picked: Record<string, number>, s: Pick<CupboardStock, 'id' | 'count'>, by: 1 | -1): Record<string, number> {
    const n = Math.min(s.count, Math.max(0, (picked[s.id] ?? 0) + by));
    return n === 0 ? Object.fromEntries(Object.entries(picked).filter(([k]) => k !== s.id)) : { ...picked, [s.id]: n };
}

/** The same thing in two batches: whoever takes the later one leaves the other one to end. */
export function earlier(stock: CupboardStock[], s: CupboardStock): CupboardStock | null {
    return stock.find((x) => x.item === s.item && x.id !== s.id && canUse(x) && x.ends !== null && (s.ends === null || x.ends < s.ends)) ?? null;
}

export function findStock(stock: CupboardStock[], words: string): CupboardStock[] {
    const parts = words.toLowerCase().split(/\s+/).filter(Boolean);
    return stock.filter((s) => parts.every((p) => `${s.name} ${s.batch}`.toLowerCase().includes(p)));
}

export function levelWords(t: Pick<CupboardThing, 'left' | 'unit' | 'least' | 'full' | 'coming'>): string {
    const level = t.least === null ? 'No lowest number written yet' : `At least ${t.least}, filled up to ${t.full}`;
    return `${level}${t.coming > 0 ? `. ${t.coming} on the way` : ''}`;
}

/** Days with what was used, the newest first. */
export function useDays(uses: StockUseRow[]): { day: string; rows: StockUseRow[] }[] {
    return [...new Set(uses.map((u) => u.day))].sort().reverse().map((day) => ({ day, rows: uses.filter((u) => u.day === day) }));
}

/** 1 piece, 2 pieces, 1 ml. */
export const amountWords = (n: number, unit: string): string => `${n} ${n === 1 || n === -1 ? unit.replace(/s$/, '') : unit}`;
