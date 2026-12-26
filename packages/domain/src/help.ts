import countries from '../countries.json';
import book from '../help.json';

/** Ask me: fixed answers, written by people. No machine writes here, and nothing here is medical advice. */
export interface HelpAnswer { question: string; answer: string; /** Other words people use for it. */ words?: string; /** Page on the website. */ web?: string; /** Screen in the phone app. */ app?: string }
export type HelpKind = 'centre' | 'vendor' | 'me' | 'hq';
export interface HelpLine { id: string; number: number; kind: Exclude<HelpKind, 'hq'>; topic: string; stage: 'open' | 'answered' | 'done'; urgent: boolean; unread: boolean; at: string; /** Minutes that HQ lets this person wait. */ waiting: number | null; mine?: boolean }
export interface HelpThread extends HelpLine { page: string | null; messages: { id: number; hq: boolean; by: string; words: string; at: string }[] }
export interface HelpPage { kind: HelpLine['kind']; topics: Record<string, string>; requests: HelpLine[]; thread?: HelpThread | null }

export const answers = book.answers as Record<HelpKind, HelpAnswer[]>;

const small = new Set(['the', 'and', 'how', 'can', 'what', 'where', 'who', 'does', 'did', 'was', 'are', 'you', 'our', 'not', 'for', 'with', 'have', 'has', 'this', 'that', 'cannot', 'my', 'is', 'do', 'to', 'in', 'of', 'it', 'me', 'on', 'or', 'no', 'an', 'we', 'be', 'if', 'at', 'as', 'by', 'so', 'up']);
const split = (text: string): string[] => text.toLowerCase().match(/[\p{L}\p{N}]{2,}/gu) ?? [];
/** "messages", "message" and "messaging" are the same question. */
const stem = (word: string): string => (word.length > 4 ? word.replace(/(ings?|ies|es|ed|s|y)$/, '') : word);

/** The best answers first. Nothing typed: all of them. */
export function findHelp(list: HelpAnswer[], typed: string): HelpAnswer[] {
    const asked = split(typed).filter((w) => !small.has(w)).map(stem);
    if (asked.length === 0) return typed.trim() ? [] : list;
    const has = (text: string, word: string) => split(text).some((w) => (word.length > 2 ? stem(w).startsWith(word) : w === word));
    return list
        .map((a) => ({ a, points: asked.reduce((sum, w) => sum + (has(a.question, w) ? 3 : 0) + (has(a.words ?? '', w) ? 2 : 0) + (has(a.answer, w) ? 1 : 0), 0) }))
        .filter((r) => r.points > 1).sort((x, y) => y.points - x.points).slice(0, 4).map((r) => r.a);
}

/** Answers about the page where somebody stands: the closest page first. Nothing fits: none. */
export function helpHere(list: HelpAnswer[], at: string, where: 'web' | 'app'): HelpAnswer[] {
    const page = at.split('?')[0]!;
    return list
        .map((a) => ({ a, path: a[where]?.split('?')[0] ?? '' }))
        // The first page of an area fits everywhere, so it only counts when somebody stands on it.
        .filter(({ path }) => path !== '' && (page === path || (path.split('/').length > (where === 'web' ? 2 : 1) && page.startsWith(`${path}/`))))
        .sort((x, y) => y.path.length - x.path.length).slice(0, 3).map(({ a }) => a);
}

const ill = /\b(chest pain|heart attack|stroke|bleed\w*|unconscious|not breathing|can ?not breathe|can'?t breathe|chok\w*|overdose|poison\w*|seizure\w*|fits|suicid\w*|kill myself|hurt myself|end my life|collapsed|fainted|labour|snake ?bite|burnt?|accident|pain|fever|dizzy|vomit\w*|dose|dosage|pregnan\w*|symptoms?|rash|swollen|infect\w*)\b/i;
/** Somebody types about health. Then the phone numbers come before any answer. It only looks for words: it judges nothing. */
export const soundsIll = (typed: string): boolean => ill.test(typed);

export const emergency = (country = 'ZA'): { title: string; number: string }[] => countries.find((c) => c.code === country)?.emergency ?? [];

/** 95 → 1 hour */
export function waited(minutes: number): string {
    if (minutes < 1) return 'under a minute';
    const [n, word] = minutes < 60 ? [minutes, 'minute'] : minutes < 2880 ? [Math.floor(minutes / 60), 'hour'] : [Math.floor(minutes / 1440), 'day'];
    return `${n} ${word}${n === 1 ? '' : 's'}`;
}
