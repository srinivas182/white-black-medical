type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
import book from '../training.json' with { type: 'json' };

/* ---------- Trainings ---------- */
export type TrainingKind = keyof typeof book.kinds;
export type TopicResult = keyof typeof book.results;
export type Answer = keyof typeof book.answers;
export type Mood = keyof typeof book.moods;
export interface Topic { key: string; title: string; who: string; minutes: number; area: Area; show: string[]; try: string[] }
export const topics = book.topics as Topic[];
export const trainingKinds = book.kinds;
export const topicResults = book.results;
export const answerWords = book.answers;
export const moodWords = book.moods;

export interface Training {
    id: string; centreId: string; centre: string; kind: TrainingKind; /** 2027-01-07 */ day: string; time: string; until: string; minutes: number; topics: string[]; trainer: string; trainerId: string; state: 'planned' | 'done' | 'off'; note: string | null;
    /** The time has come: now it can be finished. */ begun: boolean; results: Record<string, TopicResult>; people: number | null; answers: Record<Answer, number>; /** The day is over and nobody has written down how it was. */ late: boolean;
}
export type WeekTrouble = 'bad' | 'untrained' | 'again' | 'unsure' | 'unpractised';
export interface WeekRow { id: string; name: string; opened: string; days: number; done: number; of: number; team: number; practised: number; moods: Record<Mood, number>; next: string | null; last: string | null; again: string[]; troubles: WeekTrouble[] }
export interface TrainingPage {
    centres: { id: string; name: string }[]; trainers: { id: string; name: string }[]; plans: Training[]; rows: WeekRow[]; more: number; today: string;
    numbers: { centres: number; week: number; alone: number | null; answers: number; untrained: number };
    days: { labels: string[]; good: number[]; ok: number[]; bad: number[] }; again: { name: string; value: number }[];
}
export const weekTroubles: Record<WeekTrouble, { title: string; todo: string }> = {
    bad: { title: 'Bad days', todo: 'Call today, and ask what went wrong. Then look under Fixes.' },
    untrained: { title: 'No training yet', todo: 'Plan one before the first patients come.' },
    again: { title: 'Has to be shown again', todo: 'Plan a short one by video.' },
    unsure: { title: 'People need more help', todo: 'Ask the owner who, and sit beside that person for an hour.' },
    unpractised: { title: 'Few have practised', todo: 'Let each person try the practice centre. It takes ten minutes.' },
};
/** 95 → "1 h 35 min" */
export const long = (minutes: number): string => [minutes >= 60 && `${Math.floor(minutes / 60)} h`, minutes % 60 > 0 && `${minutes % 60} min`].filter(Boolean).join(' ') || '0 min';
/** What the chosen topics need, in full quarters of an hour and with a break after two hours. */
export function planned(keys: string[]): number {
    const sum = topics.filter((t) => keys.includes(t.key)).reduce((n, t) => n + t.minutes, 0);
    return Math.min(book.longest, Math.ceil((sum + (sum > 120 ? 15 : 0)) / 15) * 15);
}
/** What a centre sees on My day in its first weeks. */
export interface FirstWeeks { next: { kind: TrainingKind; day: string; time: string; until: string; trainer: string; topics: string[] } | null; rate: { id: string; day: string } | null; ask: boolean }

/* ---------- Fixes ---------- */
export type FixKind = keyof typeof book.fixes.kinds;
export type FixHarm = keyof typeof book.fixes.harms;
export type FixState = 'new' | 'doing' | 'done' | 'no';
export const fixKinds = book.fixes.kinds;
export const fixHarms = book.fixes.harms as Record<FixHarm, { title: string; hours: number | null }>;
export const fixStates: Record<FixState, string> = { new: 'New', doing: 'We work on it', done: 'Repaired', no: 'We will not do it' };
export interface Fix { id: string; number: number; title: string; kind: FixKind; harm: FixHarm; state: FixState; words: string | null; at: string; by: string; /** How many asked, and from how many centres. */ asked: number; centres: number; /** Hours over the time we gave ourselves. */ late: number | null; hours: number | null; ended: string | null }
export interface FixesPage { fixes: Fix[]; ended: Fix[]; numbers: { open: number; stops: number; late: number; done: number; middle: number | null }; days: { labels: string[]; fresh: number[]; done: number[] } }
/** What we did because somebody told us. */
export interface Repaired { id: string; title: string; words: string; day: string; /** Somebody of this centre told us. */ yours: boolean }
export const ago = (hours: number): string => (hours < 1 ? 'under an hour' : hours < 48 ? `${hours} ${hours === 1 ? 'hour' : 'hours'}` : `${Math.floor(hours / 24)} days`);
