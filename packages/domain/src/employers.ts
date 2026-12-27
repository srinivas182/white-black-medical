import data from '../employers.json' with { type: 'json' };
import { t } from './words';

type Area = 'setup' | 'centres' | 'money' | 'day' | 'store' | 'support' | 'control';
export const employerRules = data;
export type FitKind = 'fit' | 'limits' | 'unfit';
export const kinds = data.kinds as FitKind[];
/** What a doctor decides. The worker and the employer read the same words. */
export const kindWords: Record<FitKind, { title: string; words: string; area: Area }> = {
    fit: { title: 'Fit for this work', words: 'This person can do this work.', area: 'money' },
    limits: { title: 'Fit, with limits', words: 'This person can do this work, but not everything.', area: 'day' },
    unfit: { title: 'Not fit until a day', words: 'This person cannot do this work until this day.', area: 'support' },
};
export const wayWords = { app: 'In the own account', paper: 'Signed on paper', here: 'Said here, to one of us' } as const;

export interface EmployerRow { id: string; name: string; until: string; left: number; state: 'on' | 'ended' | 'stopped' }
export interface GroupDay { id: string; employer: string; day: string; starts: string; ends: string; what: string; place: 'here' | 'there'; address: string; room: number; booked: number; came: number; missed: number }
export interface Months { labels: string[]; came: number[]; missed: number[] }
export interface ToInvoice { employer: string; name: string; month: string; title: string; people: number; cents: number }
export interface Worker { id: string; name: string; number: string; job: string; phone: boolean }
export interface EmployersBoard {
    employers: (EmployerRow & { workers: number; owes: number | null })[]; days: GroupDay[]; noPaper: { worker: string; name: string; employer: string; day: string; dayId: string; filed: boolean }[]; noYes: number | null;
    money: { open: number; late: number; toInvoice: ToInvoice[] } | null; months: Months; today: string; may: { keep: boolean; bill: boolean };
}
export interface Check { key: string; name: string; cents: number; vat_kind: string }
export interface BillRow { id: string; number: number; title: string; day: string; due: string; total: number; people: number; paidOn: string | null; credit: number | null; state: 'open' | 'late' | 'paid' | 'back' }
export interface EmployerPage extends EmployerRow {
    contact: string; address: string; vatNumber: string; agreedOn: string; payDays: number; checks: Check[]; stopped: { at: string; why: string } | null;
    people: { id: string; name: string; phone: string; state: 'invited' | 'ended' | 'active' | 'stopped' }[]; workers: (Worker & { filed: boolean })[]; days: GroupDay[]; invoices: BillRow[] | null; toInvoice: ToInvoice[]; today: string; may: { keep: boolean; bill: boolean };
}
export interface DaySeat { id: string; at: string; state: 'booked' | 'came' | 'missed'; worker: Worker; file: { id: string; name: string; number: number } | null; billed: boolean; paper: { id: string; number: number; yes: boolean } | null }
export interface DayPage extends GroupDay { employerId: string; state: 'open' | 'off'; on: boolean; free: string[]; today: string; seats: DaySeat[]; others: Worker[]; may: { desk: boolean; sign: boolean; keep: boolean } }
/** All that stands on the paper. There is no place for an illness. */
export interface Paper { id: string; number: number; kind: FitKind; limits: string; until: string | null; at: string; worker: string; job: string; employer: string; doctor: string; registration: string; centre: string; address: string | null }
export interface PaperRow extends Paper { workerId: string; /** A newer one took its place. */ old: boolean; /** A yes is possible. */ open: boolean; yes: { at: string; way: keyof typeof wayWords } | null; before: boolean; looks: { id: number; person: string; at: string }[] }
export interface FitPage {
    worker: Worker; employer: { id: string; name: string; on: boolean }; file: { id: string; name: string; number: number; born: string } | null; papers: PaperRow[]; dayId: string | null; came: { day: string; what: string } | null; today: string; registered: boolean; may: { sign: boolean; desk: boolean };
}
export interface MyPaper extends PaperRow { link: string; who: string }
export interface MyWork { rows: MyPaper[] }
export interface CompanyHome { days: GroupDay[]; numbers: { workers: number; papers: number; owed: number; late: number }; months: Months; until: string; left: number }
export interface CompanyDay extends GroupDay { free: string[]; over: boolean; seats: { id: string; workerId: string; name: string; at: string; state: 'booked' | 'came' | 'missed' }[] }
export interface CompanyBook { days: CompanyDay[]; workers: Worker[]; today: string }
export interface CompanyPapers { rows: (Paper & { staffNumber: string })[]; without: string[]; today: string }
export interface GroupInvoice {
    id: string; number: number; title: string; day: string; due: string; lines: { /** Visits of an earlier month can stand here, when they were marked late. */ day: string; name: string; many: number; cents: number; vat_rate: number; amount: number; vat: number }[]; total: number; vat: number; employerId: string; paidOn: string | null; credit: { number: number; day: string; why: string } | null;
    details: { centre: string; address: string; vatNumber: string | null; bank: string; employer: string; employerAddress: string | null; employerVat: string | null };
}

