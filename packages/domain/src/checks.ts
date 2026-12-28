import data from '../checks.json' with { type: 'json' };
import type { MethodPage, MethodRow, MethodVersion } from './lab-quality';
import type { CheckListLine, Colleague, QualityTask } from './quality';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const checkRules = data;
export const againWords = data.again as Record<string, string>;
export type RiskLevel = 'high' | 'middle' | 'low';
/** Words and a photo that belong to one line of a walk or to a repair. */
export interface Mark { id: string; line: string | null; words: string; photo: boolean; /** Why the photo was taken away. Empty: it is here, or there was none. */ gone: string }
export interface Loose { round: string; list: string; name: string; place: string; line: string; text: string; at: string }
export interface ChecksShort { read: number; loose: Loose[]; risks: boolean; high: number; lookAgain: number }
export interface PoliciesPage { rows: (Omit<MethodRow, 'tests' | 'testIds'> & { roles: string[] })[]; lead: boolean; today: string; allRoles: { id: string; name: string }[]; missing: number }
export interface PolicyVersion extends MethodVersion { alone: string | null }
export interface PolicyPage extends Omit<MethodPage, 'current' | 'draft' | 'before'> { current: PolicyVersion | null; draft: PolicyVersion | null; before: PolicyVersion[]; /** Nobody else here can approve it. */ alone: boolean }
export interface RiskShort { id: string; number: number; title: string; likely: number; bad: number; size: number; first: number; level: RiskLevel; who: string; look: string; open: boolean; late: boolean }
export interface RiskRow extends RiskShort { plan: string; forId: string; mine: boolean; lines: { id: number; size: number; level: RiskLevel; words: string; by: string; at: string }[]; tasks: { id: string; title: string; who: string; due: string; done: boolean }[] }
export interface ScaleWords { likely: string[]; bad: string[] }
export interface RisksPage { rows: RiskRow[]; lead: boolean; today: string; words: ScaleWords; team: Colleague[]; numbers: { open: number; high: number; late: number; smaller: number } }
export interface FolderRepair { id: string; title: string; place: string; who: string; due: string; done: string | null; note: string; look: '' | 'wait' | 'fine' | 'back'; looked: string; alone: boolean; late: boolean; before: Mark[]; after: Mark[] }
export interface ProofFolder {
    from: string; to: string; today: string; centre: string; words: ScaleWords; numbers: { walks: number; inTime: number; good: number; seen: number; repaired: number; repairedInTime: number; must: number; has: number }; months: { labels: string[]; a: number[]; b: number[] };
    walks: { id: string; at: string; /** Kept on a phone, and sent on this later day. */ sent: string | null; list: string; place: string; by: string; good: number; seen: number; missing: string[] }[]; repairs: FolderRepair[]; policies: { id: string; name: string; number: number; until: string | null; over: boolean; readers: number; people: number }[]; risks: RiskShort[]; findings: number; more: boolean;
}
export type WalkList = CheckListLine & { lines: { key: string; text: string }[]; places: string[] };
/** All that the care app needs to walk without internet. */
export interface WalkPack { meId: string; centre: string; walks: boolean; lists: WalkList[]; tasks: QualityTask[]; policies: { id: string; name: string }[] }

export const level = (size: number): RiskLevel => (size >= data.high ? 'high' : size >= data.middle ? 'middle' : 'low');
/** Always shown with its word and its number, never as a colour alone. */
export const levelSays: Record<RiskLevel, { area: Area; words: string }> = { high: { area: 'support', words: 'High' }, middle: { area: 'day', words: 'Middle' }, low: { area: 'money', words: 'Low' } };
/** Null: nothing to count yet. Never 0% for "nobody was asked". */
export const share = (part: number, all: number): string => (all === 0 ? 'None' : `${Math.round((100 * part) / all)}%`);

/** Makes lines out of a list that somebody pastes: takes off numbers, dots and empty lines, and says how many did not fit. */
export function pasted(text: string, most: number, longest = 160): { lines: string[]; left: number } {
    const all = [...new Set(text.split(/\r?\n/).map((l) => l.replace(/^\s*(?:[-*•▪☐□✓]+|\(?\d{1,3}(?:(?:\.\d{1,3})+[.):]?|[.):])(?=\s)|\(?[a-z][.)](?=\s))\s*/i, '').replace(/\s+/g, ' ').trim()).filter((l) => l.length > 1))];
    return { lines: all.slice(0, most).map((l) => l.slice(0, longest)), left: Math.max(0, all.length - most) };
}
/** How far a walk is, and which lines still wait for an answer. */
export function walked(lines: { key: string }[], ticks: Record<string, string>): { done: number; left: string[] } {
    const left = lines.filter((l) => !ticks[l.key]).map((l) => l.key);
    return { done: lines.length - left.length, left };
}
