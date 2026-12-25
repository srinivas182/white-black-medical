import type { WayBack } from './machines';
import rules from '../order.json' with { type: 'json' };
import type { Machine, Trip } from './delivery';
import type { ShopLine, ShopProduct } from './shop';

export type OrderStage = 'sent' | 'accepted' | 'on_way' | 'received' | 'cancelled' | 'refused';
export type PayWayKey = 'first' | 'delivery' | 'later';
/** open: nothing paid. said: the centre says it paid. paid: the vendor saw the money. */
export type PayState = 'open' | 'said' | 'paid';
export type ReturnReason = 'broken' | 'wrong' | 'missing' | 'fault' | 'unopened' | 'cancelled';
export type ReturnStage = 'asked' | 'agreed' | 'no' | 'settled' | 'closed' | 'withdrawn' | 'referee';
export type RequestState = 'waiting' | 'approved' | 'refused' | 'withdrawn';

export const orderRules = rules;
export const payWays = rules.payWays as { key: PayWayKey; title: string; note: string; account: boolean }[];
export const payTitle = (key: PayWayKey): string => payWays.find((w) => w.key === key)?.title ?? key;
export const reasons = rules.reasons as { key: ReturnReason; title: string; vendorPays: boolean }[];
export const reasonTitle = (key: ReturnReason): string => (key === 'cancelled' ? 'The order was cancelled after payment' : reasons.find((r) => r.key === key)?.title ?? key);

export interface Delivery { address: string; person: string; phone: string; note: string }
export interface BasketVendor { vendor: { id: string; name: string }; ways: PayWayKey[]; payDays: number; answerDays: number; lines: BasketItem[]; total: number }
export interface BasketItem { product: ShopLine; amount: number; sum: number; /** The price when it was put in, if it is another one now. */ before: number | null }
export interface BasketPage { vendors: BasketVendor[]; /** Names of products that cannot be bought any more. */ gone: { id: string; name: string }[]; total: number; count: number; mayBuy: boolean; /** Up to this much this person needs nobody. Null: any amount. */ limit: number | null; approvers: string[]; delivery: Delivery }
export interface RequestFile extends Omit<BasketPage, 'mayBuy' | 'limit' | 'approvers'> { id: string; asker: string; mine: boolean; why: string; at: string; state: RequestState; answeredBy: string | null; reason: string | null; mayAnswer: boolean; orders: { id: string; number: number; vendor: string }[]; /** What was agreed. Empty while it waits. */ done: { name: string; amount: number; sum: number }[] }
export interface RequestLine { id: string; asker: string; why: string; at: string; total: number; count: number; state: RequestState; mayAnswer: boolean }

export interface OrderLineFile { id: string; product: string; name: string; unit: string; code: string; price: number; amount: number; /** How many can still go back. */ left: number; sum: number; batch: string | null; sterile: boolean; warranty: number; photo: string | null }
export interface OrdersPage { numbers: { asked: number; running: number; toPay: number; month: number }; requests: RequestLine[]; orders: OrderRow[]; months: { labels: string[]; values: number[] }; vendors: { name: string; value: number }[]; all: boolean; /** In cents, only for the owner. */ limit: number | null; basket: number }
export interface OrderRow { id: string; number: number; vendor: string; centre: string; at: string; stage: OrderStage; pay: PayState; way: PayWayKey; total: number; count: number; /** Something that this side has to do or decide. */ todo: string | null; late: boolean }
/** @see WayBack who fetches it, and what was found */
export interface ReturnFile { id: string; reason: ReturnReason; words: string; wants: 'money' | 'new'; lines: { name: string; amount: number }[]; amount: number; stage: ReturnStage; answer: string | null; how: string | null; /** What the centre told HQ. */ asked: string | null; judge: string | null; due: string | null; /** The order was not paid yet, so it comes off what is to pay. */ off: boolean; at: string; way: WayBack; may: { answer: boolean; /** After a cancelled order: no money ever came. */ noMoney: boolean; settle: boolean; close: boolean; withdraw: boolean; referee: boolean } }
/** Another vendor that HQ found for a late order. */
export interface OfferFile { id: string; vendor: string; why: string; stage: 'open' | 'taken' | 'no' | 'ended'; answer: string | null; lines: { for: string; product: ShopLine; amount: number; sum: number; /** The price when it was offered, if it is another one now. */ before: number | null }[]; total: number; days: number; ways: PayWayKey[]; until: string; /** The first vendor was paid already. */ paid: boolean; may: boolean }
export interface BranchChoice { id: string; name: string; town: string; /** Has all of it. */ able: boolean; near?: boolean; here: boolean }
/** Where an order is inside the vendor. The centre never sees this. */
export interface OrderPlaces { branch: string | null; branchBy: string | null; tried: { name: string; why: string; late: boolean; at: string }[]; branches: BranchChoice[]; picks: { line: string; batch: string; ends: string | null; amount: number }[] }

