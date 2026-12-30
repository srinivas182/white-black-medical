import type { SpecialPatient } from './specialists';
import { awakeWords, measures, shownValues, type VitalSet } from './vitals';
import type { NextToMeasure } from './ward-ease';
import { urgencies, type Doctor, type Due, type Urgency } from './ward-round';
import book from '../wards.json' with { type: 'json' };

/** Our own choice for the lists. How often somebody is measured, and every number of a score, comes from the hospital. */
export const nurseRules = book.nurse;
export const everyWords = book.nurse.every as Record<string, string>;
export const everyList = Object.entries(everyWords).sort((a, b) => Number(a[0]) - Number(b[0]));

export interface NurseTask {
    id: string; words: string; kind: 'task' | 'measure'; due: Due; /** The hour. Null: it has none. */ at: string | null; /** Minutes until then. Below 0: over. */ left: number | null; every: number | null; by: string; planned: string;
    moved: { words: string; by: string; at: string } | null;
}
export interface ShiftTask extends NurseTask { stay: string }
export interface ChartTask extends NurseTask { /** Planned by this person. */ mine: boolean; end: { done: boolean; by: string; at: string; words: string | null } | null }
export interface Score { total: number; before: number | null; at: string; minutes: number; again: number; call: Urgency | ''; words: string; /** One value alone was enough. */ one: boolean; rule: string; /** The hospital wants a doctor. */ high: boolean; /** Somebody called after it. */ called: boolean }
export interface Care { nurse: { id: string; name: string } | null; offered: { id: string; name: string; words: string | null; by: string } | null; /** The last words of a hand over, for one day. */ told: { words: string; by: string; at: string } | null }
export interface ShiftPerson extends Care { id: string; name: string; place: string | null; ward: string; score: Score | null }
export interface ShiftBoard {
    at: string; now: string; me: string; elsewhere: number; people: ShiftPerson[]; tasks: ShiftTask[]; done: number; chart: { labels: string[]; inTime: number[]; late: number[]; none: number[] };
    team: { id: string; name: string }[]; /** The hospital has signed a score. */ rules: boolean; can: { round: boolean; scores: boolean };
}
export interface ChartSet extends VitalSet { total: number | null; rule: string | null }
export type Silent = 'off' | 'nobody' | 'ask';
export interface StayChartPage extends Care {
    /** Whom to measure next. Null: nobody, or not here. */ next?: NextToMeasure | null;
    id: string; open: boolean; patient: SpecialPatient; place: string | null; me: string; now: string; asksPregnancy: boolean;
    rule: { id: string; name: string; source: string; needs: string[]; signed: string; as: string; day: string } | null; silent: Silent | null; missing: string[]; score: Score | null; sets: ChartSet[]; tasks: ChartTask[];
    handed: { kind: 'take' | 'give' | 'leave'; by: string; to: string | null; words: string | null; at: string }[]; doctors: Doctor[]; team: { id: string; name: string }[]; can: { round: boolean; story: boolean };
}
export interface Band { to: number | null; points: number }
export type Parts = Record<string, Band[] | Record<string, number>>;
export interface ScoreStep { from: number; one: number | null; again: number; call: Urgency | ''; words: string }
export interface ScoreRule { id: string; name: string; source: string; from: number; to: number | null; pregnant: boolean; parts: Parts; steps: ScoreStep[]; replaces: string | null; by: string; byId: string; at: string; signed: { by: string; as: string; at: string } | null; used: number }
export interface ScoresPage { me: string; can: { write: boolean; sign: boolean }; rules: ScoreRule[] }

export const airWords: Record<string, string> = { room: 'Air of the room', extra: 'Extra oxygen' };
/** In this order on every page. */
export const partKeys: string[] = [...measures.filter((m) => m.key !== 'height' && m.key !== 'weight').map((m) => m.key), 'awake', 'air'];
export const partTitle = (key: string): string => key === 'awake' ? 'Awake' : key === 'air' ? 'Air or oxygen' : measures.find((m) => m.key === key)?.title ?? key;
export const wordsOf = (key: string): Record<string, string> | null => key === 'awake' ? awakeWords : key === 'air' ? airWords : null;
export const inOrder = (keys: string[]): string[] => [...keys].sort((a, b) => partKeys.indexOf(a) - partKeys.indexOf(b));

export type When = 'late' | 'now' | 'next' | 'none';
/** Late is only what is well over its hour. What is due about now stands under Now. */
export function whenOf(t: Pick<NurseTask, 'left' | 'due'>): When {
    if (t.left === null) return t.due === 'now' ? 'now' : 'none';
    return t.left < -nurseRules.graceMinutes ? 'late' : t.left <= nurseRules.soonMinutes ? 'now' : 'next';
}
export const whenWords: Record<When, { title: string; note: string; empty: string }> = {
    late: { title: 'Late', note: `More than ${nurseRules.graceMinutes} minutes over the hour`, empty: 'Nothing is late.' }, now: { title: 'Now', note: 'Within the next hour', empty: 'Nothing for the next hour.' },
    next: { title: 'Later', note: 'In the order of the hour', empty: 'Nothing is planned.' }, none: { title: 'Without an hour', note: 'Some time today, or during the stay', empty: 'Nothing.' },
};

