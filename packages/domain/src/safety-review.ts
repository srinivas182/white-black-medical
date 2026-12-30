import data from '../safety-review.json' with { type: 'json' };

type Area = 'centres' | 'day' | 'money' | 'support' | 'control' | 'setup' | 'store';
export type ReviewKind = keyof typeof data.kinds;
export type ReviewWeight = keyof typeof data.weights;
export type ReviewArea = keyof typeof data.areas;
export type ReviewState = 'open' | 'fixed' | 'closed' | 'kept';
export const reviewDays = data.days;
export const reviewRules = data.rules;
export const reviewKinds = data.kinds as Record<ReviewKind, { title: string; note: string }>;
export const reviewWeights = data.weights as Record<ReviewWeight, { title: string; note: string }>;
export const reviewAreas = data.areas as Record<ReviewArea, string>;
export interface Danger { number: number; danger: string; answer: string; state: string; /** Not finished, or somebody from outside still has to say something. */ open: boolean; tested: boolean }
export interface DangerSum { all: number; tested: number; open: number }
export interface ReviewPoint {
    id: string; number: number; kind: ReviewKind; area: ReviewArea; weight: ReviewWeight; title: string; words: string; state: ReviewState; /** Found by somebody from outside. */ outside: boolean; by: string; at: string; /** We live with it until then. */ until: string | null;
    threat: { number: number; danger: string } | null; lines: { id: number; kind: 'fixed' | 'good' | 'back' | 'keep'; words: string; proof: string | null; until: string | null; by: string; outside: boolean; at: string }[]; mayJudge: boolean;
}
export interface ReviewRow { id: string; number: number; kind: ReviewKind; name: string; company: string; work: string; scope: string; until: string; live: boolean; free: string | null; finished: string | null; verdict: string | null; by: string; found: number }
export interface ReviewPage { points: ReviewPoint[]; reviews: ReviewRow[]; reviewed: boolean; dangers: DangerSum; weeks: { labels: string[]; found: number[]; closed: number[] } }
export interface ReviewerPage { name: string; company: string; kind: ReviewKind; scope: string; until: string; free: boolean; finished: string | null; verdict: string | null; points: ReviewPoint[]; threats: Danger[]; dangers: DangerSum | null }

export const reviewSays: Record<ReviewState, { area: Area; words: string }> = { open: { area: 'support', words: 'To repair' }, fixed: { area: 'day', words: 'Repaired, not looked at' }, closed: { area: 'money', words: 'Closed' }, kept: { area: 'setup', words: 'We live with it for now' } };
export const weightLook: Record<ReviewWeight, Area> = { serious: 'support', middle: 'store', small: 'centres' };
export const lineSays: Record<ReviewPoint['lines'][number]['kind'], string> = { fixed: 'Repaired', good: 'Looked at: it is good', back: 'Looked at: not good yet', keep: 'We live with it' };

export type PointFilter = 'open' | 'fixed' | 'kept' | 'closed' | 'all';
export const pointsShown = <P extends Pick<ReviewPoint, 'state'>>(all: P[], f: PointFilter): P[] => all.filter((p) => f === 'all' || p.state === f);
/** Repaired counts as open until somebody else has looked. */
export const seriousOpen = (all: Pick<ReviewPoint, 'state' | 'weight'>[]): number => all.filter((p) => p.weight === 'serious' && p.state !== 'closed').length;

export function reviewHead(p: Pick<ReviewPage, 'points' | 'reviewed'>): { title: string; text: string; good: boolean } {
    const n = seriousOpen(p.points);
    if (n > 0) return { title: n === 1 ? '1 serious point is open' : `${n} serious points are open`, text: `No door to real patients opens before somebody else says that ${n === 1 ? 'it is' : 'they are'} good.`, good: false };
    if (!p.reviewed) return { title: 'Nobody from outside has looked yet', text: 'Our own tests are not enough. Who builds something does not see what he did not think of.', good: false };
    return { title: 'Somebody from outside has looked', text: 'No serious point is open.', good: true };
}

export type DangerFilter = 'open' | 'untested' | 'all';
export function dangersShown(all: Danger[], f: DangerFilter, words: string): Danger[] {
    const w = words.trim().toLowerCase();
    return all.filter((d) => (f === 'all' || (f === 'open' ? d.open : !d.tested)) && (w === '' || String(d.number) === w || `${d.danger} ${d.answer} ${d.state}`.toLowerCase().includes(w)));
}
