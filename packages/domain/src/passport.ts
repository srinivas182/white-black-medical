import type { EntryResult } from './follow';
import type { NoteCheck } from './ai-note';
import type { NotePart } from './note';
import type { Values, VitalSet } from './vitals';
import { say, t } from './words';

/** Photos of papers. The words are for the patient. */
export const paperKinds = { result: 'Test result', letter: 'Letter', prescription: 'Prescription', card: 'Vaccination card', other: 'Something else' } as const;
export type PaperKind = keyof typeof paperKinds;

export const entryKinds = { visit: 'Visits', vitals: 'Measured', treatment: 'Treatment', note: 'Notes', medicine: 'Medicines', script: 'Prescriptions', advice: 'Asked others', trip: 'Emergency trips', paper: 'Papers', test: 'Test results', picture: 'Pictures' } as const;
export type EntryKind = keyof typeof entryKinds;

/** One line of the story. `at` is a day, or a day with a time. */
export interface Entry {
    id: string; kind: EntryKind; at: string; title: string; text: string | null; values: Values | null; items: { name: string; count: number; batch: string }[];
    /** Null: written by the patient. */ centre: string | null; by: string | null; corrected: boolean; visit: { link: string; id: string } | null; ended: string | null;
    /** The parts of a note that this person may read. */ parts?: { key: NotePart | string; title: string; text: string }[];
    /** Only for the care team of the centre. */ note?: { mine: boolean; closed: boolean; /** Private, and not from this person. */ locked: boolean; /** The patient may read all of it. */ open: boolean; late: string | null; signed: string; older: { id: string; at: string; why: string | null; parts: { key: NotePart; title: string; text: string }[] }[]; check?: NoteCheck | null };
    /** A computer wrote the first draft of this note, and the writer checked it. */ helped?: boolean;
    points?: VitalSet['points']; /** Of a test in the own laboratory, for the care team. */ result?: EntryResult; /** Of a picture, when a radiologist has signed the report. */ report?: { call: boolean; seen: boolean; again: boolean; by: string };
}
export interface OwnMedicine { id: string; name: string; how: string; since: string; from: string; ended: string | null }
export interface OwnAllergy { id: string; name: string; what: string }
export interface PassportPage {
    family: { id: string; name: string }[]; person: { id: string; name: string; /** What centres write is not shown to this account. */ private: boolean; adult: boolean } | null;
    centres: { name: string; all: boolean }[]; medicines: OwnMedicine[]; allergies: OwnAllergy[]; entries: Entry[]; more: boolean; papers: number; room: number; /** Centres that wait for a yes or a no. */ asked?: number;
}

/** "You", or the person and the centre. */
export const sourceOf = (e: Entry): string => (e.centre === null ? t`Written by you` : `${e.by ? `${e.by}, ` : ''}${e.centre}`);

const month = (at: string) => new Date(`${at.slice(0, 10)}T12:00:00Z`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric', timeZone: 'UTC' }).split(' ').map(say).join(' ');

/** Keeps the order, newest first, and puts a heading above each month. */
export function byMonth(entries: Entry[]): { month: string; entries: Entry[] }[] {
    const out: { month: string; entries: Entry[] }[] = [];
    for (const e of entries) {
        const name = month(e.at);
        const last = out.at(-1);
        if (last?.month === name) last.entries.push(e); else out.push({ month: name, entries: [e] });
    }
    return out;
}

/** The measurements of all centres, in the shape that the trends need. */
export const setsOf = (entries: Entry[]): VitalSet[] => entries.filter((e) => e.kind === 'vitals' && e.values).map((e) => ({ id: e.id, at: e.at, by: sourceOf(e), values: e.values!, note: null, points: {}, why: null, corrects: null, old: false, gone: false }));

/** Says why something is missing, so nobody thinks that all is there. */
export function missingWords(page: PassportPage): string {
    if (page.person?.private) return page.person.adult ? t`${page.person.name} is an adult. What a centre writes stays private. You see what you wrote and booked.` : t`${page.person.name} is 12 years or older. What a centre writes stays private. You see what you wrote and booked.`;
    const closed = page.centres.filter((c) => !c.all).map((c) => c.name);
    if (closed.length) return t`From ${closed.join(t` and `)} you see only what you booked. Ask the desk for a code to see all.`;
    return page.centres.length ? t`Something is missing? Not every centre uses this passport. Add papers of others as a photo.` : t`No centre is connected yet. Ask the desk of your centre for a code.`;
}
