import data from '../theatre.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type TheatreSide = keyof typeof data.sides;
export type MomentKey = keyof typeof data.moments;
export type NoteKey = keyof typeof data.note;
export type YesWho = keyof typeof data.who;
export const theatreSides = data.sides as Record<TheatreSide, string>;
export const theatreMoments = data.moments as Record<MomentKey, { title: string; short: string }>;
export const noteFields = data.note as Record<NoteKey, { title: string; must: boolean; help: string }>;
export const yesWho = data.who as Record<YesWho, string>;

/** Does a yes count now? "old": the operation or the side has changed since then. */
export type SaidState = 'yes' | 'without' | 'back' | 'old' | 'none';
export type MarkState = 'done' | 'without' | 'old' | 'none';
/** "late": typed in afterwards. "open": something in it was wrong. "on": it went on, with a reason. */
export type MomentState = 'done' | 'late' | 'open' | 'on' | 'none';
export interface TheatreState { said: SaidState; marked: MarkState; /** Before sleep, before the cut, before leaving. */ checks: MomentState[]; written: 'none' | 'note' | 'signed' }
export type CountStateKey = 'none' | 'open' | 'wrong' | 'settled' | 'right' | 'without';
export interface TheatreRow extends TheatreState { /** State of the count. Null: not counted here. */ count?: CountStateKey | null; id: string; name: string; number: number | null; what: string; side: TheatreSide; day: string; at: string | null; urgent: boolean; surgeon: string; mine: boolean }
export interface TheatreWho { from: 'operation' | 'stay' | 'arrival'; id: string; name: string; about: string; what: string }
interface Named { id: string; name: string }
export interface TheatreBoard { sleep?: boolean; today: string; rows: TheatreRow[]; chart: { labels: string[]; full: number[]; part: number[] }; /** The page of implants is there, and for this person. */ things: boolean; /** The list of monitors is there. */ monitors: boolean; /** The plan with rooms is there. */ plan: boolean; /** Samples that no laboratory has yet. Null: no such list. */ samples: number | null; hasCheck: boolean; can: { add: boolean; write: boolean }; who: TheatreWho[]; surgeons: Named[]; me: string }

export interface CheckLine { key: string; words: string; /** "No" is wrong here. */ want: boolean; /** "Does not apply" is allowed. */ na: boolean }
export interface CheckDone { kind: 'check' | 'on'; lines?: { words: string; answer: 'yes' | 'no' | 'na'; bad: boolean; note: string }[]; people?: string[]; open?: number; why?: string; staff: string; at: string; /** Typed in later than it happened. */ written: string | null }
export interface TheatreMoment { key: MomentKey; state: MomentState; lines: CheckLine[]; last: CheckDone | null }
export interface TheatreYes { kind: 'yes' | 'without'; staff: string; at: string; who?: YesWho; name?: string; relation?: string; why?: string; beside?: string; helper?: string; way?: 'screen' | 'paper'; where?: string; langTitle: string | null; lines?: [number, number][][]; words: string | null; second?: string; what?: string; side?: TheatreSide }
export interface TheatreNote { kind: 'note' | 'signed'; side: TheatreSide | ''; differs: string; fields: Record<NoteKey, string>; staff: string; at: string }
export interface TheatreFile extends TheatreState { /** Anaesthesia and recovery. Added in 2027.10. */ sleep?: boolean;
    id: string; version: number; patient: { id: string; name: string; number: number; age: number; birthDate: string; phone: string | null } | null; name: string; arrival: number | null; allergies: { words: string; from: string; day: string }[]; child: boolean; what: string; side: TheatreSide; day: string; at: string | null; urgent: string | null; surgeon: Named; open: boolean; off: string | null;
    home: { id: string; read: string | null; no: boolean; words: string; tell: number; unseen: boolean; asks: number } | null; yes: TheatreYes | null; back: { by: string; words: string; staff: string; at: string } | null; mark: { kind: 'mark' | 'unmark'; side?: TheatreSide; words: string; awake?: boolean; staff: string; at: string } | null;
    moments: TheatreMoment[]; form: string | null; note: TheatreNote | null; added: { id: number; words: string; by: string; at: string }[]; consents: { id: string; lang: string; title: string; words: string }[]; languages: Record<string, string>;
    steps: { id: number; kind: 'yes' | 'back' | 'without' | 'mark' | 'unmark' | 'check' | 'on' | 'note' | 'signed' | 'added' | 'changed'; moment: MomentKey | null; words: string; by: string; at: string }[]; /** What stays in the body. Null: not written down here. */ things: string[] | null; /** Numbers from monitors are on. */ numbers: boolean; /** The count and the samples. Null: not here. */ count: { state: CountStateKey; words: string; samples: number; waits: number; /** Somebody has said if there is a sample. */ asked: boolean } | null; surgeons: Named[]; me: string; can: { yes: boolean; check: boolean; note: boolean; keep: boolean };
}
export interface TheatreForm { id: string; kind: 'consent' | 'check'; lang: string; title: string; words: string; moments: Record<MomentKey, CheckLine[]> | null; by: string; byId: string; at: string; signed: { by: string; at: string } | null }
export interface TheatreForms { me: string; can: { write: boolean; sign: boolean }; most: number; languages: Record<string, string>; forms: TheatreForm[] }

