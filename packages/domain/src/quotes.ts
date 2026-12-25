import type { Door } from './machines';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';

export type QuoteStage = 'asked' | 'check' | 'sent' | 'accepted' | 'no' | 'declined' | 'withdrawn' | 'ended';
export interface QuoteLine { product: string; name: string; unit: string; amount: number; price: number; /** In the store on that day. */ store: number }
export interface QuoteFacts { id: string; number: number; stage: QuoteStage; version: number; need: string; total: number | null; vat: number | null; days: number | null; until: string | null; /** The last day is over. */ over: boolean; words: string | null; reason: string | null; saved: number; lines: QuoteLine[] }
export interface CentreQuote extends QuoteFacts { vendor: { id: string; name: string; phone: string }; by: string; ways: string[]; payDays: number; returnDays: number; cheapest: boolean; fastest: boolean; mayYes: boolean; asked: boolean; order: { id: string; number: number } | null }
export interface AskFile { ask: string; need: string; at: string; delivery: Door; quotes: CentreQuote[] }
export interface CentreQuotes { numbers: { wait: number; read: number; yes: number; saved: number }; asked: { ask: string; need: string; at: string; vendors: string[]; answers: number; best: number | null; open: boolean; yes: boolean; until: string | null }[]; may: { ask: boolean } }
export interface VendorQuoteRow extends QuoteFacts { centre: string; at: string; late: boolean; answerBy: string; owner: { id: string; name: string } | null; mine: boolean }
export interface VendorQuotes { numbers: { answer: number; check: number; open: number; won: number; closed: number }; quotes: VendorQuoteRow[]; months: { labels: string[]; values: number[] }; head: boolean; discount: number; maySetDiscount: boolean }
export interface VendorQuote extends VendorQuoteRow { delivery: { address: string; person?: string; phone?: string }; store: { id: string; name: string; unit: string; price: number; days: number }[]; people: { id: string; name: string }[]; may: { answer: boolean; release: boolean }; discount: number; head: boolean; orderId: string | null }

export const quoteWords: Record<QuoteStage, { centre: string; vendor: string; area: Area }> = {
    asked: { centre: 'Waits for the vendor', vendor: 'Write a price', area: 'day' }, check: { centre: 'Waits for the vendor', vendor: 'Head office decides', area: 'control' }, sent: { centre: 'Decide', vendor: 'The centre decides', area: 'store' }, accepted: { centre: 'You said yes', vendor: 'They said yes', area: 'money' },
    no: { centre: 'You said no', vendor: 'They said no', area: 'setup' }, declined: { centre: 'The vendor said no', vendor: 'You said no', area: 'support' }, withdrawn: { centre: 'Not needed', vendor: 'Not needed any more', area: 'setup' }, ended: { centre: 'Ended', vendor: 'Ended', area: 'setup' },
};

/** Percent under the store price. Rounded down, so nobody promises more than there is. */
export const under = (store: number, price: number): number => (store <= 0 ? 0 : Math.max(0, Math.floor((100 * (store - price)) / store)));

/** "1 450,50" and "1450.5" are the same. Null: this is no price. The server reads it again. */
export function cents(typed: string): number | null {
    const text = typed.replace(/[\sR]/gi, '').replace(',', '.');
    return /^\d{1,9}(\.\d{1,2})?$/.test(text) ? Math.round(Number(text) * 100) : null;
}
/** Does this price need a yes of head office? One line counts, not the sum. */
export const needsHead = (lines: { store: number; price: number }[], limit: number): boolean => lines.some((l) => l.price * 100 < l.store * (100 - limit));
