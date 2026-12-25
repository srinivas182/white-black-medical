import data from '../talk.json' with { type: 'json' };
import type { Values } from './vitals';

export type TalkKind = keyof typeof data.kinds;
export type TalkEnd = keyof typeof data.ends;
export type TalkShows = keyof typeof data.shows;
export type TalkKnown = keyof typeof data.known;
export type YesBy = keyof typeof data.yesBy;
export type YesHow = keyof typeof data.yesHow;
export const talkRules = data.rules;
export const { shows: talkShows, known: talkKnown, yesBy, yesHow, promises: advicePromises } = data;
export const talkKinds = data.kinds as Record<TalkKind, { title: string; note: string; area: 'centres' | 'store' | 'control' }>;
export const talkEnds = data.ends as Record<TalkEnd, { title: string; area: 'money' | 'day' | 'control' | 'setup' }>;

/** waits: nobody has answered. nobody: all who were asked cannot. over: who asked has said what happens. */
export type TalkState = 'waits' | 'advised' | 'nobody' | 'over';
export const talkStates: Record<TalkState, { title: string; area: 'day' | 'money' | 'store' | 'setup' }> = { waits: { title: 'Waits', area: 'day' }, advised: { title: 'Advice is here', area: 'money' }, nobody: { title: 'Nobody can help', area: 'store' }, over: { title: 'Finished', area: 'setup' } };

export interface TalkRow { id: string; kind: TalkKind; patient: string; by: string; who: string[]; start: string; urgent: boolean; at: string; state: TalkState; /** Longer than it should take. */ late: boolean; today: boolean }
export interface TalkBoard { toMe: TalkRow[]; mine: TalkRow[]; old: TalkRow[]; numbers: { open: number; toMe: number; /** Middle time until advice, 90 days. */ hours: number | null; /** How often the advice was followed, in percent. */ used: number | null }; kinds: { name: TalkKind; value: number }[] }
/** Exactly what the other doctor could read. */
export interface TalkShown { age: string; sex: string; name?: string; allergies?: string; medicines?: string; vitals?: { at: string | null; values: Values } }
export interface TalkLine { id: string; kind: 'words' | 'photo' | 'advice'; words: string | null; by: string; at: string; mine: boolean }
export interface TalkGuest { id: string; name: string; outside: boolean; field: string | null; number: string | null; known: string | null; state: 'asked' | 'advised' | 'declined' | 'stopped'; me: boolean; opened: string | null; until: string | null; /** Cannot open it now. */ over: boolean }
export interface TalkFile extends TalkRow {
    question: string; shown: TalkShown; patientId: string; mine: boolean; mayWrite: boolean; mayAdvise: boolean; mayEnd: boolean; yes: { by: string; name: string; how: YesHow; at: string; lines: [number, number][][] | null } | null;
    guests: TalkGuest[]; lines: TalkLine[]; end: { kind: TalkEnd; words: string | null; by: string | null; at: string | null } | null;
}
export interface TalkForm { patient: { id: string; name: string; years: number; maySign: boolean; child: boolean; unchecked: boolean }; team: { id: string; name: string; role: string }[]; has: Pick<TalkShown, 'allergies' | 'medicines' | 'vitals'>; mayAsk: boolean }
export interface AdvicePage { me: string; number: string; state: TalkGuest['state']; kind: TalkKind; urgent: boolean; question: string; shown: TalkShown; at: string; until: string | null; asker: { name: string; roles: string[]; phone: string; number: string | null }; centre: string; look: { colour: string | null; logo: string | null }; lines: TalkLine[] }

/** "3 hours", "2 days" */
export const tookWords = (hours: number | null): string => (hours === null ? 'None yet' : hours < 1 ? `${Math.max(1, Math.round(hours * 60))} min` : hours < 48 ? `${Math.round(hours)} ${Math.round(hours) === 1 ? 'hour' : 'hours'}` : `${Math.round(hours / 24)} days`);
export const personWords = (s: TalkShown): string => [s.name, s.age, s.sex === 'other' ? '' : s.sex].filter(Boolean).join(', ');
/** What makes sense to say at the end. Without advice there is only one. */
export const endsFor = (advised: boolean): TalkEnd[] => (advised ? ['yes', 'part', 'other'] : ['none']);
