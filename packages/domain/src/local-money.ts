import book from '../local-money.json';

type Area = 'money' | 'day' | 'store' | 'support' | 'setup';
export type FactKey = keyof typeof book.facts;
/** Rates are in hundredths of a percent: 1500 is 15%. */
export interface TaxChange { id: string; from: string; rate: number; source: string; by: string; checked: string | null; mine: boolean; /** waits, coming, counts or late: nobody checked it before its day. */ state: 'waits' | 'coming' | 'counts' | 'late' }
export interface LocalWay { id: string; title: string; numberName: string; numberHint: string; codeName: string; source: string; by: string; mine: boolean; state: 'waits' | 'used' | 'off'; checked: { by: string; expert: string; is: string; on: string } | null }
export interface FirstVendor {
    id: string; name: string; town: string; by: string; facts: { key: FactKey; ok: boolean }[];
    asks: { key: string; title: string; ask: string; last: { words: string; person: string; on: string; by: string } | null }[];
}
export interface CountryMoneyPage {
    code: string; title: string; built: boolean; test: boolean; today: string; tomorrow: string; rate: number | null; rates: { from: string; rate: number }[]; changes: TaxChange[]; ways: LocalWay[];
    vendor: FirstVendor | null; vendors: { id: string; name: string; stage: string }[];
}
export interface WayAccount { id: string; number: string; name: string; since: string | null }
export interface CentreWayRow {
    id: string; title: string; numberName: string; numberHint: string; codeName: string; now: WayAccount | null;
    coming: { id: string; number: string; name: string; state: 'waiting' | 'agreed'; asker: string; starts: string | null; mayAgree: boolean } | null;
    days: { day: string; here: number; count: number; there: number | null; by: string | null; words: string | null }[];
}
export interface LocalMoneyPage {
    country: string; today: string; maySet: boolean; mayWrite: boolean; mayAgree: boolean; mayPrices: boolean; registered: boolean; rate: number; next: { rate: number; from: string } | null; standard: number; ways: CentreWayRow[];
    chart: { labels: string[]; series: { name: string; values: number[] }[] };
}
/** A way that is ready to use on a bill. */
export interface PayHere { id: string; title: string; numberName: string; number: string; name: string; codeName: string }

export const facts = book.facts as Record<FactKey, { title: string; todo: string }>;
export const percent = (rate: number): string => `${String(rate / 100)}%`;
/** What stays with the centre from a price that has the tax inside. The same rounding as on a bill. */
export const keeps = (cents: number, rate: number): number => cents - Math.round((cents * rate) / (10_000 + rate));
export const taxSays: Record<TaxChange['state'], [string, Area]> = { waits: ['Waits for a second person', 'day'], coming: ['Checked, comes', 'money'], counts: ['Counts', 'setup'], late: ['Too late, choose another day', 'store'] };
export const waySays: Record<LocalWay['state'], [string, Area]> = { waits: ['Waits for a reader', 'day'], used: ['In use', 'money'], off: ['Not used any more', 'setup'] };

/** Everything that is still missing before the first order: what the program sees, and what a person has to ask. */
export const vendorLeft = (v: FirstVendor): number => v.facts.filter((f) => !f.ok).length + v.asks.filter((a) => a.last === null).length;
export const vendorAll = (v: FirstVendor): number => v.facts.length + v.asks.length;

/** Does the list of the service say the same as we do? Null: nobody has looked. */
export const dayState = (d: { here: number; there: number | null }): 'open' | 'same' | 'other' => (d.there === null ? 'open' : d.there === d.here ? 'same' : 'other');

export function moneyHero(p: LocalMoneyPage, day: (iso: string) => string): { title: string; text: string } {
    const waits = p.ways.filter((w) => w.coming?.mayAgree);
    if (waits.length) return { title: 'A new number waits for your yes', text: 'Call the person who asked. Do not trust a message only.' };
    if (p.registered && p.next) return { title: `The tax changes on ${day(p.next.from)}`, text: `From ${percent(p.rate)} to ${percent(p.next.rate)}. Look at your prices before that day.` };
    const open = p.ways.reduce((n, w) => n + w.days.filter((d) => dayState(d) !== 'same').length, 0);
    if (open) return { title: open === 1 ? 'Compare one day' : `Compare ${open} days`, text: 'Does the list of the service show the same money as we do?' };
    const used = p.ways.filter((w) => w.now).length;
    if (p.ways.length === 0) return { title: 'No other way to pay yet', text: `HQ writes down how people pay in ${p.country}. Until then: cash, card and bank transfer.` };
    return used ? { title: used === 1 ? 'Patients can pay one more way' : `Patients can pay ${used} more ways`, text: 'The money goes straight to you. We never hold it.' } : { title: 'Take payments the way people pay here', text: 'Type your own number. Then it stands on your bills.' };
}
