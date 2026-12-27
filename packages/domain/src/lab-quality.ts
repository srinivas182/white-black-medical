import data from '../lab-quality.json' with { type: 'json' };
import type { CauseKey } from './quality';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const labQualityRules = data;
export type FixKind = 'correction' | 'late' | 'machine' | 'sample' | 'other';
export type FixStep = 'open' | 'doing' | 'proof' | 'closed';
export interface FixRow { id: string; number: number; kind: FixKind; title: string; for: string; due: string; days: number; step: FixStep; cause: string; causeKey: CauseKey | null; made: string }
export interface FixMark { id: string; number: number; step: FixStep }
export interface Count { value: number; of: number }
export interface FixPage extends FixRow {
    about: string; why: string; what: string; proof: string; doneBy: string; closedBy: string; doneAt: string | null; closedAt: string | null; forId: string;
    /** The same count before and after. Null: nothing to count. */ numbers: { what: FixKind; before: Count; after: (Count & { days: number }) | null } | null;
    lines: { id: number; words: string; by: string; at: string }[]; may: { plan: boolean; done: boolean; judge: boolean; hand: boolean }; team: { id: string; name: string }[]; today: string; keep: boolean;
}
export interface CorrectionRow { id: string; workId: string; test: string; code: string; reason: string; version: number; at: string; /** Still the newest one. */ last: boolean; /** Null: the care team has not read it. */ read: string | null; fix: FixMark | null }
export interface FailedCheck { id: string; name: string; closed: boolean; words: string; values: string; at: string; fix: FixMark | null }
export interface RefusedTube { id: string; code: string; tests: string; why: string; at: string; fix: FixMark | null }
export interface TestTimes { id?: string; name: string; target: number | null; many: number; percent: number | null; middle: number; slow: number }
export interface LabQualityBoard {
    numbers: { percent: number | null; before: number | null; many: number; late: number; corrections: number; fixes: number; unread: number; ending: number };
    late: { id: string; test: string; testId: string; code: string; urgent: boolean; state: 'todo' | 'typed'; by: string; minutes: number }[];
    weeks: { labels: string[]; percent: number[]; many: number[] }; hours: Slot[]; weekdays: Slot[]; tests: (TestTimes & { id: string })[]; noTarget: string[];
    corrections: CorrectionRow[]; machines: FailedCheck[]; samples: RefusedTube[]; causes: { name: string; value: number }[]; fixes: FixRow[]; team: { id: string; name: string }[]; today: string; me: string;
}
export interface Slot { at: number; minutes: number; many: number; percent: number }
export interface MethodRow { id: string; name: string; tests: string[]; testIds: string[]; /** Null: nobody has approved one yet. */ number: number | null; until: string | null; days: number | null; draft: boolean; read: boolean; mustRead: boolean; readers: number; people: number }
export interface MethodsPage { rows: MethodRow[]; tests: { id: string; name: string }[]; without: string[]; keep: boolean; today: string }
export interface MethodVersion { id: string; /** Changes with every word. */ print: string; number: number; words: string; changed: string; /** In kB. */ pdf: number | null; state: 'draft' | 'current' | 'old'; by: string; mine: boolean; approved: { by: string; at: string } | null; until: string | null }
export interface MethodPage {
    id: string; name: string; active: boolean; testIds: string[]; tests: string[]; current: MethodVersion | null; draft: MethodVersion | null; before: MethodVersion[]; read: string | null; mustRead: boolean;
    people: { id: string; name: string; at: string | null }[] | null; allTests: { id: string; name: string }[]; keep: boolean; today: string;
}
export interface LabPaper {
    from: string; to: string; tests: TestTimes[]; corrections: CorrectionRow[]; machines: FailedCheck[]; samples: RefusedTube[]; checks: number;
    fixes: (FixRow & { about: string; why: string; what: string; proof: string; closedBy: string; closedAt: string | null })[];
    methods: { name: string; tests: string[]; number: number | null; until: string | null; over: boolean; by: string; at: string | null; readers: number; people: number }[];
}

export const kindWords: Record<FixKind, string> = { correction: 'A corrected result', late: 'A test that is late', machine: 'A machine', sample: 'A refused tube', other: 'Something else' };
/** Where a repair stands. The number is for the steps on its page. */
export const stepWords: Record<FixStep, { area: Area; words: string; at: number }> = { open: { area: 'store', words: 'Find out why', at: 0 }, doing: { area: 'day', words: 'Repair it', at: 1 }, proof: { area: 'centres', words: 'Look at the proof', at: 2 }, closed: { area: 'money', words: 'Closed', at: 3 } };
export const stepNames = ['Why', 'Repair', 'Proof', 'Closed'];
export const countWords: Record<FixKind, [string, string]> = { correction: ['corrected', 'results'], late: ['late', 'results'], machine: ['failed', 'checks'], sample: ['refused', 'tubes'], other: ['', ''] };
/** What the program can say about it. Few cases prove nothing, and it says so. */
export function compare(n: NonNullable<FixPage['numbers']>): string {
    const [bad, all] = countWords[n.what];
    const say = (c: Count) => `${c.value} of ${c.of} ${all} ${bad}`;
    if (!n.after) return `In the 30 days before: ${say(n.before)}.`;
    if (n.after.of === 0) return `In the 30 days before: ${say(n.before)}. Since it is done nothing has come in, so there is nothing to compare yet.`;
    const enough = n.after.of >= 20 && n.after.days >= 14;
    return `In the 30 days before: ${say(n.before)}. Since it is done, ${n.after.days} ${n.after.days === 1 ? 'day' : 'days'}: ${say(n.after)}.${enough ? '' : ' That is still too few to be sure.'}`;
}
export const weekday = (n: number): string => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][n - 1] ?? '';
/** What is wrong with a method, most important first. Null: nothing. */
export function methodSays(m: Pick<MethodRow, 'number' | 'days' | 'mustRead' | 'read' | 'readers' | 'people' | 'draft'>, keep: boolean): { area: Area; words: string } {
    if (m.number === null) return { area: 'store', words: 'Nobody has approved it' };
    if (m.days !== null && m.days < 0) return { area: 'support', words: 'Its last day has passed' };
    if (m.mustRead && !m.read) return { area: 'day', words: 'Read it' };
    if (keep && m.draft) return { area: 'centres', words: 'A new version waits' };
    if (m.days !== null && m.days <= data.soonDays) return { area: 'day', words: `Ends in ${m.days} ${m.days === 1 ? 'day' : 'days'}` };
    if (keep && m.readers < m.people) return { area: 'day', words: `${m.people - m.readers} have not read it` };
    return { area: 'money', words: 'In order' };
}
