import type { NextOne } from './ward-ease';
import book from '../note.json';
import type { HelpOffer, NoteTemplate } from './ai-note';
import type { Entry, OwnAllergy, OwnMedicine } from './passport';
import type { StoryOrders } from './follow';
import type { SharePart } from './share';
import type { Health } from './visit';
import { shownValues } from './vitals';

export type NotePart = keyof typeof book.sections;
export type NoteBody = Partial<Record<NotePart, string>>;
export const noteParts = Object.entries(book.sections).map(([key, s]) => ({ key: key as NotePart, ...s }));
export const longestPart = book.longest;

export interface StoryPage {
    patient: { id: string; name: string; number: number; age: number; birthDate: string; unchecked: boolean }; today: string;
    visit: { id: string; state: string } | null; next: { at: string; what: string; who: string } | null; told: Health | null; /** What stands in forms and prescriptions, with the day. Added in 2027.7. */ allergies?: { words: string; from: 'home' | 'visit' | 'script'; day: string }[]; urgent: { urgency: 'soon' | 'now'; because: string | null } | null;
    /** A computer can write a draft. Null: not here. */ help?: HelpOffer | null; templates?: NoteTemplate[]; /** Tests, pictures and what has to be done later. Null: not here. */ orders?: StoryOrders | null; /** A doctor has to sign too. */ second?: { doctors: { id: string; name: string }[] } | null;
    levels: { on: boolean; test: boolean; words: Record<string, string> }; draft: { body: NoteBody; at: string } | null; /** This role starts with a private note. */ closedFirst: boolean; /** The stay of this person, when there is a round here. Null: none. */ round?: string | null; /** The note of today is signed: whom the doctor sees next. */ nextRound?: NextOne | null;
    entries: Entry[]; more: boolean; /** Only while the patient shares it. */ shared: { shows: SharePart[]; until: string | null; medicines: OwnMedicine[]; allergies: OwnAllergy[] } | null;
}

export const emptyBody = (body: NoteBody): boolean => noteParts.every((p) => !body[p.key]?.trim());

/** The values of today in words, so nobody copies them by hand. */
export function valuesInWords(entries: Entry[], today: string): string {
    const set = entries.find((e) => e.kind === 'vitals' && e.at.startsWith(today) && e.values);
    return set ? shownValues(set.values!).map((v) => `${v.title} ${v.text}`).join(', ') : '';
}

/** Finds words in titles, notes, names and centres. */
export function findInStory(entries: Entry[], typed: string): Entry[] {
    const words = typed.toLowerCase().split(/\s+/).filter(Boolean);
    if (words.length === 0) return entries;
    return entries.filter((e) => {
        const all = [e.title, e.text, e.by, e.centre, ...e.items.map((i) => i.name), ...(e.parts ?? []).map((p) => p.text)].filter(Boolean).join(' ').toLowerCase();
        return words.every((w) => all.includes(w));
    });
}

/** Values far outside the levels, newest set only. Empty when the levels are off. */
export function farNow(entries: Entry[], on: boolean): string[] {
    const set = entries.find((e) => e.kind === 'vitals' && e.points);
    if (!on || !set?.values) return [];
    return shownValues(set.values, set.points).filter((v) => v.points >= 3).map((v) => `${v.title} ${v.text}`);
}