export function employerSays(e: Pick<EmployerRow, 'state' | 'left'>): { area: Area; words: string } {
    if (e.state === 'stopped') return { area: 'control', words: 'Stopped' };
    if (e.state === 'ended') return { area: 'control', words: 'Agreement has ended' };
    return e.left <= data.soonDays ? { area: 'day', words: e.left <= 0 ? 'Ends today' : `Ends in ${e.left} ${e.left === 1 ? 'day' : 'days'}` } : { area: 'money', words: 'Open' };
}
export const billSays: Record<BillRow['state'], { area: Area; words: string }> = { open: { area: 'day', words: 'To pay' }, late: { area: 'support', words: 'Late' }, paid: { area: 'money', words: 'Paid' }, back: { area: 'control', words: 'Taken back' } };

const daysTo = (from: string, to: string): number => Math.round((Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86_400_000);
/** Which day somebody has to look again. A paper without a day has none. */
export function paperSays(p: Pick<Paper, 'kind' | 'until'>, today: string): { area: Area; words: string } {
    const left = p.until === null ? null : daysTo(today, p.until);
    if (left !== null && left < 0) return { area: 'control', words: 'Its day has passed' };
    if (left !== null && left <= data.soonDays && p.kind === 'fit') return { area: 'day', words: left === 0 ? 'Look again today' : `Look again in ${left} ${left === 1 ? 'day' : 'days'}` };
    return { area: kindWords[p.kind].area, words: kindWords[p.kind].title };
}
/** The next step of the worker. Shown in the own language. */
export function mineSays(p: Pick<PaperRow, 'yes' | 'old' | 'open' | 'before'>): { area: Area; words: string } {
    if (p.yes) return p.open ? { area: 'money', words: t`Your employer can see it` } : { area: 'control', words: t`Closed for your employer` };
    if (p.old) return { area: 'control', words: t`There is a newer one` };
    if (!p.open) return { area: 'control', words: t`Closed for your employer` };
    return p.before ? { area: 'control', words: t`You stopped it` } : { area: 'day', words: t`Read it, then decide` };
}
/** One person in each line: how many will come in, and which lines miss the work. */
export function listLooks(typed: string): { people: number; without: number[] } {
    const rows = typed.split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
    return { people: rows.length, without: rows.flatMap((r, i) => ((r.split(/[;\t]/)[2] ?? '').trim() ? [] : [i + 1])) };
}
/** Papers that count today, by what they say. Only what the employer has in the hand already. */
export const byKind = (rows: Pick<Paper, 'kind' | 'until'>[], today: string): { name: string; value: number }[] => kinds.map((k) => ({ name: kindWords[k].title, value: rows.filter((r) => r.kind === k && !(r.until && r.until < today)).length })).filter((r) => r.value > 0);
