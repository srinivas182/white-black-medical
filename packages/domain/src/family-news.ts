import type { SpecialPatient } from './specialists';
import { t } from './words';
import data from '../wards.json' with { type: 'json' };

export type NewsTopic = keyof typeof data.topics;
export type NewsKind = keyof typeof data.news;
export const newsKinds = data.news as Record<NewsKind, { title: string; topic: NewsTopic }>;
export const newsTopics = Object.keys(data.topics) as NewsTopic[];

export interface VisitHours { days: number[]; from: string; until: string }
export interface Visits { hours: VisitHours[]; /** At the bed at one time. */ people: number | null; words: string; breaks: { from: string; until: string; words: string }[] }
export interface NewsLine { id: string; kind: NewsKind; words: string | null; at: string }

/** For the family, behind the code. */
export interface FamilyPage { centre: string; look: { colour: string | null; logo: string | null }; patient: string; person: string; topics: NewsTopic[]; news: NewsLine[]; /** Null: not for this person, or nobody has written it. */ visits: Visits | null; today: string }

/** For the patient. */
export interface MyRelative { id: string; name: string; phone: string; who: string; yes: boolean; topics: NewsTopic[]; way: 'app' | 'paper' | 'hospital'; code: string | null; stopped: boolean; told: NewsLine[] }
export interface MyFamilyRow { id: string; link: string; who: string; self: boolean; centre: string; /** Null: is there now. */ day: string | null; people: MyRelative[]; visits: Visits | null; today: string }
export interface MyFamilyPage { rows: MyFamilyRow[]; most: number }

/** For the ward. */
export interface WardRelative { id: string; name: string; phone: string; who: string; yes: boolean; topics: NewsTopic[]; way: 'app' | 'paper' | 'hospital'; words: string | null; /** Null: the patient. */ by: string | null; at: string | null; code: string | null; stopped: boolean; read: string | null; news: (NewsLine & { by: string; failed: boolean })[] }
export interface StayNews { id: string; number: number; open: boolean; patient: SpecialPatient; people: WardRelative[]; most: number; asked: { name: string; phone: string; who: string } | null; visits: Visits | null; today: string; can: { write: boolean; tell: boolean } }
export interface NewsBoard {
    rows: { id: string; number: number; name: string; place: string | null; people: number; stopped: number; last: string | null; today: boolean }[]; elsewhere: number; today: string; chart: { labels: string[]; told: number[]; read: number[] };
    times: { ward: string | null; name: string | null; hours: VisitHours[]; people: number | null; words: string }[]; breaks: { id: string; ward: string | null; from: string; until: string; words: string }[]; wards: { id: string; name: string }[]; can: { times: boolean; setup: boolean };
}

export const topicWords = (k: NewsTopic): string => ({ here: t`That I am here, and when to visit`, home: t`When I go home`, word: t`A short word from the ward` })[k];

/** The fixed sentences. No illness, no result, no name of a ward. */
export function newsText(n: { kind: NewsKind; words: string | null }, name: string): string {
    switch (n.kind) {
        case 'here': return t`${name} is with us and is looked after.`;
        case 'moved': return t`${name} has another bed now. Please ask at the desk where to go.`;
        case 'call': return t`We would like to talk with you. Please call us when you can.`;
        case 'home': return t`${name} may go home soon. Please talk with the ward about the time.`;
        case 'word': return n.words ?? '';
    }
}

/** Read and typed in two parts. */
export const shownNewsCode = (code: string): string => `${code.slice(0, 3)} ${code.slice(3)}`;

const dayNames = (): string[] => [t`Mon`, t`Tue`, t`Wed`, t`Thu`, t`Fri`, t`Sat`, t`Sun`];
/** "Mon to Fri", "Sat, Sun", "Each day". */
export function daysInWords(days: number[]): string {
    const names = dayNames();
    if (days.length === 7) return t`Each day`;
    const row = days.length > 2 && days.every((d, i) => i === 0 || d === days[i - 1]! + 1);
    return row ? t`${names[days[0]! - 1]!} to ${names[days[days.length - 1]! - 1]!}` : days.map((d) => names[d - 1]!).join(', ');
}

/** What counts on this day. A day that is different comes first, whatever the usual hours say. */
export function visitsOn(v: Visits, iso: string): { different: string | null; hours: VisitHours[] } {
    const day = new Date(`${iso}T12:00:00Z`).getUTCDay() || 7;
    return { different: v.breaks.find((b) => b.from <= iso && iso <= b.until)?.words ?? null, hours: v.hours.filter((h) => h.days.includes(day)) };
}
