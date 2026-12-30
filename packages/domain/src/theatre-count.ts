import type { CountStateKey, TheatreSide } from './theatre';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export interface Off { name: string; found: number; want: number }
export interface Person { id: string; name: string }
export interface CountTime { words: string; last: boolean }
export interface CountRow { id: number; kind: 'in' | 'undo' | 'count' | 'settle' | 'without' | 'team' | 'nosample'; words: string; bad: boolean; by: string; second: string | null; at: string; /** Taken back later. */ gone: boolean }
export interface Sample {
    id: string; case: string; patient: string; file: number | null; number: number; code: string; what: string; side: TheatreSide; keep: string | null; over: string | null; by: string; second: string; at: string;
    gone: { who: string; to: string; by: string; at: string } | null; here: { number: string | null; by: string; at: string } | null; off: string | null; late: boolean;
}
export interface CountFile {
    id: string; name: string; number: number | null; born: string | null; what: string; side: TheatreSide; day: string; signed: boolean; may: boolean; carry: boolean; state: CountStateKey; off: Off[]; want: { name: string; n: number }[]; list: { items: string[]; times: CountTime[] } | null;
    settled: { picture: boolean; words: string; doctor: string; staff: string; at: string } | null; lines: CountRow[]; noSample: boolean; samples: Sample[]; people: Person[]; doctors: Person[]; surgeon: string;
}
export interface CountListPage { me: string; most: { items: number; times: number }; can: { write: boolean; sign: boolean }; chart: { labels: string[]; right: number[]; wrong: number[]; without: number[] }; lists: { id: string; items: string[]; times: CountTime[]; by: string; byId: string; at: string; signed: { by: string; at: string } | null }[] }
export interface SamplesPage { may: boolean; open: Sample[]; done: Sample[]; chart: { labels: string[]; here: number[]; open: number[] } }
export type SlotState = 'planned' | 'late' | 'in' | 'over' | 'out';
export interface PlanRow { id: string; slot: string; open: boolean; name: string; what: string; side: TheatreSide; urgent: boolean; room: string; from: string; till: string; surgeon: string; team: string[]; tools: string[]; anyway: string | null; by: string; began: string | null; ended: string | null; state: SlotState; clashes: string[] }
export interface PlanWait { id: string; name: string; what: string; side: TheatreSide; urgent: boolean; day: string; at: string | null; surgeon: string; /** This person reads the time at home. */ told: boolean }
export interface Place { id: string; kind: 'room' | 'tool'; name: string; minutes: number }
export interface PlanPage { day: string; today: string; now: string; can: { plan: boolean; places: boolean }; rows: PlanRow[]; waits: PlanWait[]; places: Place[]; people: (Person & { away: boolean })[]; chart: { labels: string[]; planned: number[]; real: number[] } }

/** "Example: swabs: 19 of 20. One is missing" */
export const offWords = (o: Off): string => { const n = Math.abs(o.want - o.found); return `${o.name}: ${o.found} counted, ${o.want} put in. ${o.found < o.want ? (n === 1 ? 'One is missing' : `${n} are missing`) : n === 1 ? 'One too many' : `${n} too many`}`; };
export const countLook: Record<CountStateKey, { area: Area; words: string }> = {
    none: { area: 'day', words: 'Nothing counted yet' }, open: { area: 'day', words: 'Last count missing' }, wrong: { area: 'store', words: 'The count is wrong' }, settled: { area: 'store', words: 'Wrong, with what was done' }, right: { area: 'money', words: 'The last count is right' }, without: { area: 'store', words: 'Not counted, with a reason' },
};
export function countHead(f: Pick<CountFile, 'state' | 'signed' | 'list' | 'want'>): { title: string; text: string } {
    if (f.state === 'wrong') return { title: 'Stop. The count is wrong', text: 'Say it aloud to the surgeon now. Look, and count again.' };
    if (f.state === 'settled') return { title: 'The count was not right', text: 'What was done stands below. It stays in the record.' };
    if (f.state === 'without') return { title: 'Nobody counted', text: 'The reason stands below.' };
    if (f.state === 'right') return { title: 'The last count is right', text: 'It does not prove that nothing was left behind.' };
    if (f.signed) return { title: 'Not written down here', text: 'The note is signed.' };
    if (!f.list) return { title: 'Your hospital has not signed its list', text: 'Until then count on your paper.' };
    return f.want.length === 0 ? { title: 'Count before it begins', text: 'Two people, aloud. Write down what goes onto the table.' } : { title: 'The last count is missing', text: 'Without it nobody can sign the note.' };
}
export const sampleLook = (s: Pick<Sample, 'gone' | 'here' | 'off' | 'late'>): { area: Area; words: string } => (s.off !== null ? { area: 'setup', words: 'Taken back' } : s.here ? { area: 'money', words: 'The laboratory has it' } : s.late ? { area: 'store', words: s.gone ? 'Nobody has said that it arrived' : 'Still in the theatre' } : s.gone ? { area: 'support', words: 'On the way' } : { area: 'day', words: 'In the theatre' });

