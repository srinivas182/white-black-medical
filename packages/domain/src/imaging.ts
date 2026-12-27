import book from '../imaging.json' with { type: 'json' };

type Area = 'centres' | 'day' | 'money' | 'support' | 'control' | 'setup' | 'store';
export type ImageKind = keyof typeof book.kinds;
export type DoseKey = keyof typeof book.doses;
export type RepeatReason = keyof typeof book.repeats;
export type ImageState = 'wait' | 'plan' | 'here' | 'stop' | 'ready' | 'done' | 'off';
export interface ImageQuestion { key: string; ask: string; stops: boolean; todo: string }
export interface ImageMachine { id: string; name: string; kind: ImageKind; place: string; dapUnit: string; from: string; until: string; licence: string; licenceUntil: string | null; active: boolean }
export interface ImageExam { id: string; name: string; kind: ImageKind; minutes: number; prepare: string; sided: boolean; womb: boolean; asks: string[]; level: number | null; levelFrom: string; active: boolean }
export interface ImageRow {
    id: string; number: number; patientId: string; patient: string; age: number; exam: string; kind: ImageKind; side: string; urgent: boolean; state: ImageState;
    machineId: string | null; at: string | null; minutes: number; late: boolean; by: string; since: string;
}
export interface ImageNumbers { pictures: number; repeats: number; labels: string[]; perMonth: number[]; again: number[]; why: { name: string; value: number }[] }
export interface ImageBoard { day: string; today: string; now: string; machines: ImageMachine[]; exams: ImageExam[]; planned: ImageRow[]; waiting: ImageRow[]; stopped: ImageRow[]; numbers: ImageNumbers; accepted: boolean; may: { order: boolean; plan: boolean; take: boolean; decide: boolean; setUp: boolean; register: boolean } }

export const imageKinds = book.kinds as Record<ImageKind, { title: string; radiation: boolean; magnet: boolean; dose: DoseKey[]; main: DoseKey | null }>;
export const doses = book.doses as Record<DoseKey, { title: string; unit: string }>;
export const dapUnits = Object.keys(book.units);
export const repeatReasons = book.repeats as Record<RepeatReason, string>;
export const imageWays = book.ways;
export const imageSources = book.sources;
export const imageRules = { checkMinutes: book.checkMinutes, repeatDays: book.repeatDays, middleOf: book.middleOf, keepYears: book.keepYears, mostFiles: book.mostFiles, pregnantFrom: book.pregnantFrom, pregnantTo: book.pregnantTo };
export const examWords = (r: Pick<ImageRow, 'exam' | 'side'>): string => (r.side ? `${r.exam}, ${r.side}` : r.exam);

const states: Record<ImageState, [string, Area]> = {
    wait: ['Needs a time', 'day'], plan: ['Planned', 'setup'], here: ['Is here', 'centres'], stop: ['Stopped, a doctor decides', 'store'], ready: ['May go in', 'money'], done: ['Picture is made', 'control'], off: ['Not made', 'setup'],
};
export const imageSays = (r: Pick<ImageRow, 'state' | 'late'>): string => (r.state === 'plan' && r.late ? 'Late' : states[r.state][0]);
export const imageArea = (r: Pick<ImageRow, 'state' | 'late'>): Area => (r.state === 'plan' && r.late ? 'support' : states[r.state][1]);

/** Any "yes" or "I do not know" to a question that stops. The answer of a person who does not know is not a no. */
export const stopsNow = (asks: ImageQuestion[], said: Record<string, string>): ImageQuestion[] => asks.filter((q) => q.stops && (said[q.key] === 'yes' || said[q.key] === 'unknown'));

const minute = (t: string): number => Number(t.slice(0, 2)) * 60 + Number(t.slice(3, 5));
const clock = (m: number): string => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
/** Free times of a machine on one day, each quarter of an hour. `after` hides what is over already. */
export function freeTimes(m: Pick<ImageMachine, 'id' | 'from' | 'until'>, rows: Pick<ImageRow, 'machineId' | 'at' | 'minutes' | 'state'>[], length: number, after = ''): string[] {
    const taken = rows.filter((r) => r.machineId === m.id && r.at !== null && r.state !== 'off').map((r) => [minute(r.at!.slice(11)), minute(r.at!.slice(11)) + r.minutes] as const);
    const free: string[] = [];
    for (let t = minute(m.from); t + length <= minute(m.until); t += 15) if (!(after && t < minute(after)) && !taken.some(([a, b]) => t < b && t + length > a)) free.push(clock(t));
    return free;
}
export function imagingHead(b: Pick<ImageBoard, 'stopped' | 'waiting' | 'planned' | 'day' | 'today'>): { title: string; note: string } {
    if (b.stopped.length > 0) return { title: `${b.stopped.length} ${b.stopped.length === 1 ? 'person waits' : 'people wait'} for a doctor`, note: 'An answer has stopped the picture. Decide, so that nobody sits there for nothing.' };
    const urgent = b.waiting.filter((r) => r.urgent).length;
    if (urgent > 0) return { title: `${urgent} urgent ${urgent === 1 ? 'one needs' : 'ones need'} a time`, note: 'Give it the next free time.' };
    const left = b.planned.filter((r) => ['plan', 'here', 'ready'].includes(r.state)).length;
    if (left > 0) return { title: `${left} still to do${b.day === b.today ? ' today' : ''}`, note: b.waiting.length === 0 ? 'Everybody has a time.' : `${b.waiting.length} more ${b.waiting.length === 1 ? 'needs' : 'need'} a time.` };
    return b.waiting.length > 0 ? { title: `${b.waiting.length} ${b.waiting.length === 1 ? 'needs' : 'need'} a time`, note: 'Tap Give a time.' } : { title: 'Nothing is waiting', note: 'New orders come up here by themselves.' };
}
