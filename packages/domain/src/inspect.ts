import data from '../inspect.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type Subject = keyof typeof data.subjects;
export type FilePart = keyof typeof data.parts;
export type Weight = keyof typeof data.weights;
export const inspectRules = { mostDays: data.mostDays, openMinutes: data.openMinutes };
export const subjects = data.subjects as Record<Subject, { title: string; about: string }>;
export const fileParts = data.parts as Record<FilePart, string>;
export const weights = data.weights as Record<Weight, { title: string; days: number }>;
export const subjectTitle = (key: string): string => (key in subjects ? subjects[key as Subject].title : 'Something else');
/** What can be chosen for a finding. */
export const findingSubjects: [string, string][] = [...(Object.keys(subjects) as Subject[]).map((k): [string, string] => [k, subjects[k].title]), ['other', 'Something else']];

export type PageState = 'none' | 'early' | 'open' | 'over' | 'stopped';
export const pageWords: Record<PageState, { title: string; area: Area }> = { none: { title: 'No page', area: 'store' }, early: { title: 'Opens on the first day', area: 'day' }, open: { title: 'Can look now', area: 'centres' }, over: { title: 'The time is over', area: 'store' }, stopped: { title: 'Closed', area: 'support' } };
export const findingWords: Record<'open' | 'done' | 'closed', { title: string; area: Area }> = { open: { title: 'To repair', area: 'day' }, done: { title: 'Repaired, to be looked at', area: 'centres' }, closed: { title: 'Closed', area: 'money' } };

export interface Office { key: string; title: string; law: string; answerDays: number | null; shows: Subject[] }
export interface NewInspection { offices: Office[]; today: string; recordsFrom: string }
export interface About { office: string; law: string; why: string; name: string; card?: string; letter: string; letterOn: string }
export interface Finding { id: string; number: number; subject: string; weight: Weight; words: string; byInspector: boolean; due: string; days: number; forId?: string | null; for?: string | null; state: 'open' | 'done' | 'closed'; proof: string | null; doneOn: string | null; doneBy: string | null; closedByInspector: boolean | null }
export interface InspectionAsk { id: string; words: string; answer: string | null; at: string }
interface Head { id: string; recordsFrom: string; recordsUntil: string; from: string; until: string; state: 'open' | 'closed'; page: PageState }
export interface FileRow { id: string; number: number; patient: string | null; parts: FilePart[]; from: string; until: string; why: string; named: boolean; quiet: string | null; state: 'wanted' | 'ready' | 'no'; by: string; looks: number }
export interface InspectionPage extends Head {
    number: number; about: About; subjects: Subject[]; called: boolean; checkedBy: string; checkedAt: string; stopped: 'centre' | 'codes' | null; today: string; may: { keep: boolean; read: boolean; /** Nobody else may say that a repair is fine. */ alone: boolean }; me: string;
    reportOn: string | null; answeredOn: string | null; /** Null: we know no such day for this office. */ answerUntil: string | null; answerDays: number | null; files: FileRow[]; findings: Finding[]; asks: InspectionAsk[];
    looks: { id: number; what: string; file: number | null; at: string }[]; history: { id: number; words: string; by: string; finding: string | null; at: string }[]; team: { id: string; name: string }[];
}
export interface InspectorPage extends Head { about: About; centre: string; address: string | null; look: { colour: string | null; logo: string | null }; today: string; lists: { key: Subject; title: string; about: string }[]; files: { id: string; number: number; parts: FilePart[]; from: string; until: string }[]; findings: Finding[]; asks: InspectionAsk[] }
export interface InspectionBoard {
    may: { keep: boolean; see: boolean }; today: string; country: string; visits: { id: string; number: number; office: string; name: string; from: string; until: string; state: 'open' | 'closed'; page: PageState; open: number; all: number; answerUntil: string | null }[];
    findings: (Finding & { inspection: string; visit: number })[]; release: { id: string; inspection: string; number: number; visit: number }[];
    numbers: { visits: number; open: number; late: number; look: number; repaired: number; inTime: number }; months: { labels: string[]; found: number[]; repaired: number[] }; subjects: { key: string; open: number; all: number }[];
}
export interface Sheet { title: string; about: string; columns: string[]; rows: string[][]; more: boolean; from: string; until: string; centre: string; look: { colour: string | null; logo: string | null } }
export interface FileBody { who: string; entries: { day: string; title: string; lines: string[] }[]; left: number }
/** In the account of the patient. */
export interface MyInspector { id: string; who: string; centre: string; office: string; law: string; why: string; parts: FilePart[]; named: boolean; at: string; looks: string[] }

export const daysWords = (n: number): string => (n < 0 ? `${-n} ${n === -1 ? 'day' : 'days'} late` : n === 0 ? 'Today' : n === 1 ? '1 day left' : `${n} days left`);
export const lookedAt = (l: { what: string; file: number | null }): string => (l.what === 'opened' ? 'Opened the page' : l.what === 'wrong' ? 'Typed a wrong code' : l.what === 'file' ? `Read patient ${l.file}` : `Read: ${subjectTitle(l.what)}`);

/** The first line of the page: what cannot wait. */
export function inspectionHead(b: InspectionBoard): { title: string; note: string } {
    const n = b.numbers;
    if (n.late) return { title: `${n.late} ${n.late === 1 ? 'finding is' : 'findings are'} late`, note: 'Repair the dangerous ones first.' };
    if (n.open) return { title: `${n.open} ${n.open === 1 ? 'finding' : 'findings'} to repair`, note: b.may.see ? 'Each one has a last day and a person.' : 'Say what you did, and where one can see it.' };
    if (b.visits.some((v) => v.state === 'open')) return { title: 'An inspector is here', note: 'Answer questions the same day.' };
    return { title: 'Nothing is open', note: 'When an inspector comes, first look at the card and the letter.' };
}
/** What still has to happen before the page can open, in the order of doing. */
export function subjectsFor(office: Office | undefined): Subject[] {
    return office?.shows ?? [];
}
