import data from '../shelf.json' with { type: 'json' };

export type WasteKey = keyof typeof data.waste;
export type MoveKind = keyof typeof data.kinds;
export const shelfRules = data.rules;
export const shelfUnits = data.units;
export const wasteWords = data.waste as Record<WasteKey, string>;
export const moveWords = data.kinds as Record<MoveKind, string>;

export interface ShelfItem { id: string; name: string; strength: string; title: string; unit: string; schedule: string | null; /** Stands in the book for controlled medicines. */ book: boolean; least: number; /** Made for this side only. */ side: 'left' | 'right' | null; off: boolean; /** Only what is still good. */ left: number; low: boolean; ends: string | null; /** Where it was put last. */ place: string | null; /** The same thing in the store. */ store: string | null }
export interface ShelfRow { id: string; itemId: string; name: string; unit: string; place: string; batch: string; ends: string | null; days: number | null; count: number; pulled: boolean }
export interface ShelfMove { id: number; at: string; kind: MoveKind; name: string; unit: string; amount: number; balance: number; words: string | null; batch: string; by: string; book: boolean; second: string | null; patient: string | null }
export interface ShelfGive {
    id: string; scriptId: string; number: number; state: 'ready' | 'done' | 'stopped'; item: string; /** What the doctor wrote. */ wrote: string; amount: number; unit: string; how: string; schedule: string | null; book: boolean; patient: string; born: string; allergies: string; by: string; mine: boolean;
    /** Controlled, and nobody else is here. */ alone: boolean; /** Controlled, and somebody else has to hand it out. */ mustWait: boolean; batches: { batch: string; ends: string | null; place: string; amount: number }[]; at: string; checked: { by: string; at: string } | null;
}
export interface PullLine { id: string; number: number; item: string; batch: string | null; at: string; /** The vendor called it back. */ vendor: boolean; people: number; reached: number; told: boolean }
export interface PullPerson { id: string; patient: string; name: string; phone: string | null; amount: number; day: string; /** False: written by hand, only the batch number fits. */ sure: boolean; state: 'found' | 'sent' | 'call'; told: string | null; reached: { at: string; by: string; note: string } | null }
export interface PullFile extends Omit<PullLine, 'people'> { why: string; by: string | null; unit: string; itemId: string; aside: number; /** From the start until the messages went out. */ minutes: number | null; numbers: { found: number; told: number; reached: number; left: number }; /** Null: names are not for this person. */ people: PullPerson[] | null }
export interface Arrived { id: string; product: string; name: string; amount: number; batch: string; order: number; vendor: string }
export interface ShelfCan { keep: boolean; give: boolean; people: boolean }
export interface ShelfBoard { items: ShelfItem[]; numbers: { ready: number; low: number; soon: number; /** Open prescriptions. Null: not for this person. */ waits: number | null }; ends: ShelfRow[]; months: { labels: string[]; values: number[] }; out: { name: string; value: number }[]; arrived: Arrived[]; names: ShelfMove[]; gives: ShelfGive[]; pulls: PullLine[]; aside: ShelfRow[]; can: ShelfCan }
export interface ShelfItemFile extends ShelfItem { productId: string | null; code: string | null; places: string[]; can: ShelfCan; stock: ShelfRow[]; moves: ShelfMove[]; weeks: { labels: string[]; values: number[] } }
export interface ShelfForm { items: ShelfItem[]; places: string[]; arrived: Arrived[]; units: string[] }
export interface CountList { places: string[]; place: string | null; rows: { id: string; name: string; unit: string; batch: string; ends: string | null; book: boolean }[] }
export interface ToUse { id: string; name: string; batch: string; ends: string | null; left: number; unit: string }
export interface DispenseList { scripts: { id: string; number: number; day: string; patient: string; what: string; by: string; state: 'open' | 'part' }[]; gives: ShelfGive[]; licence: boolean; today: number; /** Medicines that run out. */ low: number }
export interface DispenseFile { id: string; number: number; day: string; state: string; signed: string; allergies: string; told: string | null; patient: { id: string; name: string; age: string; born: string }; by: string; licence: boolean; items: { line: number; name: string; how: string; unit: string; schedule: string; most: number; fits: { id: string; name: string; same: boolean; left: number }[] }[]; gives: ShelfGive[] }
export interface BookPage { items: { id: string; name: string }[]; month: string; months: string[]; item: { id: string; name: string; unit: string; schedule: string; now: number } | null; before: number; lines: (ShelfMove & { inWords: string; address: string | null; prescriber: string | null })[]; quarters: { day: string; balance: number }[] }

const one: Record<string, string> = { patches: 'patch', suppositories: 'suppository' };
/** "1 piece", "3 pieces", "1 ml" */
export const amountOf = (n: number, unit: string): string => `${n} ${n !== 1 ? unit : (one[unit] ?? unit.replace(/s$/, ''))}`;
/** How soon it ends, in words. */
export const endWords = (days: number | null): string => (days === null ? 'No end date' : days < 0 ? 'Has ended' : days === 0 ? 'Ends today' : days < 60 ? `${days} ${days === 1 ? 'day' : 'days'} left` : `${Math.round(days / 30)} months left`);
/** Enough for the least amount once more. */
export const toOrder = (i: Pick<ShelfItem, 'least' | 'left'>): number => Math.max(0, i.least * 2 - i.left);
export const scheduleWords = (s: string | null): string => (s === null ? 'Not a medicine' : `Schedule ${s}`);
/** Letters of the search, anywhere in the name. */
export const findItems = <T extends { title: string }>(items: T[], find: string): T[] => { const words = find.toLowerCase().split(/\s+/).filter(Boolean); return items.filter((i) => words.every((w) => i.title.toLowerCase().includes(w))); };
/** "+20" or "−5" */
export const signed = (n: number): string => (n > 0 ? `+${n}` : n < 0 ? `−${-n}` : '0');