/** 135 is "2 h 15 min". */
export function minutesWords(minutes: number): string {
    const m = Math.abs(minutes);
    const [d, h, r] = [Math.floor(m / 1440), Math.floor((m % 1440) / 60), m % 60];
    return d > 0 ? `${d} ${d === 1 ? 'day' : 'days'}${h ? ` ${h} h` : ''}` : h > 0 ? `${h} h${r ? ` ${r} min` : ''}` : `${r} min`;
}
export const clockWords = (t: Pick<NurseTask, 'left'>): string => t.left === null ? '' : t.left === 0 ? 'now' : t.left < 0 ? `${minutesWords(t.left)} ago` : `in ${minutesWords(t.left)}`;

export interface ScoreSign { area: 'store' | 'day' | 'money'; words: string }
/** The colour follows from what the hospital wants to be done, never from a number of ours. */
export function scoreSign(s: Pick<Score, 'call' | 'total' | 'before'>): ScoreSign {
    const way = s.before === null ? '' : s.total > s.before ? `, was ${s.before}, goes up` : s.total < s.before ? `, was ${s.before}, goes down` : ', as before';
    return { area: s.call === 'now' || s.call === 'soon' ? 'store' : s.call === 'today' ? 'day' : 'money', words: `Score ${s.total}${way}` };
}
/** Somebody still has to call a doctor. */
export const wantsDoctor = (s: Score | null): boolean => s !== null && s.high && !s.called;

export function shiftHead(b: Pick<ShiftBoard, 'people' | 'tasks' | 'me'>): { title: string; text: string } {
    const call = b.people.filter((p) => wantsDoctor(p.score));
    const late = b.tasks.filter((t) => whenOf(t) === 'late').length;
    const alone = b.people.filter((p) => p.nurse === null).length;
    const rest = [late > 0 && `${late} ${late === 1 ? 'task is' : 'tasks are'} late.`, alone > 0 && `${alone} ${alone === 1 ? 'person has' : 'people have'} nobody who looks after them.`].filter(Boolean).join(' ') || 'Everybody has a name beside them.';
    if (call.length > 0) return { title: call.length === 1 ? `Call a doctor for ${call[0]!.name}` : `${call.length} people need a doctor`, text: rest };
    if (late > 0) return { title: late === 1 ? 'One task is late' : `${late} tasks are late`, text: alone > 0 ? rest.slice(rest.indexOf('.') + 2) : 'Take the oldest one first.' };
    if (b.people.length === 0) return { title: 'Nobody has a bed now', text: 'Whoever gets a bed stands here at once.' };
    return { title: 'Nothing is late', text: rest };
}

export const silentWords: Record<Silent, { title: string; text: string }> = {
    off: { title: 'No warning score', text: 'Your hospital has not signed one yet. Judge each value yourself.' },
    nobody: { title: 'No warning score for this person', text: 'Your hospital has written none for this age, or for pregnancy. Judge each value yourself.' },
    ask: { title: 'No warning score yet', text: 'Ask if she is pregnant, and measure again.' },
};

/** Fills in the call, so nobody types values again. The nurse reads and changes it. */
export function callWords(s: Score, set: Pick<VitalSet, 'values'> | undefined): { what: string; now: string; urgency: Urgency | '' } {
    return {
        what: `The score is ${s.total}${s.before === null ? '' : `, before it was ${s.before}`}. ${s.words}`.slice(0, 500), urgency: s.call,
        now: set ? shownValues(set.values).map((v) => `${v.title.replace('?', '')}: ${v.text}`).join(', ').slice(0, 500) : '',
    };
}

/** One part of a rule in words, so two people can compare it with the source. */
export function bandWords(key: string, part: Band[] | Record<string, number>): { text: string; points: number }[] {
    if (!Array.isArray(part)) return Object.entries(wordsOf(key) ?? {}).map(([k, text]) => ({ text, points: part[k] ?? 0 }));
    const step = measures.find((m) => m.key === key)?.decimals ? 0.1 : 1;
    const say = (n: number) => String(+n.toFixed(1)).replace('.', ',');
    return part.map((b, i) => {
        const from = i === 0 ? null : part[i - 1]!.to! + step;
        return { text: from === null ? `up to ${say(b.to!)}` : b.to === null ? `${say(from)} and more` : from >= b.to ? say(b.to) : `${say(from)} to ${say(b.to)}`, points: b.points };
    });
}
export const agesWords = (r: Pick<ScoreRule, 'from' | 'to' | 'pregnant'>): string => `${r.to === null ? `${r.from} years and older` : `${r.from} to ${r.to} years`}${r.pregnant ? ', only in pregnancy' : ', not in pregnancy'}`;
export const stepWords = (s: ScoreStep): string => [`From ${s.from}${s.one === null ? '' :  ` or ${s.one} for one value alone`}`, everyWords[String(s.again)]!.toLowerCase(), s.call ? `call a doctor: ${urgencies[s.call].title.toLowerCase()}` : 'no call'].join(', ');

/** The local time of the hospital, some minutes later. It is plain text, so the clock of the phone does not matter. */
export const laterBy = (now: string, minutes: number): string => new Date(Date.parse(`${now}:00Z`) + minutes * 60_000).toISOString().slice(0, 16);

/** Whoever needs a doctor first, then what a colleague offers, then whoever has nobody. */
export const shiftOrder = (people: ShiftPerson[], me: string): ShiftPerson[] => { const n = (p: ShiftPerson) => wantsDoctor(p.score) ? 0 : p.offered?.id === me ? 1 : p.nurse === null ? 2 : 3; return [...people].sort((a, z) => n(a) - n(z)); };
/** A score stands there, but the newest measurement had a hole. Nobody may take the old sum for the new one. */
export const olderScore = (s: Score | null, sets: ChartSet[]): boolean => { const last = sets.find((x) => !x.old && !x.gone); return s !== null && last !== undefined && last.total === null; };
