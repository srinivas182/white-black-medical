import data from '../before-operation.json' with { type: 'json' };
import { t } from './words';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type PartKey = keyof typeof data.parts;
export const sheetParts = data.parts as Record<PartKey, { title: string; must: boolean }>;
export const sheetLanguages = data.languages as Record<string, string>;

/** The words of the hospital, in one language. */
export interface SheetText { name: string; parts: Record<string, { title: string; words: string }>; questions: Record<string, string>; stops: Record<string, string> }
export interface MyStop { key: string; minutes: number; until: string | null; stamp: number | null }
export interface MyOperationRow {
    id: string; link: string; who: string; self: boolean; centre: string; sheet: string; day: string; /** When it begins. Null: the hospital has not said it. */ at: string | null; stamp: number | null; /** The clock of the server. */ now: number; open: boolean;
    langs: { key: string; title: string }[]; texts: Record<string, SheetText>; parts: string[]; questions: { key: string; kind: 'yesno' | 'words' }[]; stops: MyStop[];
    said: { answers: Record<string, string>; at: string } | null; /** From an older version, not sent yet. */ before: Record<string, string>; timesRead: boolean; /** In which language. */ read: string | null; no: boolean; ready: boolean; /** Said to a doctor after the talk. */ yes?: { what: string; side: string; name: string; doctor: string; at: string; words: string | null; lang: string; paper: string; counts: boolean } | null;
    asks: { id: number; words: string; at: string; reply: { words: string | null; by: string; at: string } | null }[];
}
export interface MyOperationPage { rows: MyOperationRow[] }

export interface OperationState { answers: boolean; times: boolean; read: string | null; no: boolean; noSeen: boolean; tell: number; unseen: number | null; asks: number; ready: boolean }
export interface OperationRow extends OperationState { id: string; name: string; number: number; day: string; days: number; at: string | null; what: string; inApp: boolean; wants: boolean }
export interface OperationBoard { rows: OperationRow[]; today: string; sheets: { id: string; name: string }[]; chart: { labels: string[]; ready: number[]; open: number[] }; free: { id: string; name: string; number: number; day: string }[]; mayWrite: boolean }
export interface SheetQuestion { key: string; words: string; kind: 'yesno' | 'words'; /** Which answer needs a person. For words: "yes" means always. */ tell: '' | 'yes' | 'no' }
export interface SheetStop { key: string; words: string; minutes: number }
interface Mark { words: string; by: string; at: string }
export interface OperationFile {
    state: OperationState; id: string; plan: string; patient: { id: string; name: string; number: number; age: number; birthDate: string; phone: string | null }; day: string; at: string | null; name: string; sheet: string; on: boolean; child: boolean; inApp: boolean; told: boolean; reminded: boolean;
    questions: SheetQuestion[]; stops: (SheetStop & { until: string | null; stamp: number | null })[]; answers: { id: number; said: Record<string, string>; by: string; at: string; staff: boolean; seen: Mark[] } | null;
    asks: { id: number; words: string; by: string; at: string; reply: { words: string | null; by: string; at: string } | null }[]; refused: { id: number; words: string; by: string; at: string; seen: Mark[] } | null;
    lines: { id: number; kind: 'answers' | 'times' | 'read' | 'ask' | 'no' | 'again' | 'seen' | 'reply'; words: string; lang: string | null; by: string; at: string; old: boolean; sheet: string }[];
}
export interface SheetWords { id: string; lang: string; title: string; body: SheetText; by: string; byId: string; checked: { by: string; at: string } | null }
export interface OperationSheet { id: string; name: string; parts: { key: PartKey; title: string; words: string }[]; questions: SheetQuestion[]; stops: SheetStop[]; by: string; byId: string; at: string; replaces: boolean; /** People who still come. */ used: number; signed: { by: string; at: string } | null; words: SheetWords[] }
export interface OperationSheets { me: string; can: { write: boolean; sign: boolean }; most: { questions: number; stops: number; hours: number }; sheets: OperationSheet[] }

