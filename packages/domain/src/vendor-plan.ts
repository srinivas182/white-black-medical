import book from '../vendor-plan.json' with { type: 'json' };

export type AimKey = 'answered' | 'arrived' | 'clean';
export type VendorTrouble = keyof typeof book.trouble;
export interface Aim { key: AimKey; title: string; what: string; aim: number; /** Orders that can be judged. */ of: number; good: number }
export interface Goal { key: string; title: string; of: number; now: number }
export interface TrialStep { key: string; title: string; what: string; done: { ok: boolean; words: string; by: string; day: string } | null }
export interface VendorStart { id: string; name: string; town: string; opened: string; branches: number; products: number; orders: number; aims: Aim[]; trial: TrialStep[]; troubles: VendorTrouble[] }
export interface FirstOrdersPage { goals: Goal[]; aims: Aim[]; first: number; vendors: VendorStart[]; more: number; find: string; weeks: { labels: string[]; ordered: number[]; arrived: number[] }; why: { name: string; value: number }[]; mayTry: boolean }

export const vendorTroubles = book.trouble as Record<VendorTrouble, { title: string; todo: string }>;
export const aimShare = (a: Pick<Aim, 'of' | 'good'>): number | null => (a.of === 0 ? null : Math.floor((100 * a.good) / a.of));
/** Too few orders say nothing: below five we show the number and do not judge. */
export const aimState = (a: Aim): 'none' | 'early' | 'good' | 'under' => { const s = aimShare(a); return s === null ? 'none' : s >= a.aim ? (a.of < 5 ? 'early' : 'good') : a.of < 5 ? 'early' : 'under'; };
export function firstOrdersHead(p: Pick<FirstOrdersPage, 'goals' | 'aims' | 'vendors'>): { title: string; note: string } {
    const call = p.vendors.filter((v) => v.troubles.length > 0).length;
    const under = p.aims.filter((a) => aimState(a) === 'under');
    if (under.length > 0) return { title: `${under[0]!.title}: ${aimShare(under[0]!)} of 100`, note: `The aim is ${under[0]!.aim}. Look below which vendor it is.` };
    const open = p.goals.find((g) => g.now < g.of);
    if (!open) return { title: 'The start is done', note: 'All numbers are reached. Now more vendors can come.' };
    return { title: `${open.title}: ${open.now} of ${open.of}`, note: call === 0 ? 'No vendor needs a call now.' : `${call} ${call === 1 ? 'vendor needs' : 'vendors need'} a call.` };
}
