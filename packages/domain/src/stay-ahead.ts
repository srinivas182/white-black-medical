import type { PlanBed } from './bed-board';
import type { SpecialPatient } from './specialists';
import type { MyCosts } from './stay-cases';
import type { EstimateLine } from './stay-prices';
import { t } from './words';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';

/* ---------- The hospital ---------- */
export interface ComingState { form: boolean; /** Without an answer. */ papers: number; /** Answered with no. */ no: number; ready: boolean }
export interface ComingRow extends ComingState { id: string; name: string; number: number; day: string; time: string | null; days: number; ward: string | null; cost: boolean; inApp: boolean; told: boolean }
export interface ComingCan { plan: boolean; cost: boolean; papers: boolean; reads: boolean }
export interface ComingBoard { rows: ComingRow[]; /** People of other wards. Not named. */ elsewhere: number; today: string; can: ComingCan; chart: { labels: string[]; ready: number[]; open: number[] }; papers: number; things: number }
export interface ComingNewPage { find: string; found: ComingPerson[]; patient: ComingPerson | null; wards: { id: string; name: string }[]; doctors: { id: string; name: string }[]; today: string }
export interface ComingPerson { id: string; name: string; number: number; born: string }
export interface StayHealth { medicines: string; allergies: string; more: string }
export interface StayAbout { callName: string; callPhone: string; callWho: string; food: string; help: string }
export interface StayCostLine { id: number; total: number; least: number; most: number; words: string | null; by: string; at: string }
export interface ComingFile extends ComingState {
    id: string; patient: SpecialPatient; day: string; time: string | null; nights: number | null; state: 'planned' | 'here' | 'off'; stay: string | null; days: number; ward: string | null; doctor: string | null; /** Null: not for this person. */ why: string | null; off: string | null;
    health: StayHealth | null; about: StayAbout | null; filled: string | null; writer: string | null; toldBy: string | null; /** For somebody without the app. */ write: boolean; packed: number; things: number; answers: { id: string; title: string; body: string; /** The words have changed since. */ old: boolean; answer: boolean | null; by: string | null; /** Somebody of the hospital wrote it down. */ writer: string | null; at: string | null }[];
    costs: StayCostLine[]; aid: { name: string; said: string | null; left: string | null; cents: number | null } | null; told: string | null; reminded: string | null; can: ComingCan; today: string; /** Null: the live board is off. */ bed: PlanBed | null;
}
export interface StayPapersPage { papers: { id: string; title: string; body: string; no: string; since: string }[]; things: { id: string; words: string }[] }

/** What the hospital has to look at, the most important first. */
export function comingLook(r: ComingState): { area: Area; words: string } {
    if (r.no > 0) return { area: 'support', words: r.no === 1 ? 'Said no to a paper' : `Said no to ${r.no} papers` };
    if (r.ready) return { area: 'money', words: 'Ready' };
    const open = [r.form ? null : 'form', r.papers === 0 ? null : r.papers === 1 ? '1 paper' : `${r.papers} papers`].filter(Boolean).join(', ');
    return { area: 'day', words: `Open: ${open}` };
}
export const daysWords = (days: number): string => (days === 0 ? 'Today' : days === 1 ? 'Tomorrow' : `In ${days} days`);
export const nightsWords = (n: number | null): string => (n === null ? 'Nobody can say how long' : n === 0 ? 'Home on the same day' : n === 1 ? 'About 1 night' : `About ${n} nights`);

/* ---------- The patient ---------- */
export interface MyStayRow {
    id: string; link: string; who: string; centre: string; state: 'planned' | 'off'; day: string; time: string | null; days: number; nights: number | null; doctor: string | null; form: boolean; ready: boolean; health: StayHealth | null; about: StayAbout | null;
    /** From the passport, before the form was sent once. */ own: { medicines: string; allergies: string } | null; papers: { id: string; title: string; body: string; no: string; answer: boolean | null; at: string | null }[];
    /** Null: nothing was asked. */ deposit?: { asked: number; paid: number; words: string | null } | null; /** What the medical aid said. Null: nobody has asked. */ aid?: 'asked' | 'yes' | 'part' | 'no' | null;
    cost: { total: number; least: number; most: number; words: string | null; at: string | null; /** How it was counted. */ lines?: EstimateLine[] } | null; things: { id: string; words: string; packed: boolean }[];
}
export interface MyStayPage { rows: MyStayRow[]; /** Stays that go on now, with their costs. */ now?: MyCosts[] }

export const stayDays = (days: number): string => (days === 0 ? t`Today` : days === 1 ? t`Tomorrow` : t`In ${days} days`);
export const stayNights = (n: number | null): string | null => (n === null ? null : n === 0 ? t`You go home on the same day, most likely.` : n === 1 ? t`You stay about 1 night.` : t`You stay about ${n} nights.`);
export const aidWords = (state: 'asked' | 'yes' | 'part' | 'no'): string => ({ asked: t`The hospital has asked your medical aid. There is no answer yet.`, yes: t`Your medical aid said yes to this stay. A yes is not a promise to pay everything.`, part: t`Your medical aid said yes to a part. Ask the hospital what you pay yourself.`, no: t`Your medical aid said no. Please call the hospital before you come.` })[state];
/** Two steps count: the form and the papers. What to bring is a help, not a duty. */
export const staySteps = (r: Pick<MyStayRow, 'form' | 'papers'>): [number, number] => [(r.form ? 1 : 0) + r.papers.filter((p) => p.answer !== null).length, 1 + r.papers.length];
export const firstForm = (r: Pick<MyStayRow, 'health' | 'about' | 'own'>): StayHealth & StayAbout => ({ medicines: r.health?.medicines ?? r.own?.medicines ?? '', allergies: r.health?.allergies ?? r.own?.allergies ?? '', more: r.health?.more ?? '', callName: r.about?.callName ?? '', callPhone: r.about?.callPhone ?? '', callWho: r.about?.callWho ?? '', food: r.about?.food ?? '', help: r.about?.help ?? '' });
