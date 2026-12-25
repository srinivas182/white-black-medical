import data from '../way.json' with { type: 'json' };

export type Part = 'before' | 'with' | 'after';
export type Who = 'desk' | 'care' | 'doctor' | 'any';
export type PhotoOf = 'none' | 'thing' | 'person';
export type SignsAs = 'patient' | 'parent' | 'carer';
/** One step as the centre has set it. "key": one of the ready steps. */
export interface WayStep { id: string; key: string | null; title: string; note: string; part: Part; who: Who; must: boolean; sign: boolean; minutes: number | null; place: boolean; photo: PhotoOf }
export interface ReadyStep { key: string; title: string; note: string; parts: Part[]; who: Who; locked?: boolean; follows?: string[]; why?: string; answers?: Record<string, string>; words?: string; /** Always needs these words, and they are signed too. */ asks?: string; proof?: string; sign?: string; money?: boolean }

export const wayRules = data.rules;
export const parts = data.parts as { key: Part; title: string; note: string; area: 'day' | 'centres' | 'money' }[];
export const whoList = data.who as { key: Who; title: string }[];
export const whoTitle = (key: Who): string => whoList.find((w) => w.key === key)?.title ?? key;
export const readySteps = data.steps as unknown as ReadyStep[];
export const ready = (key: string | null): ReadyStep | undefined => readySteps.find((s) => s.key === key);
export const isLocked = (key: string | null): boolean => ready(key)?.locked === true;
export const signers: { key: SignsAs; title: string }[] = [{ key: 'patient', title: 'The patient' }, { key: 'parent', title: 'A parent or guardian' }, { key: 'carer', title: 'Somebody who may decide' }];
const order: Part[] = ['before', 'with', 'after'];

/** A ready step as it is before the centre changes anything. */
export function fromReady(key: string, part: Part, change: Partial<WayStep> = {}): WayStep {
    const r = ready(key)!;
    return { id: key, key, title: r.title, note: r.note, part, who: r.who, must: true, sign: r.sign === 'patient', minutes: null, place: false, photo: 'none', ...change };
}
export const ownStep = (id: string, part: Part, change: Partial<WayStep> = {}): WayStep => ({ id, key: null, title: '', note: '', part, who: 'any', must: true, sign: false, minutes: null, place: false, photo: 'none', ...change });

export const templates = (data.templates as unknown as { key: string; title: string; note: string; steps: [string, Part, Record<string, unknown>?][] }[]).map((t) => ({
    key: t.key, title: t.title, note: t.note,
    steps: t.steps.map(([key, part, more = {}], i) => {
        const change = { ...more, ...(more.sign === undefined ? {} : { sign: true }) } as Partial<WayStep>;
        return key === 'own' ? ownStep(`own-${i}`, part, change) : fromReady(key, part, change);
    }),
}));

export const inOrder = (steps: WayStep[]): WayStep[] => order.flatMap((p) => steps.filter((s) => s.part === p));

/** What is wrong with this list, in simple words. Null: nothing. The server asks the same again. */
export function whatIsWrong(steps: WayStep[]): string | null {
    const list = inOrder(steps);
    const at = (key: string) => list.findIndex((s) => s.id === key);
    if (list.length > wayRules.mostSteps) return `A way can have ${wayRules.mostSteps} steps. More than that nobody follows.`;
    if (list.some((s) => s.title.trim() === '')) return 'Give each own step a name.';
    for (const s of list) {
        const r = ready(s.key);
        if (r && !r.parts.includes(s.part)) return `"${s.title}" cannot stand there.`;
        if (s.minutes !== null && !(s.minutes >= wayRules.leastMinutes && s.minutes <= wayRules.mostMinutes)) return `The time for "${s.title}" is between ${wayRules.leastMinutes} and ${wayRules.mostMinutes} minutes.`;
    }
    for (const r of readySteps.filter((x) => x.locked)) {
        if (at(r.key) < 0) return `"${r.title}" has to stay. ${r.why}`;
        const late = r.follows?.find((f) => at(f) > at(r.key));
        if (late) return `"${r.title}" comes after "${ready(late)!.title}".`;
    }
    return list.slice(0, at('identity')).some((s) => s.key !== null) ? '"Who is it?" comes before all other ready steps.' : null;
}

/** One place up or down. At the edge of a part it goes into the next part. Words: why it cannot go there. */
export function moved(steps: WayStep[], id: string, by: -1 | 1): WayStep[] | string {
    const list = inOrder(steps);
    const at = list.findIndex((s) => s.id === id);
    const step = list[at];
    if (!step) return 'This step is not in the list.';
    const other = list[at + by];
    let next: WayStep[];
    if (other?.part === step.part) {
        next = [...list];
        [next[at], next[at + by]] = [other, step];
    } else {
        const part = order[order.indexOf(step.part) + by];
        if (!part) return by < 0 ? 'It is the first one already.' : 'It is the last one already.';
        next = list.map((s) => (s.id === id ? { ...s, part } : s));
    }
    const wrong = whatIsWrong(next);
    // Something that was wrong before does not stop a move.
    return wrong && wrong !== whatIsWrong(list) ? wrong : inOrder(next);
}

// What website and care app read of one visit

export interface WayMark { by: string; at: string; answer: string | null; words: string | null; mayBack: boolean; signature: { name: string; as: SignsAs; text: string; lines: [number, number][][] } | null; photo: string | null; witness: string | null; spot: boolean }
export interface WayLine extends WayStep { state: 'open' | 'done' | 'skipped'; locked: boolean; /** Done by itself. */ proof: string | null; answers: Record<string, string>; /** With this answer, words are needed. */ wordsFor: string | null; /** What has to be written down before somebody signs. */ asks: string | null; whoTitle: string; mine: boolean; maySkip: boolean; mark: WayMark | null }
export interface VisitWay {
    name: string; number: number; patient: string; patientId: string; /** Booked online, nobody has seen a card. */ unchecked: boolean; state: string; here: boolean; urgent: boolean; child: boolean; maySign: boolean;
    next: string | null; minutes: number; finished: boolean; place: boolean; goes: 'inside' | 'done' | null; /** What has to be done before the visit goes on. */ waits: string | null; steps: WayLine[];
}
export interface BoardRow { visit: string; patient: string; service: string; person: string; state: 'arrived' | 'inside' | 'done'; next: string; part: Part; who: string; mine: boolean; minutes: number; limit: number | null; late: boolean; urgent: boolean; done: number; of: number; today: boolean }
export interface WayShort { next: string | null; who: string | null; done: number; of: number }

export const signaturePaper = { width: 600, height: 200 };
export const enoughSigned = (lines: [number, number][][]): boolean => lines.reduce((n, l) => n + l.length, 0) >= 8;
/** A step that somebody can finish with one tap. */
export const oneTap = (s: WayStep & { answers: Record<string, string> }): boolean => !s.sign && !s.place && s.photo === 'none' && Object.keys(s.answers).length === 0;
/** "1 h 5 min" */
export const waited = (minutes: number): string => (minutes < 60 ? `${minutes} min` : minutes < 1440 ? `${Math.floor(minutes / 60)} h ${minutes % 60} min` : `${Math.floor(minutes / 1440)} d`);
