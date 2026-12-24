import rules from '../store.json' with { type: 'json' };

export type StockState = 'here' | 'order';
export interface ShopLine { id: string; name: string; brand: string; unit: string; group: string; price: number; photo: string | null; vendor: { id: string; name: string }; stock: StockState; days: number }
export interface ShopPage { groups: { key: string; count: number }[]; products: ShopLine[]; found: number; page: number; pages: number; vendor: { id: string; name: string } | null; filters: { find: string; group: string; vendor: string; here: boolean; sort: ShopSort }; numbers: { products: number; vendors: number; here: number; newest: number } }
export interface ShopProduct extends ShopLine {
    number: number; code: string; about: string; photos: string[]; facts: { title: string; value: string }[]; sterile: boolean; setup: boolean; warranty: number;
    /** VAT inside the price. Null: this vendor does not charge VAT. */ vat: number | null;
    kind: string; licences: { title: string; number: string; ends: string }[]; checked: string; returnDays: number; about_vendor: string; town: string; similar: ShopLine[];
}
export type ShopSort = 'new' | 'low' | 'high' | 'name';
export const shopSorts: Record<ShopSort, string> = { new: 'Newest first', low: 'Lowest price', high: 'Highest price', name: 'By name' };

export const shopGroups: Record<string, { title: string; area: string }> = Object.fromEntries(rules.groups.map((g) => [g.key, { title: g.title, area: g.area }]));
export const groupTitle = (key: string): string => shopGroups[key]?.title ?? key;

const days = (n: number): string => `${n} ${n === 1 ? 'day' : 'days'}`;
/** When it can be at the door. */
export const stockWords = (p: Pick<ShopLine, 'stock' | 'days'>): string => (p.stock === 'here' ? `In stock, ${days(p.days)}` : `On order, about ${days(p.days)}`);

/** Opened sterile goods never come back: see docs/rules/store-and-returns.md, rule 7. */
export function returnWords(p: Pick<ShopProduct, 'returnDays' | 'sterile'>): string {
    if (p.returnDays === 0) return 'This vendor takes nothing back, unless it is broken, wrong or late.';
    return `Unopened, you can send it back within ${days(p.returnDays)}.${p.sterile ? ' It is sterile: once opened it cannot come back, unless it is faulty.' : ''}`;
}
