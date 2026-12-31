type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export interface Aim { came: number; target: number; until: string }
export interface Months { labels: string[]; values: number[] }
/** How far a centre is. Null: its owner has not agreed that the partner sees it. */
export interface Far { package: string; done: number; of: number; step: string | null; ready: boolean; came: boolean; quiet: number }
export interface PartnerCentre { id: string; name: string; since: string; open: boolean; ended: boolean; far: Far | null }
export interface PartnerHome {
    link: string | null; centres: PartnerCentre[]; aim: Aim; asked: { number: number; name: string; town: string; stage: 'new' | 'checking'; on: string }[];
    numbers: { centres: number; asked: number; quiet: number }; months: Months;
}
export type TalkState = 'talk' | 'shown' | 'asked' | 'no';
export interface Talk { id: string; name: string; town: string; state: TalkState; note: string; next: string | null; by: string; on: string }
export interface TalksPage { today: string; due: number; counts: Record<TalkState, number>; talks: Talk[] }
export type TermState = 'hq' | 'partner' | 'yes' | 'no';
export interface Term { id: string; from: string; percent: number; once: number; months: number; target: number; words: string; state: TermState; made: string; yes: { by: string; on: string } | null; why: string | null; /** For HQ only. */ by?: string; mine?: boolean }
export interface FeeLine { invoice: string; number: number; centre: string; month: string; cents: number }
export interface Paper { id: string; number: number; on: string; total: number; paid: string | null; lines: FeeLine[]; by?: string; paidBy?: string | null; mine?: boolean }
export interface MoneyPage { today: string; open: { ready: FeeLine[]; total: number; waits: number }; terms: Term[]; papers: Paper[]; paid: number; months: Months }
export interface PartnerRow { id: string; name: string; town: string; ended: boolean; centres: number; aim: Aim; open: number; unpaid: number; next: 'agree' | 'partner' | 'terms' | '' }
export interface PartnersPage { partners: PartnerRow[]; numbers: { partners: number; centres: number; open: number; unpaid: number }; months: Months }
export interface PartnerPage extends PartnerHome {
    partner: { id: string; name: string; town: string; since: string; ended: { on: string; by: string; why: string } | null };
    people: PartnerPerson[]; talks: Record<TalkState, number>; money: MoneyPage;
}
export interface PartnerPerson { id: string; name: string; phone: string; role: 'lead' | 'helper'; state: 'invited' | 'active' | 'over' }
export interface BranchMonth { month: string; orders: number; worth: number; target: number | null; fee: number | null; earned: number | null }
export interface BranchAimsPage { branch: { id: string; name: string; town: string }; months: BranchMonth[]; left: number; first: string; waiting: number; aims: { id: string; from: string; fee: number; target: number; by: string }[] }

export const talkStates: Record<TalkState, { title: string; area: Area }> = {
    talk: { title: 'We talk', area: 'centres' }, shown: { title: 'Has seen it', area: 'control' }, asked: { title: 'Asks to join', area: 'money' }, no: { title: 'Said no', area: 'setup' },
};
const n = (count: number, one: string, many: string): string => `${count} ${count === 1 ? one : many}`;

/** Against the target, without a word on good or bad. */
export function aimSays(a: Aim): string {
    if (a.target === 0) return `${n(a.came, 'new centre', 'new centres')} in these three months. No target is agreed`;
    const left = a.target - a.came;
    return left <= 0 ? `The target of ${a.target} is reached` : `${left} more to the target of ${a.target}`;
}
export const share = (done: number, target: number): number => (target <= 0 ? 0 : Math.min(100, Math.round((100 * done) / target)));

/** What is agreed, as a person says it. Money comes in as text, because each country writes it in its own way. */
export function termSays(t: Pick<Term, 'percent' | 'months'>, once: string | null): string {
    const parts = [t.percent > 0 ? `${String(t.percent).replace('.', ',')}% of what a centre has paid to us, without VAT, for ${n(t.months, 'month', 'months')}` : '', once ? `${once} when a centre has paid its first invoice` : ''].filter(Boolean);
    return parts.length === 0 ? 'No fee' : parts.join(', and ');
}
export function farSays(f: Far | null): string {
    if (f === null) return 'The owner has not opened this for you';
    if (f.ready) return 'The set-up is done';
    if (!f.came) return 'Nobody has signed in yet';
    return `${f.done} of ${f.of} steps. Next: ${f.step ?? 'almost ready'}`;
}
