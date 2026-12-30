import book from '../quality.json';
import type { ChecksShort, Mark } from './checks';

export type CauseKey = keyof typeof book.causes;
export const causes = book.causes as Record<CauseKey, string>;
export const everyWords = book.every as Record<string, string>;
export const reportWords = book.infection.report as Record<string, string>;
export const fromWords = book.infection.from as Record<'here' | 'outside' | 'unknown', string>;
export const hands = book.hands;
export const startLists = book.start;
export const infectionStart = { least: book.infection.leastDefault, days: book.infection.daysDefault };
export const lineMost = book.lineMost;

export interface QualityTask { id: string; title: string; who: string; mine: boolean; due: string; late: boolean; from: string; about: 'incident' | 'infection' | 'round' | 'risk' | 'practice' | 'pilot' | ''; incident: string | null; done: { by: string; note: string } | null; /** A month has gone: did it help? */ ask: boolean; helped: boolean | null; /** A photo is asked for. */ photo: boolean; /** wait: somebody else has to look at it. */ look: '' | 'wait' | 'fine' | 'back'; mayLook: boolean; marks: Mark[]; lines: string[] }
export interface TeamLesson { id: string; title: string; words: string; at: string; read: boolean; /** Only for the lead, and only how many. */ readers: number | null }
export interface CheckListLine { id: string; name: string; kind: 'ticks' | 'hands'; every: number; active: boolean; last: string | null; place: string; percent: number | null; next: string; late: boolean }
export interface CheckListFull { id: string; name: string; kind: 'ticks' | 'hands'; lines: { key: string; text: string }[]; every: number; active: boolean }
export interface Colleague { id: string; name: string }
export interface QualityBoard {
    today: string; lead: boolean; looks: boolean; infections: boolean; tasks: QualityTask[]; lessons: TeamLesson[]; team: Colleague[]; people: number; lists: CheckListLine[];
    numbers: { mine: number; late: number; unread: number; rounds: number; alarms: number }; months: { labels: string[]; fine: number[] } | null; fails: { name: string; value: number; note: string }[]; causes: { name: string; value: number }[];
    /** Null: the centre does not have checks and policies. */ checks: ChecksShort | null;
}
export interface RoundLine { id: string; place: string; at: string; by: string; good: number; seen: number; words: string; missing: string[]; marks: Mark[]; no: { key: string; text: string }[] }
export interface InfectionKindLine { id: string; name: string; least: number; days: number; report: number; active: boolean; now: number; usual: number; more: boolean }
export interface InfectionRow {
    id: string; kind: string; who: 'patient' | 'staff' | 'visitor'; name: string; patient: string | null; began: string; sure: boolean; from: 'here' | 'outside' | 'unknown'; place: string; apart: boolean; words: string;
    report: { until: string; late: boolean; done: { by: string; at: string; number: string } | null } | null; by: string; over: string | null; wrong: boolean;
}
export interface InfectionAlarm { id: string; kind: string; count: number; usual: number; at: string; over: { by: string; at: string; words: string } | null }
export interface InfectionBoard {
    today: string; sees: boolean; setUp: boolean; team: Colleague[]; link: string; numbers: { open: number; apart: number; here: number; report: number }; kinds: InfectionKindLine[]; alarms: InfectionAlarm[]; rows: InfectionRow[];
    weeks: { labels: string[]; here: number[]; other: number[] }; places: { name: string; value: number }[];
}
export interface IncidentExtra { causes: CauseKey[]; team: Colleague[]; tasks: QualityTask[]; before: { kind: number; same: { id: string; number: number; day: string; open: boolean }[] }; lesson: { id: string; title: string } | null }

export const percent = (good: number, seen: number): number => (seen === 0 ? 0 : Math.round((100 * good) / seen));
/** Green, yellow, red: always with the number next to it. */
export const fineArea = (p: number): 'money' | 'day' | 'support' => (p >= book.goodFrom ? 'money' : p >= book.goodFrom - 20 ? 'day' : 'support');
/** 1.5 becomes "1,5", 2 stays "2". */
export const usualWords = (usual: number): string => (usual === 0 ? 'none' : String(usual).replace('.', ','));
export const whoWords = { patient: 'Patient', staff: 'A colleague', visitor: 'A visitor' } as const;
