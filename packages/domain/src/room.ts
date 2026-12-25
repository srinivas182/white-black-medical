import rules from '../room.json';
import type { MyNow } from './package';

export type Want = keyof typeof rules.wants;
export type KnowsBy = keyof typeof rules.knows;
export type UsedWay = keyof typeof rules.ways;
export type EndsAs = keyof typeof rules.ends;
export type InterpreterKind = keyof typeof rules.interpreters;
/** Somebody who translates. asked: the patient has to answer. coming: the link is out. */
export interface InRoom { name: string; language: string; kind: string; state: 'asked' | 'no' | 'coming' | 'here' }
export const { interpreters, promises: interpreterPromises, points: consentPoints, version: consentVersion, wants, knows, ways, ends, opensMinutes, mostPictures } = rules;

export interface RoomLine { id: string; /** Written on this side. */ mine: boolean; by: string; words: string | null; picture: boolean; time: string }
/** early: not open yet. ask: consent first. waits: in the waiting room. open: the doctor is here. over: finished. */
export type RoomState = 'early' | 'ask' | 'waits' | 'open' | 'over' | 'closed';
interface Room { visit: string; state: RoomState; lines: RoomLine[]; /** A call service is connected and works. */ calls: boolean; want: Want | null; ended: EndsAs | null; opens: string; interpreter?: InRoom | null }
export interface MyRoom extends Room { doctor: string; /** Qualification and numbers. Empty: not filled in. */ registered?: string; there: boolean; phone: string; price: number | null; /** Name of the package that pays for it. */ paidAhead?: string | null; agreed: { at: string; version: number } | null; place: string; mayWrite: boolean; /** What this service offers. */ ways: Want[]; emergency: { title: string; number: string }[] }
export interface CareRoom extends Room {
    patient: { id: string; name: string; age: number; birthDate: string; unchecked: boolean; phone: string | null; reach: string | null }; there: boolean; came: string | null; waited: number | null; place: string | null; known: KnowsBy | null;
    /** The patient can open it: there is a link to an account. */ linked: boolean; mayInterpret?: boolean; invited: string | null; used: UsedWay | null; doctor: string; mine: boolean; service: string; time: string; mayWrite: boolean; told: { medicines: string; allergies: string; more: string } | null;
}
export interface OnlineLine { id: string; patient: string; patientId: string; person: string; service: string; time: string; state: 'coming' | 'waits' | 'open' | 'done' | 'missed'; there: boolean; waited: number | null; want: Want | null; linked: boolean }
export interface OnlinePage { today: OnlineLine[]; next: { id: string; patient: string; day: string; time: string; person: string }[]; calls: boolean; numbers: { waiting: number; today: number; wait: number | null; enough: number | null }; ways: { name: string; value: number }[]; weeks: { labels: string[]; online: number[] }; ends: { name: string; value: number }[]; /** Available now, for the person who looks. */ now?: MyNow | null; services?: { id: string; name: string }[] }

/** What a browser needs to join. The key locks picture and sound: the service never gets it. */
export interface Ticket { kind: 'livekit' | 'test'; url: string; token: string; key: string; side: 'patient' | 'staff' | 'interpreter'; video: boolean }

export type Sample = 'good' | 'weak' | 'gone';
export interface LineMemory { bad: number; good: number; picture: 'on' | 'off'; /** Turned off by us, not by a person. */ dropped: boolean; voiceWeak: boolean }
export const freshLine = (picture: boolean): LineMemory => ({ bad: 0, good: 0, picture: picture ? 'on' : 'off', dropped: false, voiceWeak: false });

/** One look at the line every 4 seconds. Three weak ones: pictures off. Five more: offer chat and phone. One good look alone changes nothing. */
export function judgeLine(m: LineMemory, s: Sample): LineMemory {
    if (s === 'good') {
        const good = m.good + 1;
        return { ...m, good, bad: good >= 2 ? 0 : m.bad, voiceWeak: good >= 2 ? false : m.voiceWeak };
    }
    const bad = m.bad + 1;
    if (m.picture === 'on') return bad >= 3 ? { bad: 0, good: 0, picture: 'off', dropped: true, voiceWeak: false } : { ...m, bad, good: 0 };
    return { ...m, bad, good: 0, voiceWeak: m.voiceWeak || bad >= 5 };
}
/** Only after a while of a good line do we offer the picture again. A person decides. */
export const mayShowAgain = (m: LineMemory): boolean => m.dropped && m.good >= 3;

/** 75 → 1:15 */
export const clock = (seconds: number): string => `${Math.floor(seconds / 60)}:${String(Math.floor(seconds % 60)).padStart(2, '0')}`;
