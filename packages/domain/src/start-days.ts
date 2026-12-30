import book from '../start-days.json';
import { emptyHours, emptyWords } from './hospital-care';
import type { PlanMissing } from './ward-plan';

type Area = 'centres' | 'money' | 'day' | 'setup' | 'store';
export type Department = 'theatre' | 'emergency';
export type StartState = 'none' | 'date' | 'live' | 'over' | 'back';
export interface StartHelp { id: string; day: string; from: number; until: number; who: string }
export interface StartRow { key: Department; state: StartState; goes: string | null; late: boolean; since: string | null; done: number; of: number; signs: number; open: number; serious: number; talked: string | null }
export interface FirstDaysPage { today: string; rows: (StartRow & { help: StartHelp[] })[]; may: { run: boolean } }
export interface StartPoint { id: string; talk: string; serious: boolean; words: string; day: string; done: { words: string; by: string; at: string } | null }
interface Who { id: string; name: string }
export interface FirstDaysOne {
    today: string; row: StartRow; missing: PlanMissing[]; print: string; /** The hospital has both. */ other: boolean; leads: { doctor: string; nurse: string; doctorId: string; nurseId: string } | null; ready: { key: string; words: string; done: { by: string; at: string } | null }[];
    signs: { kind: 'doctor' | 'nurse'; name: string; words: string; at: string; old: boolean }[]; helps: StartHelp[]; talks: { id: string; day: string; words: string; by: string; at: string }[]; points: StartPoint[]; /** Days since a serious point was written. Null: one is open, or it has not begun. */ quiet: number | null;
    chart: { days: string[]; many: number[]; minutes: (number | null)[] }; story: { kind: 'date' | 'live' | 'over' | 'back'; day: string | null; words: string | null; by: string; at: string }[]; doctors: Who[]; nurses: Who[]; may: { run: boolean; sign: 'doctor' | 'nurse' | null };
}

export const talkWords = book.rules.words;
export const mostPoints = book.rules.mostPoints;
export const departments: Record<Department, { title: string; many: string; minutes: string; about: string }> = {
    theatre: { title: 'Theatre', many: 'Finished operations', minutes: 'Between two operations', about: 'From the moment when one patient leaves a room until the next one comes in. Only where both times are written' },
    emergency: { title: 'Emergency department', many: 'People who came', minutes: 'From coming to going', about: 'On the day when somebody came. Who is still here is not counted' },
};
export const startStates: Record<StartState, { words: string; area: Area }> = { none: { words: 'No day yet', area: 'setup' }, date: { words: 'Has a day', area: 'day' }, live: { words: 'First days', area: 'centres' }, over: { words: 'Works with it', area: 'money' }, back: { words: 'Went back', area: 'store' } };
export const startStory: Record<FirstDaysOne['story'][number]['kind'], string> = { date: 'Day', live: 'It began', over: 'The first days are over', back: 'It went back to the old way' };

/** What a person has to do now, the most pressing first. Empty: nothing that we know. */
export function startNeeds(r: StartRow, today: string): string[] {
    return [
        ...(r.serious ? [r.serious === 1 ? 'A serious point is open' : `${r.serious} serious points are open`] : []),
        ...(r.state === 'live' && r.talked !== today ? ['No talk today yet'] : []), ...(r.late ? ['The day has passed'] : []),
        ...(['none', 'date', 'back'].includes(r.state) ? (r.of === 0 ? ['The list is not written'] : r.done < r.of ? [`${r.of - r.done} of ${r.of} not ready`] : r.goes && r.signs < 2 ? [r.signs === 0 ? 'Nobody has signed' : 'One lead has signed'] : []) : []),
        ...(r.open > r.serious ? [r.open - r.serious === 1 ? 'One point is open' : `${r.open - r.serious} points are open`] : []),
    ];
}
export function startHead(r: StartRow, today: string, spoken: (day: string) => string): { title: string; text: string } {
    const needs = startNeeds(r, today);
    const title = r.serious ? needs[0]! : r.state === 'live' ? (r.talked === today ? 'It runs, and you have talked today' : 'Talk together today') : r.state === 'over' ? 'It works with the program' : r.goes ? (r.late ? 'The day has passed' : r.goes === today ? 'Today is the day' : `It begins on ${spoken(r.goes)}`) : 'It has no day yet';
    const rest = needs.filter((n) => n !== title && !(r.state === 'live' && n === 'No talk today yet'));
    return { title, text: rest.length ? `${rest.join('. ')}.` : r.state === 'live' ? 'Is anything not safe? A few minutes are enough.' : r.state === 'none' || r.state === 'back' ? 'Until then you work as you do now.' : 'Nothing waits.' };
}
/** Who stands beside the team on a day. The emergency department is open day and night, so its empty hours are named. */
export function helpWords(helps: StartHelp[], day: string, of: Department): string {
    const here = helps.filter((h) => h.day === day);
    if (here.length === 0) return 'Nobody yet';
    if (of === 'theatre') return here.length === 1 ? 'One person' : `${new Set(here.map((h) => h.who)).size} people`;
    return emptyWords(emptyHours(here, day));
}
/** Now, or later on this day. */
export function helpNow(helps: StartHelp[], day: string, minute: number): string[] {
    return [...new Set(helps.filter((h) => h.day === day && h.from <= minute && minute < h.until).map((h) => h.who))];
}
export const quietWords = (n: number | null, serious: number): string => (serious ? 'Open now' : n === null ? 'Not begun' : n === 1 ? '1 day' : `${n} days`);