export const slotLook: Record<SlotState, { area: Area; words: string }> = { planned: { area: 'centres', words: 'Planned' }, late: { area: 'day', words: 'Should have begun' }, in: { area: 'support', words: 'In the room' }, over: { area: 'store', words: 'Longer than planned' }, out: { area: 'money', words: 'Finished' } };
export function planHead(p: Pick<PlanPage, 'rows' | 'waits' | 'places'>): { state: 'bad' | 'look' | 'good'; title: string; text: string } {
    const bad = p.rows.filter((r) => r.clashes.length > 0).length;
    const urgent = p.waits.filter((w) => w.urgent).length;
    if (!p.places.some((x) => x.kind === 'room')) return { state: 'look', title: 'Write down your rooms first', text: 'Then each operation gets its place.' };
    if (urgent) return { state: 'bad', title: urgent === 1 ? 'One emergency has no room' : `${urgent} emergencies have no room`, text: 'Put it in now. It always gets in, also when something clashes.' };
    if (bad) return { state: 'bad', title: bad === 1 ? 'One operation does not fit' : `${bad} operations do not fit`, text: 'Below stands what clashes. A person moves it, never the program.' };
    if (p.rows.length === 0) return { state: 'good', title: 'Nothing is planned for this day', text: p.waits.length ? 'Take one from the list of those who wait.' : 'Nobody waits for a room.' };
    return { state: 'good', title: 'Everything fits', text: `${p.rows.length} ${p.rows.length === 1 ? 'operation' : 'operations'} on this day.` };
}

const minute = (at: string): number => Date.UTC(+at.slice(0, 4), +at.slice(5, 7) - 1, +at.slice(8, 10), +at.slice(11, 13), +at.slice(14, 16)) / 60_000;
export const lengthOf = (r: Pick<PlanRow, 'from' | 'till'>): number => minute(r.till) - minute(r.from);
/** Whole hours that the picture has to show, inside this day. */
export function hoursOf(day: string, rows: Pick<PlanRow, 'from' | 'till'>[]): { first: number; last: number } {
    const zero = minute(`${day} 00:00`);
    const all = rows.flatMap((r) => [Math.floor((minute(r.from) - zero) / 60), Math.ceil((minute(r.till) - zero) / 60)]);
    return { first: Math.max(0, Math.min(7, ...all)), last: Math.min(24, Math.max(17, ...all)) };
}
/** Place in the picture, as parts of a hundred. */
export function placeOf(day: string, r: Pick<PlanRow, 'from' | 'till'>, h: { first: number; last: number }): { left: number; width: number } {
    const at = (t: string) => Math.min(100, Math.max(0, ((minute(t) - minute(`${day} 00:00`)) / 60 - h.first) / (h.last - h.first) * 100));
    return { left: at(r.from), width: Math.max(1, at(r.till) - at(r.from)) };
}
/** The next free time of a room, rounded up to five minutes. Only filled in: the server looks again. */
export function nextFree(p: Pick<PlanPage, 'day' | 'today' | 'now' | 'rows' | 'places'>, room: string): string {
    const rest = p.places.find((x) => x.id === room)?.minutes ?? 0;
    const ends = p.rows.filter((r) => r.room === room && r.state !== 'out').map((r) => minute(r.till) + rest);
    const least = Math.max(minute(`${p.day} 08:00`), p.day === p.today ? minute(p.now) : 0, ...ends);
    const at = Math.min(Math.ceil(least / 5) * 5, minute(`${p.day} 23:55`));
    return new Date(at * 60_000).toISOString().slice(11, 16);
}
