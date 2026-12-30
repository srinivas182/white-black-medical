import data from '../after-home.json' with { type: 'json' };
import { t } from './words';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const afterRules = data.rules;
export type ThingState = keyof typeof data.steps;
export type ReportPart = keyof typeof data.parts;
export const thingSteps = data.steps as Record<ThingState, string>;
export const reportParts = data.parts as Record<ReportPart, string>;
export type AfterAnswer = 'yes' | 'no' | 'unknown';
/** inside: still here. again: in hospital again. lost: called as often as the hospital wants, and not reached. */
export type AfterCheck = 'inside' | 'look' | 'read' | 'done' | 'stop' | 'again' | 'none' | 'soon' | 'lost' | 'asked' | 'call';
/** yes: the patient agreed, and nobody has made the link. late: nobody has opened it for too long. */
export type ReportState = 'none' | 'draft' | 'signed' | 'asked' | 'yes' | 'no' | 'sent' | 'late' | 'read';

export interface AfterRow { id: string; name: string; number: number; gone: string | null; inApp: boolean; check: AfterCheck; due: string | null; tries: number; things: number; thingsLate: number; report: ReportState; /** Of the next doctor. */ questions: number }
export interface AfterBoard { rows: AfterRow[]; today: string; rule: { days: number; tries: number } | null; chart: { labels: string[]; reached: number[]; not: number[]; open: number[] } }
export interface AfterQuestion { key: string; words: string; look: '' | 'yes' | 'no' }
export interface AfterRuleBody { days: number; tries: number; readDays: number; questions: AfterQuestion[] }
export interface AfterRulesPage { me: string; can: { write: boolean; sign: boolean }; rules: (AfterRuleBody & { id: string; by: string; byId: string; at: string; signed: { by: string; at: string } | null })[] }
export interface HomeThing { id: number; name: string; from: string; phone: string; needed: string | null; back: string | null; state: ThingState; words: string; by: string; at: string; late: boolean }
export interface NextReport { id: string; parts: { key: ReportPart; title: string; words: string }[]; asks: { words: string; day: string | null }[]; contact: { name: string; phone: string }; medicines: { at: string; by: string; old: boolean; lines: { state: string; name: string; how: string; for: string }[] } | null; by: string; at: string; signed: { by: string; at: string } | null; /** Words about HIV, the mind, abuse, birth or addiction were found. */ private: boolean }
export interface NextTalk { id: number; words: string; at: string; reply: { words: string; by: string; at: string } | null }
export interface NextDoor { id: string; who: { name: string; practice: string; phone: string }; state: 'asked' | 'yes' | 'no' | 'open' | 'over' | 'stopped'; why: string | null; answer: { by: string; how: string; at: string } | null; opened: string | null; until: string | null; read: string | null; late: boolean; took: { by: string; at: string } | null; talk: NextTalk[] }
export interface AfterStep { id: number; kind: 'asked' | 'said' | 'called' | 'missed' | 'stop'; by: string; at: string; words: string; who: string | null; agreed: string | null; answers: { words: string; answer: AfterAnswer; look: boolean }[]; look: boolean; seen: { words: string; by: string; at: string } | null }
export interface AfterFile {
    stay: string; patient: { id: string; name: string; number: number; age: number; birthDate: string; phone: string | null }; gone: string | null; today: string; died: boolean; paper: boolean; inApp: boolean; can: { write: boolean; sign: boolean };
    rule: (AfterRuleBody & { id: string }) | null; check: AfterCheck; due: string | null; tries: number; steps: AfterStep[]; things: HomeThing[]; report: NextReport | null; draft: NextReport | null; doors: NextDoor[]; begin: { for: string; done: string; contact: { name: string; phone: string } };
}
/** For the patient, on the page for home. */
export interface MyAfter {
    questions: { rule: string; list: { key: string; words: string }[] } | null;
    said: { at: string; phone: boolean; answers: { words: string; answer: AfterAnswer }[]; words: string; agreed: string | null; look: boolean; seen: { by: string; at: string } | null } | null;
    things: Pick<HomeThing, 'id' | 'name' | 'from' | 'phone' | 'needed' | 'back' | 'state'>[]; report: (NextReport & { doors: NextDoor[] }) | null;
}

export const answerWords: Record<AfterAnswer, string> = { yes: 'Yes', no: 'No', unknown: 'Does not know' };

