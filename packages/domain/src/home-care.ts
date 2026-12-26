import { say, t } from './words';
import data from '../home-care.json' with { type: 'json' };

export type HomeTime = keyof typeof data.times;
export type TickState = keyof typeof data.states;
export const homeTimes = data.times;
export const homeRules = { mostTasks: data.mostTasks, mostDays: data.mostDays };
export interface HomeTask { id: string; what: string; medicine: boolean; times: HomeTime[]; /** 1 is Monday. Empty: each day. */ days: number[] }
export interface HomeRow { task: string; what: string; medicine: boolean; time: HomeTime; state: TickState | null; note: string | null; at: string | null }
export interface HomeDay { day: string; rows: HomeRow[] }
export interface HomeList {
    id: string; /** Only for who gave it. */ personId?: string | null; person: string; state: 'asked' | 'on' | 'refused' | 'stopped' | 'ended'; until: string; call: { name: string; phone: string } | null;
    helper?: { name: string; phone: string } | null; looked?: string | null; tasks: HomeTask[]; days: HomeDay[];
}
export interface HomePage {
    may: boolean; today: string; emergency: { title: string; number: string }[]; mostDays: number; lateDays: number;
    people: { id: string; name: string; otherAdult: boolean; /** Own medicines from the passport. */ medicines: string[] }[]; given: HomeList[]; helping: HomeList[];
}
export interface TaskSaid { what: string; medicine: boolean; times: HomeTime[]; days: number[] }
export interface Tick { task: string; day: string; time: HomeTime; state: TickState; note: string; key: string; at: string }

export const weekdays = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
export const listWords: Record<HomeList['state'], string> = { asked: 'Waits for a yes', on: 'Helps now', refused: 'Said no', stopped: 'Closed', ended: 'Over' };
export const whenWords = (k: Pick<HomeTask, 'times' | 'days'>): string => `${k.times.map((x) => say(homeTimes[x])).join(', ')}. ${k.days.length ? k.days.map((d) => say(weekdays[d - 1]!)).join(', ') : t`Each day`}`;

/** A tap on a phone without internet shows at once. What waits is laid over what the server knew. */
export function withTicks(list: HomeList, waiting: Tick[]): HomeList {
    return { ...list, days: list.days.map((d) => ({ ...d, rows: d.rows.map((r) => {
        const own = waiting.filter((t) => t.task === r.task && t.day === d.day && t.time === r.time).at(-1);
        return own ? { ...r, state: own.state, note: own.note || null, at: null } : r;
    }) })) };
}
export const doneOf = (d: HomeDay | undefined): { done: number; all: number } => ({ done: d?.rows.filter((r) => r.state === 'done').length ?? 0, all: d?.rows.length ?? 0 });

/** After midnight without internet the phone still has the list of yesterday. Then it builds today from the tasks. */
export function daysFor(list: HomeList, today: string): HomeDay[] {
    if (list.days[0]?.day === today || today > list.until) return list.days;
    const weekday = new Date(`${today}T12:00:00Z`).getUTCDay() || 7;
    const rows = (Object.keys(homeTimes) as HomeTime[]).flatMap((time) => list.tasks.filter((t) => t.times.includes(time) && (!t.days.length || t.days.includes(weekday))).map((t) => ({ task: t.id, what: t.what, medicine: t.medicine, time, state: null, note: null, at: null })));
    return [{ day: today, rows }, ...list.days];
}
