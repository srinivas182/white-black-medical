import data from '../films.json' with { type: 'json' };
import shots from '../film-shots.json' with { type: 'json' };

export type FilmKey = 'order' | 'results' | 'away' | 'sample' | 'register';
/** Where somebody taps, in percent of the picture. Null: nothing to tap. */
export type Tap = { x: number; y: number } | null;
export interface FilmStep { words: string; picture: string; tap: Tap }
export interface Film { key: FilmKey; title: string; where: string; steps: FilmStep[]; seconds: number; kilobytes: number }

/** Long enough to read it slowly: people read our words in their second or third language. */
export const stepSeconds = (words: string): number => Math.max(4, Math.round(2 + words.split(' ').length * 0.45));
const taps = shots.shots as Record<string, Tap[]>;
export const filmSize = shots.size;
export const films: Film[] = data.films.map((f) => ({
    key: f.key as FilmKey, title: f.title, where: f.where, seconds: f.steps.reduce((n, w) => n + stepSeconds(w), 0), kilobytes: (shots.kilobytes as Record<string, number>)[f.key] ?? 0,
    steps: f.steps.map((words, i) => ({ words, picture: `/films/${f.key}/${i + 1}.webp?${shots.mark}`, tap: taps[f.key]?.[i] ?? null })),
}));
/** "1 minute" or "40 seconds". */
export const filmLength = (seconds: number): string => (seconds < 55 ? `${Math.round(seconds / 10) * 10} seconds` : `${Math.max(1, Math.round(seconds / 60))} ${Math.round(seconds / 60) <= 1 ? 'minute' : 'minutes'}`);
