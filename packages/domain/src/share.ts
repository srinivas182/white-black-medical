import type { OwnAllergy, OwnMedicine, Entry } from './passport';
import rules from '../share.json';

export type SharePart = keyof typeof rules.shows;
export type ShareReason = keyof typeof rules.reasons;
export type KnownBy = keyof typeof rules.known;
export const shareRules = rules;
/** Shortest first. */
export const shareHours = Object.entries(rules.hours).map(([hours, words]) => ({ hours: Number(hours), words })).sort((a, b) => a.hours - b.hours);

export interface ShareLine {
    id: string; who: string; person: string; /** Null: the code is not used yet. */ centre: string | null; state: 'asked' | 'ready' | 'open' | 'ended' | 'refused' | 'lapsed'; by: string | null; reason: string | null;
    shows: string[]; hides: string[]; until: string | null; at: string; looks: { id: number; name: string; at: string }[];
}
export interface SharePage {
    people: { id: string; name: string; /** Another adult: ask first. */ adult: boolean; private: boolean; centres: { id: string; name: string }[] }[];
    asked: ShareLine[]; open: ShareLine[]; old: ShareLine[]; /** Looks in 30 days. */ looks: number; code?: string | null;
}
export interface NewShare { who: string; shows: SharePart[]; hides: string[]; hours: number; agreed: boolean; question?: string | null }

/** What a doctor gets. */
export interface SharedPassport {
    patient: { id: string; name: string; birthDate: string; unchecked: boolean }; mayAsk: boolean; asked: 'asked' | 'ready' | 'refused' | null;
    share: { id: string; shows: SharePart[]; by: string | null; until: string | null; medicines: OwnMedicine[]; allergies: OwnAllergy[]; entries: Entry[]; more: boolean } | null;
}

/** 12345678 is hard to say. 1234 5678 is not. */
export const spoken = (code: string): string => code.replace(/^(\d{4})(\d{4})$/, '$1 $2');

/** What stands in front of the doctor, in words. Empty and "not shared" are never the same. */
export const notShared = (shows: SharePart[]): string[] => (Object.keys(rules.shows) as SharePart[]).filter((k) => !shows.includes(k)).map((k) => rules.shows[k]);
