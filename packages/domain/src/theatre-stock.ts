import data from '../theatre-stock.json' with { type: 'json' };
import type { TheatreSide } from './theatre';
import { amountOf } from './shelf';
import { t } from './words';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type UseWay = keyof typeof data.ways;
export type TimeKey = keyof typeof data.moments;
export type StopKey = keyof typeof data.stops;
export const theatreStockRules = data.rules;
export const useWays = data.ways as Record<UseWay, { title: string; short: string }>;
export const timeKeys = data.moments as Record<TimeKey, string>;
export const stopWords = data.stops as Record<StopKey, string>;

interface Mark { by: string; at: string; words: string }
export interface UseRow { id: string; case: string; way: UseWay; name: string; unit: string; amount: number; batch: string; ends: string | null; serial: string; place: string | null; brought: string | null; scanned: boolean; /** It was used although the program said stop. */ stop: StopKey | null; over: string | null; /** Called back, also after it was used. */ pulled: boolean; day: string; at: string; by: string; settled: Mark | null; /** Taken out of the body later. */ out: Mark | null; undone: Mark | null }
export interface ShelfThing { id: string; item: string; name: string; unit: string; place: string; batch: string; ends: string | null; left: number; state: 'good' | StopKey }
/** What a scan says. Unknown: not on the list of this hospital. */
export interface Looked { state: 'good' | StopKey | 'unknown'; item: string | null; name: string; unit: string; batch: string; ends: string | null; serial: string; stock: string | null; left: number; code: string | null }
export interface CostLine { name: string; count: number; unit: string; /** Null: nobody has said what it costs. */ cents: number | null; free: boolean }
export interface TheatreUsed {
    id: string; name: string; number: number | null; what: string; side: TheatreSide; day: string; signed: boolean; may: boolean; /** From earlier operations here. */ carries: UseRow[]; uses: UseRow[]; shelf: ShelfThing[]; items: { id: string; name: string }[]; times: { key: TimeKey; at: string | null }[]; room: number | null; cut: number | null;
    costs: { list: string | null; cents: number; without: number; stay: string | null; lines: CostLine[] } | null;
}
export interface FoundRow extends UseRow { patient: string; number: number | null; phone: string | null }
export interface TheatreStockBoard {
    find: string; found: { people: number; rows: FoundRow[]; more: boolean } | null; open: UseRow[]; done: UseRow[]; answers: Record<string, { seen: boolean; answer: string | null }>; numbers: { stays: number; opened: number; /** Of 100. Null: nothing yet. */ scanned: number | null; stopped: number }; chart: { labels: string[]; used: number[]; opened: number[] };
    can: { settle: boolean; prices: boolean }; rule: { item: string | null; since: TimeKey | null; till: TimeKey | null; step: number | null; least: number | null; by: string; at: string } | null; minutes: { id: string; name: string }[];
}
export interface UsedRow { id: string; centre: string; name: string; batch: string; serial: string; amount: number; day: string; brought: boolean; /** The hospital took it back. */ back: boolean; seen: { by: string; answer: string | null } | null }
export interface MyImplant { id: string; who: string; name: string; amount: number; batch: string; serial: string; place: string | null; side: string | null; operation: string; day: string; centre: string; surgeon: string; /** The hospital has told this person that it was called back. */ told: boolean }
export interface MyImplantPage { rows: MyImplant[] }

export const useLook = (u: Pick<UseRow, 'way' | 'pulled' | 'undone' | 'out'>): { area: Area; words: string } => (u.undone ? { area: 'setup', words: 'Taken back' } : u.out ? { area: 'control', words: 'Taken out of the body' } : u.pulled ? { area: 'store', words: 'Called back' } : { area: u.way === 'stays' ? 'support' : u.way === 'used' ? 'centres' : 'day', words: useWays[u.way].title });
export const batchLine = (u: Pick<UseRow, 'batch' | 'serial'>): string => [u.batch && `batch ${u.batch}`, u.serial && `number ${u.serial}`].filter(Boolean).join(', ') || 'no batch';
/** The search of a person who has gloves on: every word has to stand somewhere. */
export function findThings(shelf: ShelfThing[], words: string): ShelfThing[] {
    const w = words.toLowerCase().split(/\s+/).filter(Boolean);
    return w.length === 0 ? [] : shelf.filter((s) => w.every((x) => `${s.name} ${s.batch} ${s.place}`.toLowerCase().includes(x)));
}
export function usedHead(f: Pick<TheatreUsed, 'uses'>): { title: string; text: string; state: 'bad' | 'good' } {
    const on = f.uses.filter((u) => !u.undone);
    const bad = on.filter((u) => u.pulled);
    if (bad.length > 0) return { title: bad.length === 1 ? 'One thing was called back' : `${bad.length} things were called back`, text: `Tell the surgeon now: ${bad.map((u) => u.name).join(', ')}.`, state: 'bad' };
    const n = on.filter((u) => u.way === 'stays').reduce((x, u) => x + u.amount, 0);
    if (on.length === 0) return { title: 'Nothing is written down yet', text: 'Scan it before it is opened. Then a wrong one is seen in time.', state: 'good' };
    return { title: n === 0 ? 'Nothing stays in the body' : n === 1 ? 'One thing stays in the body' : `${n} things stay in the body`, text: `${on.length} ${on.length === 1 ? 'line' : 'lines'} until now.`, state: 'good' };
}
export const usedCount = (u: Pick<UseRow, 'amount' | 'unit'>): string => amountOf(u.amount, u.unit);
/** "2 h 5 min" */
export const minuteWords = (n: number): string => (n < 60 ? `${n} min` : n % 60 ? `${Math.floor(n / 60)} h ${n % 60} min` : `${n / 60} h`);
export const implantCount = (n: number): string => (n === 1 ? t`You carry one thing in your body` : t`You carry ${n} things in your body`);
