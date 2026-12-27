import data from '../lab.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type SampleState = 'wait' | 'label' | 'taken' | 'sent' | 'here' | 'refused' | 'lost' | 'off';
export type Tube = keyof typeof data.tubes;
export type Keep = keyof typeof data.keeps;
export type Refused = keyof typeof data.refusals;
export const tubes = data.tubes as Record<Tube, string>;
export const keeps = data.keeps as Record<Keep, string>;
export const refusals = data.refusals as Record<Refused, string>;
export const labRules = { labelMinutes: data.labelMinutes, waitDays: data.waitDays, repeatDays: data.repeatDays, mostTests: data.mostTests };

export interface SampleRow {
    id: string; patientId: string; patient: string; file: number; tests: string[]; tube: Tube; keep: Keep; lab: string; labId: string; own: boolean; state: SampleState; urgent: boolean;
    /** Shown only after it was taken. */ code: string; sticker: boolean; ordered: string; by: string; taken: string | null; takenBy: string; /** The laboratory needs it before this time. */ due: string | null; late: boolean;
    /** Why it was refused, or what somebody wrote. */ problem: string; bag: string | null; /** Nobody has to do anything about it any more. */ settled: boolean;
}
export interface BagRow { id: string; lab: string; own: boolean; keep: Keep; carrier: string; sent: string; expected: string; tubes: number; left: number; late: boolean }
export interface LabBoard {
    /** Time of the centre. The computer can stand on another one. */ now: string;
    rows: SampleRow[]; bags: BagRow[]; numbers: { wait: number; moving: number; late: number; problems: number };
    months: { labels: string[]; a: number[]; b: number[] }; reasons: { name: string; value: number }[]; ready: boolean;
    may: { order: boolean; take: boolean; receive: boolean; setUp: boolean };
}
export interface SampleLine { id: number; words: string; by: string; at: string }
export interface LabPlace { id: string; name: string; own: boolean; phone: string; active: boolean }
export interface LabTest { id: string; name: string; labId: string; tube: Tube; keep: Keep; hours: number | null; prepare: string; alone: boolean; active: boolean; copied: string; /** Has rules of its own, such as an HIV test. */ careful?: boolean; /** Somebody wrote down what a result looks like. */ result?: boolean }
export interface TakePage { patient: { id: string; name: string; file: number }; samples: SampleRow[]; /** My labels that are open now. */ open: { id: string; code: string; until: string }[]; born: string | null }
export interface BagPage { id: string; lab: LabPlace; keep: Keep; carrier: string; sent: string; expected: string; late: boolean; code: string; samples: (SampleRow & { born: string })[] }
export interface DoorTube { id: string; code: string; patient: string; born: string; tube: Tube; taken: string; late: boolean; state: SampleState; problem: string }
export interface DoorBag { lab: string; centre: string; phone: string; keep: Keep; carrier: string; sent: string; /** Nobody has measured it at the laboratory yet. */ warm?: boolean; tubes: DoorTube[] }
export interface MyTests { id: string; link: string; who: string; centre: string; ordered: string; prepare: string[]; tests: { names: string[]; state: SampleState; lab: string }[] }

export const sampleWords: Record<SampleState, string> = { wait: 'To take', label: 'Being taken', taken: 'Taken, still here', sent: 'On the way', here: 'At the laboratory', refused: 'Refused', lost: 'Not found', off: 'Cancelled' };
const looks: Record<SampleState, Area> = { wait: 'day', label: 'day', taken: 'centres', sent: 'setup', here: 'money', refused: 'support', lost: 'support', off: 'control' };
export const sampleArea = (s: { state: SampleState; late: boolean }): Area => (s.late ? 'support' : looks[s.state]);
export const sampleSays = (s: { state: SampleState; late: boolean }): string => (s.late ? (s.state === 'wait' ? 'Waits too long' : 'Late') : sampleWords[s.state]);
/** For the patient: no word that frightens. */
export const patientSays: Record<SampleState, string> = { wait: 'Not taken yet', label: 'Not taken yet', taken: 'Taken', sent: 'On the way to the laboratory', here: 'At the laboratory', refused: 'Has to be taken again. The centre calls you', lost: 'Has to be taken again. The centre calls you', off: 'Not needed any more' };

