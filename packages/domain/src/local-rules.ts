import book from '../local-rules.json';

type Area = 'centres' | 'money' | 'day' | 'setup' | 'store' | 'support';
export type FieldKind = keyof typeof book.kinds;
export type FormWho = keyof typeof book.who;
export interface FormField { key: string; label: string; kind: FieldKind; must: boolean; options: string[] }
export type RegisterState = 'missing' | 'changed' | 'no' | 'over' | 'soon' | 'limits' | 'ok' | 'none';
export type LookResult = 'yes' | 'limits' | 'no' | 'none';
export interface RegisterRow { id: string; name: string; work: string; number: string; mine: boolean; state: RegisterState; last: { result: LookResult; number: string; how: string; words: string | null; on: string; until: string | null; /** Typed by the person, who works alone. */ alone: boolean; by: string } | null }
export interface LocalRulesPage {
    country: string; today: string; council: { name: string; link: string | null; example: string }; /** Null: this person does not keep the numbers. */ people: RegisterRow[] | null; shut: string[]; papers: number;
    forms: { id: string; title: string; who: FormWho; source: string; expert: string; on: string }[]; /** The first practice of its country. */ pilot: { visit: string | null; visits: number; care: string | null; next: string | null } | null;
}
export interface LocalPapersPage { patient: { id: string; name: string; born: string; file: number; unchecked: boolean }; country: string; today: string; forms: { id: string; title: string; who: FormWho; source: string; fields: FormField[]; may: boolean }[]; papers: { id: string; number: number; title: string; by: string; at: string; back: boolean }[] }
export interface SignedPaper {
    id: string; number: number; patient: string; at: string; mayBack: boolean; back: { at: string; by: string; why: string } | null;
    body: { title: string; source: string; fields: { label: string; kind: FieldKind; value: string }[]; patient: { name: string; born: string; id: string | null; file: number }; signer: string; work: string; register: string | null; centre: string; address: string };
}
export interface CountryFormsPage {
    code: string; title: string; built: boolean; test: boolean; today: string; kinds: Record<FieldKind, string>; who: Record<FormWho, string>; mostFields: number; shut: string[]; centres: { id: string; name: string }[]; pilot: { id: string; name: string; by: string } | null;
    forms: { id: string; title: string; who: FormWho; source: string; fields: FormField[]; by: string; mine: boolean; replaces: boolean; state: 'waits' | 'used' | 'off'; checked: { by: string; expert: string; is: string; on: string } | null }[];
}

export const fieldKinds = book.kinds;
export const formWho = book.who;
export const registerSays: Record<RegisterState, { words: string; area: Area }> = {
    no: { words: 'May not work', area: 'support' }, over: { words: 'The last day has passed', area: 'store' }, missing: { words: 'Nobody has looked', area: 'store' }, changed: { words: 'Another number now', area: 'store' },
    limits: { words: 'With limits', area: 'day' }, soon: { words: 'Ends soon', area: 'day' }, ok: { words: 'In the register', area: 'money' }, none: { words: 'No register for this work', area: 'setup' },
};
export const lookResults: Record<LookResult, string> = { yes: 'In the register, may work', limits: 'May work with limits', no: 'Not there, or may not work', none: 'No register for this work' };

/** Somebody has to do something. "Ends soon" and "with limits" are only to know. */
export const waitsForLook = (r: Pick<RegisterRow, 'state'>): boolean => ['no', 'over', 'missing', 'changed'].includes(r.state);
export function localHead(p: Pick<LocalRulesPage, 'people' | 'country' | 'pilot'>): { title: string; text: string } {
    const bad = (p.people ?? []).filter((r) => r.state === 'no').length;
    const open = (p.people ?? []).filter(waitsForLook).length;
    if (bad) return { title: bad === 1 ? 'One colleague may not work' : `${bad} colleagues may not work`, text: 'So says the register. The program stops nobody: decide today.' };
    if (open) return { title: open === 1 ? 'Look up one person' : `Look up ${open} people`, text: 'Look in the register of the council, and write down what stands there.' };
    if (p.pilot && !p.pilot.visit) return { title: 'Ready for the first visit?', text: `You are the first practice in ${p.country}. Look at what stays closed, and have paper ready.` };
    return { title: `The rules of ${p.country}`, text: 'What your country asks for, and what stays closed until somebody has written its rules.' };
}
/** What still has to be answered on a paper. */
export function paperGaps(fields: FormField[], answers: Record<string, string | boolean>): string[] {
    return fields.filter((f) => f.must && (f.kind === 'tick' ? answers[f.key] !== true : !String(answers[f.key] ?? '').trim())).map((f) => f.label);
}