export const hoursOf = (minutes: number): string => String(Math.round((minutes / 60) * 100) / 100);

/** Steps at home: hours, questions, reading. What the hospital has not asked does not count. */
export function operationSteps(r: MyOperationRow): [number, number] {
    const all = [...(r.stops.length ? [r.timesRead] : []), ...(r.questions.length ? [r.said !== null] : []), r.read !== null];
    return [all.filter(Boolean).length, all.length];
}
/** What ends next, by the clock of the server and not of the phone. */
export const nextStop = (r: Pick<MyOperationRow, 'stops'>, now: number): MyStop | null => [...r.stops].filter((s) => s.stamp !== null && s.stamp > now).sort((a, b) => a.stamp! - b.stamp!)[0] ?? null;
/** "2 h 5 min". Rounded down, so that nobody believes to have a minute more. */
export function leftWords(seconds: number): string {
    const m = Math.max(0, Math.floor(seconds / 60));
    return m >= 2880 ? t`${Math.floor(m / 1440)} days` : m >= 60 ? (m % 60 ? t`${Math.floor(m / 60)} h ${m % 60} min` : t`${Math.floor(m / 60)} h`) : t`${m} min`;
}
export const answerWords = (a: string): string => (a === 'yes' ? t`Yes` : a === 'no' ? t`No` : a === 'unknown' ? t`I do not know` : a);

/** One line for the list of the hospital, the worst first. */
export function operationLook(r: OperationState & { at: string | null }): { area: Area; words: string } {
    if (r.no) return { area: 'store', words: r.noSeen ? 'Does not want it, somebody has talked' : 'Does not want it' };
    if (r.unseen !== null) return { area: 'store', words: r.tell === 1 ? 'One answer needs you' : `${r.tell} answers need you` };
    if (r.asks > 0) return { area: 'support', words: r.asks === 1 ? 'One question waits' : `${r.asks} questions wait` };
    if (r.ready) return { area: 'money', words: 'Ready' };
    if (r.at === null) return { area: 'day', words: 'No time yet' };
    const open = [!r.times && 'hours', !r.answers && 'questions', r.read === null && 'reading'].filter(Boolean);
    return { area: 'day', words: `Open: ${open.join(', ')}` };
}
export function operationHead(b: Pick<OperationBoard, 'rows'>): { title: string; text: string; state: 'bad' | 'look' | 'good' } {
    const wants = b.rows.filter((r) => r.wants).length;
    const soon = b.rows.filter((r) => r.days <= 1 && !r.times).length;
    if (soon > 0) return { title: soon === 1 ? 'One person does not know until when to eat' : `${soon} people do not know until when to eat`, text: `They come today or tomorrow. Call them.${wants > 0 ? ` ${wants === 1 ? 'One more thing waits' : `${wants} patients wait`} for you too.` : ''}`, state: 'bad' };
    if (wants > 0) return { title: wants === 1 ? 'One patient needs you' : `${wants} patients need you`, text: 'An answer, a question or a no. They stand on top.', state: 'look' };
    if (b.rows.length === 0) return { title: 'Nobody prepares now', text: 'Add an operation to a planned stay.', state: 'good' };
    return { title: 'Nothing waits for you', text: `${b.rows.filter((r) => r.ready && !r.wants).length} of ${b.rows.length} are ready.`, state: 'good' };
}
/** Whom to look at first: who needs a person, then who comes first. */
export const operationOrder = <T extends Pick<OperationRow, 'wants' | 'day' | 'at' | 'days' | 'times'>>(rows: T[]): T[] => {
    const first = (r: T) => (r.days <= 1 && !r.times ? 0 : r.wants ? 1 : 2);
    return [...rows].sort((a, b) => first(a) - first(b) || (a.day + (a.at ?? '9')).localeCompare(b.day + (b.at ?? '9')));
};