/** What waits for a person: refused or lost first, then late, then the rest. */
export function needs(r: SampleRow): boolean { return ((r.state === 'refused' || r.state === 'lost') && !r.settled) || r.late; }
export type SampleFilter = 'you' | 'wait' | 'moving' | 'all';
export const pickSamples = (rows: SampleRow[], f: SampleFilter): SampleRow[] => rows.filter((r) => f === 'all' || (f === 'you' ? needs(r) : f === 'wait' ? r.state === 'wait' || r.state === 'label' : r.state === 'taken' || r.state === 'sent'));

/** One line for each patient who has to give something. Urgent first, then who waits longest. */
export interface ToTake { patientId: string; patient: string; file: number; tubes: number; urgent: boolean; since: string }
export function toTake(rows: SampleRow[]): ToTake[] {
    const all = new Map<string, ToTake>();
    for (const r of rows) {
        if (r.state !== 'wait' && r.state !== 'label') continue;
        const was = all.get(r.patientId);
        all.set(r.patientId, { patientId: r.patientId, patient: r.patient, file: r.file, tubes: (was?.tubes ?? 0) + 1, urgent: r.urgent || !!was?.urgent, since: was && was.since < r.ordered ? was.since : r.ordered });
    }
    return [...all.values()].sort((a, b) => Number(b.urgent) - Number(a.urgent) || a.since.localeCompare(b.since));
}

/** What fits into one bag: one laboratory, kept in one way. */
export interface Load { key: string; labId: string; lab: string; keep: Keep; rows: SampleRow[] }
export function loads(rows: SampleRow[]): Load[] {
    const all = new Map<string, Load>();
    for (const r of rows) {
        if (r.state !== 'taken' || r.late) continue;
        const key = `${r.labId}:${r.keep}`;
        const load = all.get(key) ?? { key, labId: r.labId, lab: r.lab, keep: r.keep, rows: [] };
        load.rows.push(r);
        all.set(key, load);
    }
    return [...all.values()];
}

/** "2027-06-07 22:30" and 4 hours is "2027-06-08 02:30", whatever the time zone of this computer is. */
export const plusHours = (at: string, hours: number): string => new Date(Date.parse(`${at.replace(' ', 'T')}:00Z`) + hours * 3_600_000).toISOString().slice(0, 16).replace('T', ' ');

/** K7M2P-4XQ9R. A sticker of the laboratory stays as it is. */
export const shownSample = (code: string, sticker = false): string => (sticker || code.length !== 10 ? code : `${code.slice(0, 5)}-${code.slice(5)}`);
/** A scanner adds spaces, a person types small letters. */
export const plainSample = (typed: string): string => typed.toUpperCase().replace(/[^A-Z0-9]/g, '');

/* Code 128, set B: the bars that laboratories read on tubes. Widths of bar, gap, bar, gap ... */
const bars = '212222 222122 222221 121223 121322 131222 122213 122312 132212 221213 221312 231212 112232 122132 122231 113222 123122 123221 223211 221132 221231 213212 223112 312131 311222 321122 321221 312212 322112 322211 212123 212321 232121 111323 131123 131321 112313 132113 132311 211313 231113 231311 112133 112331 132131 113123 113321 133121 313121 211331 231131 213113 213311 213131 311123 311321 331121 312113 312311 332111 314111 221411 431111 111224 111422 121124 121421 141122 141221 112214 112412 122114 122411 142112 142211 241211 221114 413111 241112 134111 111242 121142 121241 114212 124112 124211 411212 421112 421211 212141 214121 412121 111143 111341 131141 114113 114311 411113 411311 113141 114131 311141 411131 211412 211214 211232 2331112'.split(' ');
/** Widths, beginning with a bar. Null: a letter that these bars cannot say. */
export function barWidths(text: string): number[] | null {
    const values = [...text].map((c) => c.charCodeAt(0) - 32);
    if (!values.length || values.some((v) => v < 0 || v > 94)) return null;
    const check = values.reduce((sum, v, i) => sum + v * (i + 1), 104) % 103;
    return [104, ...values, check, 106].flatMap((v) => [...bars[v]!].map(Number));
}
