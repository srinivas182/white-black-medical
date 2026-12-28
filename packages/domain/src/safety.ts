import { land } from './place';
import rules from '../safety.json' with { type: 'json' };

export type IncidentKind = 'care' | 'privacy' | 'device' | 'staff' | 'place';
export type HarmKey = 'almost' | 'none' | 'small' | 'some' | 'serious';
export type IncidentStage = 'open' | 'working' | 'closed';
export type LookReason = 'self' | 'colleague' | 'family' | 'no_reason' | 'many';
export type PaperState = 'good' | 'soon' | 'ended';

export const incidentKinds = rules.kinds as { key: IncidentKind; title: string; note: string }[];
export const harms = rules.harm as { key: HarmKey; title: string; level: number }[];
export const kindTitle = (key: IncidentKind): string => incidentKinds.find((k) => k.key === key)?.title ?? key;
export const harmTitle = (key: HarmKey): string => harms.find((h) => h.key === key)?.title ?? key;
export const lookReason = (key: LookReason): string => rules.looks.reasons.find((r) => r.key === key)?.title ?? key;
export const stageWords: Record<IncidentStage, string> = { open: 'New', working: 'In work', closed: 'Closed' };
/** The levels of the national guideline, in simple words. */
export const levelWords: Record<number, string> = { 1: 'Level 1, serious', 2: 'Level 2, some harm', 3: 'Level 3, small harm', 4: 'Level 4, no harm' };

export interface IncidentRow { id: string; number: number; kind: IncidentKind; harm: HarmKey; level: number; stage: IncidentStage; day: string; at: string; /** Steps that are late. */ late: number; open: number; words: string }
export interface IncidentStep { id: string; title: string; link: string | null; due: string; late: boolean; own: boolean; done: { by: string; at: string; note: string } | null }
export interface IncidentFile extends IncidentRow {
    reporter: string | null; mine: boolean; place: string; patient: { id: string; name: string } | null; /** The patient of this file, for who may not see patients. */ hasPatient: boolean; learned: string | null; mayHandle: boolean;
    steps: IncidentStep[]; lines: { id: number; actor: string; text: string; at: string }[];
}
export interface NoticeRow { id: string; number: number; kind: 'recall' | 'privacy' | 'news'; title: string; from: string; at: string; done: boolean }
export interface NoticeFile extends NoticeRow { words: string; todo: string; product: string | null; batch: string | null; /** Bought here. Null: not about goods. */ bought: number | null; /** False: the order had no batch number. */ certain: boolean; found: number | null; doneBy: string | null; mayAnswer: boolean; patients: { id: string; name: string; what: string; day: string }[] | null }
export interface PaperRow { id: string; who: string | null; person: string | null; kind: string; title: string; number: string; ends: string; left: number; state: PaperState }
export interface LookFlag { id: string; staff: string; staffId: string; patient: { id: string; name: string } | null; day: string; looks: number; reasons: LookReason[]; mayCheck: boolean }
export interface SafetyPage {
    mayHandle: boolean; notices: NoticeRow[]; mine: IncidentRow[]; /** Null: not here, or nothing for this person. */ inspections?: { waiting: number } | null;
    lead: null | { numbers: { open: number; late: number; looks: number; papers: number }; incidents: IncidentRow[]; months: { labels: string[]; almost: number[]; harm: number[] }; kinds: { name: string; value: number }[]; looks: LookFlag[]; papers: PaperRow[] };
}

export const paperKinds = (who: 'person' | 'centre'): { key: string; title: string }[] => (land().code === 'ZA' ? rules.papers.ZA : rules.papers['*'])[who];

/** A letter to people after a breach, with the four things that the law wants. A lawyer reads it before it goes out. */
export function breachLetter(l: { centre: string; day: string; what: string; doing: string; advice: string; who: string; phone: string }): string {
    return [
        `Dear patient,`, `On ${l.day} something happened with personal information that you trusted to ${l.centre}.`, `What happened: ${l.what}`, `What it can mean for you: somebody else may know these things about you.`, ...(l.who.trim() ? [`Who has or had it: ${l.who}`] : []),
        `What we do: ${l.doing}`, `What you can do: ${l.advice}`, `We are sorry. Call us with any question: ${l.phone}`, `We have also told the Information Regulator. You can complain there: inforegulator.org.za`, l.centre,
    ].join('\n\n');
}
