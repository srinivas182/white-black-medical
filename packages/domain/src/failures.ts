import data from '../failures.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type FailKind = keyof typeof data.kinds;
export const failKinds = data.kinds as Record<FailKind, { title: string; text: string; questions: { key: string; words: string }[] }>;
export const failKeys = Object.keys(data.kinds) as FailKind[];
export const failRules = data.rules;

/** Minutes are written by the hospital. Null: nobody has decided how fast. */
export interface FailStep { key: string; words: string; who: string; minutes: number | null }
export interface FailPlan { id: string; kind: FailKind; steps: FailStep[]; days: number; words: string; by: string; at: string; mine: boolean; agreed: { by: string; at: string } | null }
/** missing: somebody said that it did not work. nobody: the practice ended, and nobody got to it. */
export type StepState = 'open' | 'done' | 'missing' | 'nobody';
export interface PracticeStep extends FailStep { state: StepState; after: number | null; said: string | null; by: string | null }
export interface FailTask { id: string; title: string; who: string; due: string; late: boolean; state: 'open' | 'look' | 'fine'; mayLook: boolean; note: string | null }
export interface FailPoint { key: string; words: string; said: string | null; task: FailTask | null }
export interface NightCallView { id: string; real: boolean; at: string; words: string; phone: string; by: string; taken: string | null; takenAfter: number | null; back: number | null; ended: string | null; lesson: string | null; minutes: number }
export interface PracticeView {
    id: string; kind: FailKind; places: string; lead: string; people: string[]; began: string; tick: string; start: string; on: boolean; stopped: boolean; minutes: number; words: string | null; steps: PracticeStep[]; points: FailPoint[]; call: NightCallView | null;
}
export interface PracticeRow { id: string; kind: FailKind; places: string; day: string; minutes: number; worked: number; all: number; open: number; stopped: boolean; lead: string }
export interface FailBoard {
    today: string; running: { id: string; kind: FailKind; places: string; lead: string } | null; kinds: { kind: FailKind; plan: FailPlan | null; waits: FailPlan | null; last: string | null; next: string | null; due: boolean }[]; rows: PracticeRow[]; open: number;
    call: NightCallView | null; calls: NightCallView[]; wards: { name: string; printed: string | null; drill: string | null }[] | null; numbers: number | null; team: { id: string; name: string }[]; can: { lead: boolean; paper: boolean }; chart: { labels: string[]; worked: number[]; missed: number[] };
}

export function failHead(b: Pick<FailBoard, 'running' | 'kinds' | 'open' | 'call'>): { title: string; text: string } {
    const waits = b.kinds.filter((k) => k.waits && !k.waits.mine).length;
    const none = b.kinds.filter((k) => !k.plan && !k.waits).length;
    const due = b.kinds.filter((k) => k.due);
    if (b.running) return { title: 'A practice is running', text: `${failKinds[b.running.kind].title}: ${b.running.places}. ${b.running.lead} leads it.` };
    if (waits > 0) return { title: waits === 1 ? 'A plan waits for a second person' : `${waits} plans wait for a second person`, text: 'Read it as if it happened tonight. Then say yes or no.' };
    if (none === b.kinds.length) return { title: 'What if the power goes tonight?', text: 'Write a plan with the people who work at night. Then practise it.' };
    if (b.open > 0) return { title: b.open === 1 ? 'One thing did not work' : `${b.open} things did not work`, text: 'Give each one to somebody, and look at it again.' };
    if (due.length > 0) return { title: 'It is time to practise', text: due.map((k) => failKinds[k.kind].title).join('. ') + '.' };
    if (none > 0) return { title: none === 1 ? 'One plan is missing' : `${none} plans are missing`, text: b.kinds.filter((k) => !k.plan && !k.waits).map((k) => failKinds[k.kind].title).join('. ') + '.' };
    return { title: 'Every plan was practised', text: 'Nothing is open. The next date stands below.' };
}

export const stepLook: Record<StepState, { area: Area; words: string }> = { open: { area: 'setup', words: 'Not yet' }, done: { area: 'money', words: 'Worked' }, missing: { area: 'store', words: 'Did not work' }, nobody: { area: 'day', words: 'Nobody got to it' } };
export const mins = (n: number): string => (n < 1 ? 'less than a minute' : n === 1 ? '1 minute' : `${n} minutes`);

/** What the clock says about one step. Slower than the plan is said plainly, and nobody is blamed. */
export function pace(s: PracticeStep, now: number, on: boolean): { late: boolean; words: string } {
    if (s.state === 'done' || s.state === 'missing') {
        const late = s.state === 'done' && s.minutes !== null && s.after !== null && s.after > s.minutes;
        return { late, words: `After ${mins(s.after ?? 0)}${late ? `. Your plan says ${mins(s.minutes ?? 0)}` : ''}` };
    }
    if (s.minutes === null) return { late: false, words: 'Your plan has no minutes for it' };
    const late = on && now > s.minutes;
    return { late, words: `Your plan says ${mins(s.minutes)}${late ? '. This time is over' : ''}` };
}

export const clock = (seconds: number): string => {
    const s = Math.max(0, Math.floor(seconds));
    const two = (n: number) => String(n).padStart(2, '0');
    return s >= 3600 ? `${Math.floor(s / 3600)}:${two(Math.floor(s / 60) % 60)}:${two(s % 60)}` : `${two(Math.floor(s / 60))}:${two(s % 60)}`;
};

/** How far a call to the support has come. */
export function callHead(c: NightCallView): { title: string; text: string; area: Area } {
    if (c.ended) return { title: 'It is over', text: c.lesson ?? '', area: 'money' };
    if (c.back !== null) return { title: 'You have spoken with the support', text: `${c.taken} called back after ${mins(c.back)}.`, area: 'centres' };
    if (c.taken) return { title: `${c.taken} has it`, text: `After ${mins(c.takenAfter ?? 0)}. Keep the phone ${c.phone} free.`, area: 'centres' };
    return { title: 'Somebody is being called', text: 'If nobody answers, the next person is called by itself. Go on with your paper.', area: 'store' };
}
export const canGive = (p: FailPoint): boolean => p.task === null;
