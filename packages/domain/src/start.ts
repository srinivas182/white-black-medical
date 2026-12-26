type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
import data from '../start.json' with { type: 'json' };

/* ---------- Setup guide ---------- */
export interface GuideStep { key: string; title: string; why: string; button: string; path: string; area: Area; skip: boolean; done: boolean; skipped: boolean }
export interface Guide { steps: GuideStep[]; done: number; of: number; next: GuideStep | null; ready: boolean; opened: string; days: number; /** Hours from opening until the first patient was seen. */ hours: number | null }
export const guideSteps = data.steps;

export interface StartRow {
    id: string; name: string; package: string; opened: string; days: number; done: number; of: number; step: string | null; /** Days without a new step. */ quiet: number; stuck: boolean; ready: boolean; came: boolean;
    patients: number; note: string; next: string | null; late: boolean; hours: number | null;
}
export interface StartBoard { rows: StartRow[]; numbers: { fresh: number; stuck: number; ready: number; hours: number | null }; where: { name: string; value: number }[]; weeks: { labels: string[]; opened: number[]; ready: number[] }; today: string }

/* ---------- Practice ---------- */
export interface PracticeTask { key: string; title: string; who: string; path: string; done: boolean; mine: boolean }
export interface PracticePage { inside: boolean; tasks: PracticeTask[]; people: { name: string; done: number }[]; since: string | null; of: number }

/* ---------- Old list of patients ---------- */
export type ImportField = keyof typeof data.import.fields;
export const importFields = Object.entries(data.import.fields).map(([key, f]) => ({ key: key as ImportField, title: f.title }));
export type ImportState = 'columns' | 'checking' | 'look' | 'saving' | 'done' | 'undone' | 'thrown';
export interface ImportHead { id: string; file: string; state: ImportState; by: string; at: string; rows: number; saved: number; mayUndo: boolean }
export interface ImportLine { id: string; line: number; state: 'ok' | 'error' | 'maybe' | 'same' | 'saved' | 'left' | 'kept' | 'undone'; name: string; born: string; words: string[]; take: boolean }
export interface ImportFile extends ImportHead {
    columns: { index: number; name: string; samples: string[]; field: ImportField | null }[]; order: 'dmy' | 'mdy' | 'ymd'; /** The days themselves say which order it is. */ sure: boolean;
    counts: { ok: number; error: number; maybe: number; same: number; saved: number; left: number; kept: number; undone: number; checked: number };
    lines: ImportLine[]; until: string; undoUntil: string | null;
}
/** What is still missing before the lines can be checked. */
export function columnsLack(fields: (ImportField | null)[]): string | null {
    const has = (f: ImportField) => fields.includes(f);
    const twice = fields.find((f, i) => f !== null && fields.indexOf(f) !== i);
    if (twice) return `Two columns are "${data.import.fields[twice].title}". Choose one.`;
    if (!has('full_name') && !(has('first_name') && has('last_name'))) return 'Choose the column with the first name and the one with the last name.';
    if (!has('birth_date') && !has('id_number')) return 'Choose the column with the birth date, or with the ID number.';
    return null;
}
export const importLimits = { rows: data.import.mostRows, undoDays: data.import.undoDays, hours: data.import.hoursKept };
