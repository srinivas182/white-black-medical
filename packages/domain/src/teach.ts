import book from '../teach.json' with { type: 'json' };
import type { NeedKey } from './result-watch.ts';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export interface LessonStep { key: string; version: number; title: string; minutes: number; needs: string; film: string | null; where: string; words: string[]; question: string; answers: string[]; right: number; why: string }
export interface Course { key: string; title: string; who: string; can: string; area: Area; steps: LessonStep[] }
export interface Article { key: string; title: string; can: string; needs: string; where: string; words: string; steps: string[] }
export const courses = book.courses as Course[];
export const articles = book.articles as Article[];

export type StepState = { day: string; /** It changed since then. */ old: boolean } | null;
export interface TeachPage {
    /** Course, and the steps that are open here. */ courses: Record<string, string[]>; steps: Record<string, StepState>; articles: string[]; manages: boolean; practising: boolean;
    team: { name: string; courses: Record<string, boolean> }[];
    champion: { name: string; since: string | null; me: boolean } | null; asked: { name: string; me: boolean } | null; colleagues: { id: string; name: string }[]; news: ChampionNews[];
}
export interface ChampionNews { id: number; title: string; words: string; day: string; by?: string }
/** On My day. */
export interface TeachCard { left: number; minutes: number; asked: boolean }

export interface MyStep extends LessonStep { id: string; course: string; state: StepState; /** Still to do, or changed. */ open: boolean }
export interface MyCourse extends Course { mine: MyStep[]; done: number }
export function myCourses(p: TeachPage): MyCourse[] {
    return courses.filter((c) => p.courses[c.key]).map((c) => {
        const mine = c.steps.filter((s) => p.courses[c.key]!.includes(s.key)).map((s) => { const id = `${c.key}.${s.key}`; const state = p.steps[id] ?? null; return { ...s, id, course: c.title, state, open: state === null || state.old }; });
        return { ...c, mine, done: mine.filter((s) => !s.open).length };
    });
}
/** The next step: a course that has begun goes on before a new one begins. */
export function nextStep(mine: MyCourse[]): MyStep | null {
    const open = mine.filter((c) => c.done < c.mine.length);
    return (open.find((c) => c.done > 0) ?? open[0])?.mine.find((s) => s.open) ?? null;
}
export const minutesOf = (n: number): string => `${n} ${n === 1 ? 'minute' : 'minutes'}`;

/** "Tap **Read**." becomes parts, so that a button looks like one. */
export const parts = (words: string): { text: string; button: boolean }[] => words.split('**').map((text, i) => ({ text, button: i % 2 === 1 })).filter((p) => p.text !== '');

/* ---------- HQ ---------- */
export type Reach = 'all' | 'some' | 'none' | 'nobody';
export interface TeachReportPage {
    counted: string | null; numbers: { centres: number; trained: number; begun: number; champions: number; withChampion: number };
    courses: { key: string; centres: number; all: number | null }[]; leastCentres: number;
    calls: { id: string; name: string; reach: Reach; needs: NeedKey[]; champion: string | null }[]; callsMore: number;
    answers: { key: string; votes: number | null; yes: number | null }[]; enoughVotes: number; leastPeople: number; leastPlaces: number; wishes: { name: string; value: number }[];
    champions: { centre: string; name: string; since: string }[]; news: ChampionNews[];
}
export const reachWords: Record<Reach, { area: Area; title: string; todo: string }> = {
    none: { area: 'support', title: 'Nobody has learned it', todo: 'Plan a training about orders, samples and results. Set it up together on that day.' },
    some: { area: 'day', title: 'They have begun', todo: 'Call, and ask who still needs the lessons. Then set up what is missing.' },
    nobody: { area: 'control', title: 'No lessons there yet', todo: 'Give them the lessons under Updates, and call to set up what is missing.' },
    all: { area: 'money', title: 'Everybody has learned it', todo: 'Training does not help here. Set up what is missing with them.' },
};
export function teachHead(p: TeachReportPage): { title: string; text: string } {
    if (p.counted === null) return { title: 'Nothing was counted yet', text: 'It counts each night, in every centre that has the lessons.' };
    const first = p.calls.filter((c) => c.reach === 'none').length;
    if (first) return { title: `Call ${first} ${first === 1 ? 'centre' : 'centres'} first`, text: 'Something is missing there, and nobody has learned how it works.' };
    const bad = p.answers.find((a) => a.yes !== null && a.yes < 50);
    if (bad) return { title: 'One of our answers does not help', text: `Fewer than half say yes to: ${articles.find((a) => a.key === bad.key)?.title ?? bad.key}.` };
    if (p.calls.length) return { title: `${p.calls.length} ${p.calls.length === 1 ? 'centre needs' : 'centres need'} a call`, text: 'Something is still missing there.' };
    return { title: 'Nothing is urgent', text: `${p.numbers.trained} of ${p.numbers.centres} centres know how it works.` };
}