export interface OrderFile extends OrderRow {
    /** Null: sent another way, or not on the road yet. */ trip?: Trip | null; machines?: Machine[];
    offer?: OfferFile | null; /** The order in place of this one, or the late one before it. */ instead?: { id: string; number: number; of: 'next' | 'before' } | null;
    lines: OrderLineFile[]; delivery: Delivery; vat: number | null; toPay: number; payBy: string | null; answerBy: string | null; deliverBy: string | null; laterThanStore: boolean; /** The day that the store promised, counted from today. */ promise: string; invoice: string | null; carrier: string | null; reason: string | null; returnUntil: string | null;
    account: { details: string; changed: string | null } | null; contact: { name: string; phone: string };
    returns: ReturnFile[]; events: { id: number; actor: string; text: string; at: string }[];
    may: { cancel: boolean; /** Why it is free. */ cancelWhy: string | null; pay: boolean; receive: boolean; back: boolean; accept: boolean; refuse: boolean; send: boolean; money: boolean; stop: boolean };
}

const stages: Record<OrderStage, string> = { sent: 'Waits for the vendor', accepted: 'Vendor said yes', on_way: 'On the way', received: 'Arrived', cancelled: 'Cancelled', refused: 'Vendor said no' };
export const stageTitle = (s: OrderStage): string => stages[s];
export const payStateTitle = (o: Pick<OrderRow, 'pay' | 'stage'>): string | null => (o.stage === 'cancelled' || o.stage === 'refused' ? null : { open: 'Not paid', said: 'Paid, vendor checks', paid: 'Paid' }[o.pay]);
const returnStages: Record<ReturnStage, string> = { asked: 'Waits for the vendor', agreed: 'Vendor said yes', no: 'Vendor said no', settled: 'Vendor is finished', closed: 'Solved', withdrawn: 'Taken back', referee: 'HQ decides' };
export const returnTitle = (s: ReturnStage): string => returnStages[s];

/** The way of an order as steps. An order that ended early has none. */
export const orderSteps = ['Ordered', 'Agreed', 'Sent', 'Arrived'];
export const orderStep = (s: OrderStage): number | null => ({ sent: 0, accepted: 1, on_way: 2, received: 3, cancelled: null, refused: null })[s];

/** How many pieces are in one: "box of 100" is 100. One when it does not say. */
export function pieces(unit: string): number {
    const found = /\bof\s+(\d{1,5})\b/i.exec(unit);
    return found ? Math.max(1, Number(found[1])) : 1;
}

/** Rows of a comparison. Facts with the same title stand in one row; a row in which all are the same is marked. */
export function compareRows(products: ShopProduct[], words: { money: (cents: number) => string; stock: (p: ShopProduct) => string; back: (p: ShopProduct) => string }): { title: string; values: string[]; same: boolean }[] {
    const row = (title: string, value: (p: ShopProduct) => string) => { const values = products.map(value); return { title, values, same: products.length > 1 && values.every((v) => v === values[0]) }; };
    const titles = [...new Map(products.flatMap((p) => p.facts.map((f) => [f.title.trim().toLowerCase(), f.title.trim()] as const))).values()];
    return [
        row('Price', (p) => `${words.money(p.price)} ${p.unit}`),
        ...(products.some((p) => pieces(p.unit) > 1) ? [row('Price of one piece', (p) => `about ${words.money(Math.round(p.price / pieces(p.unit)))}`)] : []),
        row('At your door', words.stock), row('Vendor', (p) => p.vendor.name), row('Class', (p) => p.kind), row('Guarantee', (p) => (p.warranty ? `${p.warranty} months` : 'Not given')), row('Set up by the vendor', (p) => (p.setup ? 'Yes' : 'Not needed')), row('Sending it back', words.back),
        ...titles.map((t) => row(t, (p) => p.facts.find((f) => f.title.trim().toLowerCase() === t.toLowerCase())?.value ?? 'Not said')),
    ];
}

/** The product with the lowest price of one piece. Null when they are from different groups: a bed is not cheaper than gloves. */
export function cheapest(products: ShopProduct[]): string | null {
    if (products.length < 2 || products.some((p) => p.group !== products[0]!.group)) return null;
    const each = products.map((p) => p.price / pieces(p.unit));
    const low = Math.min(...each);
    return each.filter((e) => e === low).length === 1 ? products[each.indexOf(low)]!.id : null;
}

export type ShelfState = 'good' | 'soon' | 'ended' | 'back';
export const shelfWords: Record<ShelfState, string> = { good: 'Good', soon: 'Ends soon', ended: 'Ended', back: 'Called back' };
/** Hours in the words of a working day of nine hours. */
export const hoursWords = (hours: number): string => (hours === 9 ? '1 working day' : `${hours} working ${hours === 1 ? 'hour' : 'hours'}`);
/** Enough for how long? Counted with what went out in the last 28 days. */
export const lastsWords = (days: number | null): string => (days === null ? 'Nothing went out in 4 weeks' : days === 0 ? 'Empty today' : days > 180 ? 'Enough for more than 6 months' : `Enough for about ${days} ${days === 1 ? 'day' : 'days'}`);