const saidWords: Record<SaidState, [Area, string]> = { yes: ['money', 'Yes'], without: ['day', 'Cannot be asked'], back: ['store', 'No'], old: ['store', 'Yes for something else'], none: ['day', 'No yes yet'] };
const markWords: Record<MarkState, [Area, string]> = { done: ['money', 'Marked'], without: ['day', 'Not marked, with a reason'], old: ['store', 'Marked for something else'], none: ['day', 'Not marked'] };
const momentWords: Record<MomentState, [Area, string]> = { done: ['money', 'Done'], late: ['day', 'Typed in later'], open: ['store', 'Something is wrong'], on: ['store', 'Went on without it'], none: ['day', 'Not yet'] };
const look = ([area, words]: [Area, string]) => ({ area, words });
export const saidLook = (s: SaidState) => look(saidWords[s]);
export const markLook = (s: MarkState) => look(markWords[s]);
export const momentLook = (s: MomentState) => look(momentWords[s]);

const passed = (s: MomentState) => s !== 'none' && s !== 'open';
export type TheatreStep = 'said' | 'marked' | MomentKey | 'note' | 'end';
/** What comes next. Only an order for the page: nobody is held up by it. */
export function theatreStep(r: TheatreState): TheatreStep {
    const keys = Object.keys(theatreMoments) as MomentKey[];
    if (r.written === 'signed') return 'end';
    const cut = passed(r.checks[1]!);
    if (!cut && r.said !== 'yes' && r.said !== 'without') return 'said';
    if (!cut && r.marked !== 'done' && r.marked !== 'without') return 'marked';
    const open = r.checks.findIndex((c) => !passed(c));
    return open >= 0 ? keys[open]! : 'note';
}
/** One line for the list. */
export function theatreLook(r: TheatreState & { count?: CountStateKey | null | { state: CountStateKey } }): { area: Area; words: string } {
    if (r.written === 'signed') return { area: 'money', words: 'Finished' };
    if (r.said === 'back') return { area: 'store', words: 'Stop: this person says no' };
    if ((typeof r.count === 'string' ? r.count : r.count?.state) === 'wrong') return { area: 'store', words: 'Stop: the count is wrong' };
    if (r.checks.includes('open')) return { area: 'store', words: 'Something in a check is wrong' };
    const s = theatreStep(r);
    if (s === 'said') return { area: r.said === 'old' ? 'store' : 'day', words: r.said === 'old' ? 'Changed: ask for the yes again' : 'No yes yet' };
    if (s === 'marked') return { area: 'day', words: 'Not marked yet' };
    if (s === 'note') return { area: 'support', words: r.written === 'note' ? 'The note waits for a signature' : 'The note is missing' };
    return { area: s === 'sleep' ? 'centres' : 'support', words: s === 'sleep' ? 'Ready for the first check' : s === 'cut' ? 'Asleep, check before the cut' : 'In the operation' };
}
export function theatreHead(b: Pick<TheatreBoard, 'rows' | 'today'>): { title: string; text: string; state: 'bad' | 'look' | 'good' } {
    const no = b.rows.filter((r) => r.written !== 'signed' && r.said === 'back').length;
    const missing = b.rows.filter((r) => r.day <= b.today && theatreStep(r) === 'said' && r.said !== 'back').length;
    const notes = b.rows.filter((r) => theatreStep(r) === 'note').length;
    const today = b.rows.filter((r) => r.day === b.today).length;
    if (no > 0) return { title: no === 1 ? 'One person says no' : `${no} people say no`, text: 'Talk with this person before anything else.', state: 'bad' };
    if (missing > 0) return { title: missing === 1 ? 'One yes is missing today' : `${missing} are missing a yes today`, text: 'A doctor talks first. Reading at home is not a yes.', state: 'look' };
    if (notes > 0) return { title: notes === 1 ? 'One note is not signed' : `${notes} notes are not signed`, text: 'The ward needs it now, not tomorrow.', state: 'look' };
    return today === 0 ? { title: 'No operation today', text: 'Add one, or look at the next days.', state: 'good' } : { title: `${today} ${today === 1 ? 'operation' : 'operations'} today`, text: 'Nothing is missing until now.', state: 'good' };
}
/** The next line that nobody has answered. They are read aloud one after another, so there is no "all yes". */
export const nextLine = (lines: CheckLine[], said: Record<string, string>): CheckLine | null => lines.find((l) => !said[l.key]) ?? null;
export const wrongLines = (lines: CheckLine[], said: Record<string, string>): CheckLine[] => lines.filter((l) => l.want && said[l.key] === 'no');
