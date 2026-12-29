import type { Due, Urgency } from './ward-round';
import book from '../wards.json' with { type: 'json' };

const rules = book.paper;
export type GapWhy = keyof typeof rules.why;
export type LateKind = keyof typeof rules.kinds;
export type DrillStep = keyof typeof rules.steps;
export const gapWhys = rules.why;
export const lateKinds = rules.kinds;
export const drillSteps = rules.steps;
export const paperRules = { keptHours: rules.keptHours, oldestDays: rules.oldestDays, lines: rules.lines };

export interface Allergy { words: string; from: 'home' | 'visit' | 'script'; day: string }
export const allergyFrom: Record<Allergy['from'], string> = { home: 'form from home', visit: 'form before a visit', script: 'prescription' };
export interface SheetRow {
    id: string; bed: string; name: string; born: string; file: number; /** 1: came today. */ day: number; allergies: Allergy[]; /** Null: nobody asked for it on this paper. */ why: string | null; ready: boolean; likely: string | null;
    tasks: { words: string; due: Due; /** The hour. */ at?: string | null }[]; calls: { doctor: string; urgency: Urgency; at: string; coming: boolean }[];
}
export interface Sheet { id: string; name: string; at: string; /** The clock of the hospital. */ shown: string; free: string[]; rows: SheetRow[] }
export interface CardNumber { id: string; title: string; phone: string }
export interface WardPack { v: 1; person: { id: string; name: string }; centre: { name: string }; now: string; until: string; zone: string; wards: Sheet[]; numbers: CardNumber[] }
export interface WardPrinted { key: string; ward: string; people: number; at: string }

export interface PaperWard { id: string; name: string; people: number; printed: { at: string; by: string; kept: boolean } | null; drill: string | null; next: string | null; due: boolean }
export interface GapRow { id: string; ward: string; from: string; until: string; why: GapWhy; by: string; all: number; left: number; checked: { by: string; at: string } | null }
export interface DrillRow { id: string; ward: string; day: string; people: string[]; steps: DrillStep[]; minutes: number | null; words: string; by: string }
export interface PaperBoard {
    today: string; now: string; wards: PaperWard[]; numbers: CardNumber[]; gaps: GapRow[]; drills: DrillRow[]; rule: { days: number; words: string; by: string; at: string } | null;
    chart: { labels: string[]; hours: number[]; times: number[] }; team: { id: string; name: string }[]; can: { set: boolean; setup: boolean };
}
export interface LateLine { id: string; kind: LateKind; task: string | null; words: string | null; at: string; by: string; typed: { by: string; at: string }; wrong: { why: string; by: string } | null }
export interface GapPerson { id: string; name: string; born: string; bed: string | null; mark: { kind: 'in' | 'none'; by: string; at: string } | null; tasks: { id: string; words: string; at: string }[]; lines: LateLine[] }
export interface GapPage {
    id: string; ward: string; from: string; until: string; why: GapWhy; words: string | null; by: string; at: string; checked: { by: string; at: string; lesson: string | null } | null;
    /** This person typed a part of it, so somebody else compares. */ mine: boolean; me: string; team: { id: string; name: string }[]; people: GapPerson[];
}

/** How old a list is, in words. A list that is old looks the same as a fresh one, so it has to say it. */
export function listAge(at: string, now: number): { words: string; old: boolean } {
    const m = Math.max(0, Math.floor((now - Date.parse(at)) / 60_000));
    const words = m < 1 ? 'made just now' : m < 60 ? `${m} ${m === 1 ? 'minute' : 'minutes'} old` : `${Math.floor(m / 60)} h ${m % 60} min old`;
    return { words, old: m >= 60 };
}

export function gapHead(g: Pick<GapPage, 'people' | 'checked' | 'mine'>): { title: string; text: string; area: 'money' | 'day' | 'control' | 'centres' } {
    const left = g.people.filter((p) => !p.mark).length;
    if (g.checked) return { title: 'Everything is in', text: `${g.checked.by} compared it with the papers.`, area: 'money' };
    if (!g.people.length) return { title: 'Nobody lay on this ward', text: 'In this time no patient had a bed here.', area: 'control' };
    if (left) return { title: left === 1 ? 'One patient is missing' : `${left} patients are missing`, text: 'Take one paper after the other, and type in what stands there.', area: 'day' };
    return { title: 'Now a second person compares', text: g.mine ? 'You typed a part of it. Give the papers to a colleague.' : 'Take the papers, and look if everything stands here.', area: 'centres' };
}

/** What a page of the hospital shows first. */
export function paperHead(b: Pick<PaperBoard, 'gaps' | 'wards' | 'rule'>): { title: string; text: string } {
    const open = b.gaps.filter((g) => !g.checked);
    const missing = open.reduce((n, g) => n + g.left, 0);
    if (missing) return { title: missing === 1 ? 'The paper of one patient is not typed in' : `The papers of ${missing} patients are not typed in`, text: 'Until then the program does not know what was done.' };
    if (open.length) return { title: open.length === 1 ? 'One time waits for a second look' : `${open.length} times wait for a second look`, text: 'Somebody who did not type compares the papers with the program.' };
    const due = b.wards.filter((w) => w.due);
    if (due.length) return { title: due.length === 1 ? `${due[0]!.name} has to practise` : `${due.length} wards have to practise`, text: 'What nobody has tried does not work at night.' };
    return { title: 'Ready when the network goes', text: b.rule ? 'A fresh list, numbers on the wall, and people who have done it before.' : 'Decide how often the wards practise. Then the page shows who is next.' };
}
/** In print, text of a hospital goes into a style sheet. Nothing in it may end the text. */
export const cssText = (s: string): string => `"${s.replace(/["\\<>\n\r]/g, ' ')}"`;