const checks: Record<AfterCheck, [Area, string]> = { look: ['store', 'A doctor has to look'], call: ['day', 'Call today'], lost: ['store', 'Not reached'], read: ['support', 'Read the words'], asked: ['centres', 'Asked in the app'], soon: ['setup', 'Not yet'], done: ['money', 'Answered'], stop: ['setup', 'Nobody calls'], again: ['support', 'In hospital again'], none: ['setup', 'No questions signed'], inside: ['centres', 'Still here'] };
export const afterCheck = (r: { check: AfterCheck; tries: number }): { area: Area; words: string } => ({ area: checks[r.check][0], words: r.check === 'call' && r.tries > 0 ? `Call again, ${r.tries} ${r.tries === 1 ? 'time' : 'times'} not reached` : checks[r.check][1] });

const reports: Record<ReportState, [Area, string]> = { none: ['setup', 'No report'], draft: ['day', 'Sign the report'], signed: ['day', 'Ask who may read it'], asked: ['centres', 'The patient is asked'], yes: ['day', 'Make the link'], no: ['setup', 'The patient said no'], sent: ['centres', 'Sent, not read yet'], late: ['store', 'Nobody has read it, call'], read: ['money', 'Read'] };
export const reportState = (s: ReportState): { area: Area; words: string } => ({ area: reports[s][0], words: reports[s][1] });

const rank: Record<AfterCheck, number> = { look: 0, lost: 1, call: 2, read: 3, asked: 5, inside: 6, soon: 7, again: 8, none: 8, done: 9, stop: 9 };
const place = (r: AfterRow) => Math.min(rank[r.check], r.questions > 0 ? 1 : 9, r.thingsLate > 0 || r.report === 'late' ? 4 : 9);
/** Whoever may be in danger first, then whoever waits longest. */
export const afterOrder = (rows: AfterRow[]): AfterRow[] => [...rows].sort((a, b) => place(a) - place(b) || (a.due ?? '9').localeCompare(b.due ?? '9') || a.name.localeCompare(b.name));
export const afterOpen = (r: AfterRow): boolean => place(r) <= 4 || r.things > 0 || ['draft', 'signed', 'yes'].includes(r.report);

export function afterHead(rows: AfterRow[], signed: boolean): { state: 'good' | 'look' | 'bad'; title: string; text: string } {
    const of = (...c: AfterCheck[]) => rows.filter((r) => c.includes(r.check)).length;
    const [look, call] = [of('look'), of('call', 'lost')];
    const asks = rows.filter((r) => r.questions > 0).length;
    if (look > 0) return { state: 'bad', title: look === 1 ? 'One answer worries' : `${look} answers worry`, text: 'A doctor has to look now, and somebody calls. Is it urgent? Then send an ambulance.' };
    if (asks > 0) return { state: 'look', title: 'The next doctor has a question', text: 'Answer it, or call. The other doctor treats this person now.' };
    if (call > 0) return { state: 'look', title: call === 1 ? 'Call one person today' : `Call ${call} people today`, text: 'Whoever waits longest stands first.' };
    if (!signed) return { state: 'look', title: 'No questions are signed yet', text: 'Your hospital writes when and what you ask. Until then nobody is asked.' };
    return { state: 'good', title: 'Nobody waits for a call', text: 'Whoever went home stands here on the right day.' };
}

/** For the patient: in which state a thing is. */
export function thingWords(s: ThingState): string {
    return { wanted: t`The hospital still arranges it`, asked: t`Arranged, not there yet`, there: t`It is there`, shown: t`It is there, and somebody has shown it`, back: t`It went back`, off: t`Not needed any more` }[s];
}
export function doorWords(d: Pick<NextDoor, 'state' | 'read' | 'took'>): string {
    if (d.state === 'open') return d.took ? t`Has read it, and goes on with your care` : d.read ? t`Has opened it` : t`Has not opened it yet`;
    return { asked: t`We ask you: may this doctor read it?`, yes: t`You said yes. The hospital sends it.`, no: t`You said no. Nothing goes out.`, over: t`The time is over. It is closed.`, stopped: t`It is stopped. This doctor cannot open it.` }[d.state];
}
export function myAnswer(a: AfterAnswer): string {
    return { yes: t`Yes`, no: t`No`, unknown: t`I do not know` }[a];
}
/** Titles of the report. The words of the doctor stay as they are. */
export function partWords(k: ReportPart): string {
    return { for: t`Why you were here`, done: t`What was done`, now: t`How you went home`, changed: t`What changed in your medicines, and why`, open: t`Results that are still open` }[k];
}
