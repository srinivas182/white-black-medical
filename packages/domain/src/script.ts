import type { MyRepeat, PharmacyNext } from './repeat';
import rules from '../script.json';

export type Schedule = keyof typeof rules.schedules;
export type FormKey = keyof typeof rules.forms;
export type StopKey = keyof typeof rules.stops;
export const { schedules, forms, stops, mostItems, presentDays, openMinutes } = rules;
export const scheduleKeys = Object.keys(schedules) as Schedule[];

/** One medicine, in the words of the doctor. We have no list of medicines: that needs a licence. */
export interface ScriptItem { name: string; strength: string; form: FormKey | ''; quantity: string; how: string; schedule: Schedule | ''; repeats: string; /** Days between two times. Schedule 5 needs them. */ every: string }
export const emptyItem = (): ScriptItem => ({ name: '', strength: '', form: '', quantity: '', how: '', schedule: '', repeats: '0', every: '' });
export interface ScriptWarning { id: string; kind: 'allergy' | 'double' | 'clash' | 'info'; /** A person has to say why it is right. */ stops: boolean; words: string; more: string | null; from: string }
export interface Prescriber { name: string; qualification: string; registration: string; practice: string; credential: string }

export type ScriptState = 'open' | 'part' | 'given' | 'stopped' | 'ended';
export interface ScriptLine { id: string; number: number; day: string; what: string; state: ScriptState; signed: 'paper' | 'service' | 'practice'; patient: string; patientId: string; by: string; present: string; asks: number }
export interface GivenLine { id: string; at: string; amount: string; pharmacy: string; pharmacist: string; registration: string; note: string | null }
export interface FiledItem { name: string; strength: string; form: string; quantity: number; unit: string; /** Schedule 6: the law wants words too. */ words: string | null; how: string; schedule: string; /** How often it may be given in all. */ times: number; given: GivenLine[]; /** In tablets, ml and so on, over all repeats. */ left: number; until: string; /** Days between two times, when the doctor wrote them. */ every: number | null }
export interface ScriptQuestion { id: string; words: string; pharmacy: string; pharmacist: string; phone: string; at: string; answer: string | null; answeredBy: string | null }
export interface ScriptFile {
    id: string; number: number; day: string; state: ScriptState; code: string; signed: ScriptLine['signed']; seal: { by: string; issuer: string; fits: boolean; at: string; accreditation: string } | null; present: string;
    prescriber: { name: string; qualification: string; registration: string; practice: string; centre: string; address: string; phone: string }; patient: { name: string; id: string; age: string; sex: string; address: string };
    items: FiledItem[]; allergies: string; reasons: { words: string; because: string }[]; stopped: { why: string; at: string } | null; questions: ScriptQuestion[];
}
export interface MyScript extends MyRepeat { id: string; number: number; centre: string; who: string; by: string; day: string; state: ScriptState; signed: ScriptLine['signed']; code: string; /** An SVG with the address for the pharmacy. */ picture: string; present: string; items: { name: string; how: string; left: number; unit: string; until: string; last: string | null }[] }
export interface PrescribePage {
    patient: { id: string; name: string; age: number; birthDate: string; idNumber: string | null; unchecked: boolean }; address: string; told: string; takes: string; prescriber: Prescriber | null; registrationEnds: string | null; centre: { address: string | null };
    before: { name: string; strength: string; form: FormKey; quantity: string; how: string; schedule: Schedule; repeats: string; every: string; day: string }[]; signer: { title: string; practice: boolean } | null; checker: string | null;
}

export interface ScriptsPage { scripts: ScriptLine[]; more: boolean; numbers: { month: number; open: number; collected: number | null; asks: number }; states: Partial<Record<ScriptState, number>>; weeks: { labels: string[]; written: number[] }; questions: (ScriptQuestion & { script: string; number: number; patient: string; by: string })[]; mayWrite: boolean }

export const stateWords: Record<ScriptState, string> = { open: 'Not collected', part: 'Partly collected', given: 'All given', stopped: 'Stopped', ended: 'Too old' };
export const signedWords: Record<ScriptLine['signed'], string> = { paper: 'Signed by hand', service: 'Signed electronically', practice: 'Practice only' };

export const mostRepeats = (s: Schedule | ''): number => (s === '' ? 0 : schedules[s].repeats);
/** A Schedule 6 medicine loses its repeats when it is chosen. */
export const withSchedule = (i: ScriptItem, schedule: Schedule): ScriptItem => ({ ...i, schedule, repeats: String(Math.min(Number(i.repeats) || 0, mostRepeats(schedule))) });
/** 28 tablets, given 3 times */
export const inWords = (i: ScriptItem): string => {
    const unit = i.form ? forms[i.form].unit : '';
    const times = 1 + (Number(i.repeats) || 0);
    return [`${i.quantity || '?'} ${unit}`.trim(), times > 1 ? `given ${times} times` : 'given once', ...(times > 1 && i.every ? [`${i.every} days between two times`] : [])].join(', ');
};
/** K7M2P-4XQ9R: read out loud on the phone, so no letters that look alike. */
export const plainCode = (typed: string): string => typed.toUpperCase().replace(/[^A-Z0-9]/g, '');
export const shownCode = (code: string): string => `${code.slice(0, 5)}-${code.slice(5)}`;
/** What the page of a pharmacy gets next to the prescription. */
export type PharmacyFile = Omit<ScriptFile, 'id' | 'number'>;
export type { PharmacyNext };
