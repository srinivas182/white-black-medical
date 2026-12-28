import data from '../lab-trial.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const labTrialRules = data;
export type PairReason = keyof typeof data.reasons;
export type PairState = 'ours' | 'theirs' | 'same' | 'round' | 'within' | 'differs';
export type TestState = 'running' | 'ready' | 'doctor' | 'signed' | 'changed';
export type Missing = 'days' | 'open' | 'many';
export type LimitKind = 'same' | 'plain' | 'share';
export const pairReasons = data.reasons as Record<PairReason, { title: string; breaks: boolean; for: string[] }>;

export interface LabTrialHead { id: string; system: string; from: string; to: string; least: number; by: string; days: number; /** 0: it has not begun. */ day: number; over: boolean; ended: { at: string; by: string } | null; stopped: { at: string; by: string; why: string } | null }
export interface TrialLimit { part: string; name: string; unit: string; kind: LimitKind; amount: string; source: string; by: string }
export interface TrialSign { kind: 'quality' | 'doctor'; name: string; at: string; many: number; words: string; again: boolean; /** The test is still as it was. */ counts: boolean }
export interface TrialTestShort {
    id: string; name: string; same: number; round: number; within: number; differs: number; ours: number; theirs: number; open: number; care: number; /** Stand in both systems. */ both: number; percent: number | null;
    /** Count for a signature. */ many: number; missing: Missing[]; pathologist: boolean; state: TestState; /** Signed once, and changed since. */ gone: boolean;
}
export interface TrialTest extends TrialTestShort { print: string; parts: { key: string; name: string }[]; limits: TrialLimit[]; signs: TrialSign[] }
export interface PairValue { key: string; name: string; unit: string; ours: string; theirs: string; theirUnit: string; flag: string; off: 'same' | 'round' | 'within' | 'differs' | 'unit' | 'missing' | '' }
export interface PairPart { key: string; name: string; unit: string; kind: string; words: string[] }
export interface PairRow {
    id: string; test: string; testId: string; code: string; state: PairState; /** Could change what is done for the patient. */ care: boolean; open: boolean; day: string; seen: string; workId: string | null;
    /** Empty as long as ours waits for the other side. */ values: PairValue[]; parts: PairPart[]; way: string; typedBy: string; mine: boolean; answer: { reason: PairReason; words: string; by: string; at: string } | null;
}
export interface TrialDay { day: string; same: number; differs: number; one: number }
export interface LabTrialPage {
    trial: LabTrialHead | null; today: string; /** May this person see values? */ values: boolean; tests: TrialTest[]; rows: PairRow[]; most: number; days: TrialDay[]; choice: { id: string; name: string }[];
    may: { keep: boolean; work: boolean; answer: boolean; sign: boolean; doctor: boolean; joint: boolean };
}
export interface NameAsk { key: string; kind: 'test' | 'word'; said: string; example: string; options: string[] }
export interface LabTrialPaperPage {
    trial: LabTrialHead; tests: TrialTest[]; days: TrialDay[]; answers: { id: number; code: string; test: string; state: PairState; care: boolean; reason: PairReason; words: string; by: string; at: string }[];
    limits: { id: number; test: string; part: string; kind: LimitKind; amount: string; source: string; by: string; at: string }[];
}
export interface SwitchingPage {
    labOn: boolean; lab: { trial: LabTrialHead; tests: TrialTestShort[]; days: TrialDay[] } | null;
    claims: { numbers: { many: number; done: number; same: number; open: number }; schemes: { name: string; many: number; inRow: number; enough: boolean }[]; aim: number; days: number; money: { fits: boolean; items: number }; gone: number } | null;
}

export const pairSays: Record<PairState, { area: Area; words: string }> = {
    differs: { area: 'support', words: 'Different' }, theirs: { area: 'store', words: 'Only in the other system' }, ours: { area: 'day', words: 'Only in ours' },
    within: { area: 'centres', words: 'Close enough' }, round: { area: 'money', words: 'Same, fewer digits' }, same: { area: 'money', words: 'The same' },
};
export const testSays: Record<TestState, { area: Area; words: string }> = {
    changed: { area: 'support', words: 'Changed. Sign again' }, doctor: { area: 'day', words: 'A pathologist signs' }, ready: { area: 'day', words: 'Can be signed' }, running: { area: 'centres', words: 'The other system leads' }, signed: { area: 'money', words: 'Signed. Ours leads' },
};
export const offWords: Record<Exclude<PairValue['off'], ''>, string> = { same: 'The same', round: 'Fewer digits', within: 'Allowed by your laboratory', differs: 'Different', unit: 'Another unit. We do not convert', missing: 'Not in the other system' };
export const reasonsFor = (state: PairState): [PairReason, string][] => (Object.entries(pairReasons) as [PairReason, { title: string; for: string[] }][]).filter(([, r]) => r.for.includes(state === 'ours' || state === 'theirs' ? state : 'differs')).map(([k, r]) => [k, r.title]);

/** How far apart, as a person would say it. Empty: it cannot be counted. */
export function apart(v: Pick<PairValue, 'ours' | 'theirs' | 'off'>): string {
    if (v.off === 'unit' || v.off === 'missing' || !/^-?\d+(\.\d+)?$/.test(v.ours) || !/^-?\d+(\.\d+)?$/.test(v.theirs)) return '';
    const digits = Math.max(...[v.ours, v.theirs].map((x) => x.split('.')[1]?.length ?? 0));
    const by = Number(v.ours) - Number(v.theirs);
    return by === 0 ? '' : `${Math.abs(by).toFixed(digits)} ${by > 0 ? 'more' : 'less'} here`;
}
export function limitWords(l: Pick<TrialLimit, 'kind' | 'amount'> & { unit?: string }): string {
    return l.kind === 'same' || l.amount === '' ? 'Exactly the same' : l.kind === 'share' ? `Up to ${l.amount}% apart` : `Up to ${l.amount}${l.unit ? ` ${l.unit}` : ''} apart`;
}
export function missingWords(t: Pick<TrialTestShort, 'missing' | 'open' | 'many'>, h: Pick<LabTrialHead, 'least' | 'days' | 'day'>): string[] {
    const says: Record<Missing, string> = { days: h.day === 0 ? 'It has not begun' : `Day ${h.day} of ${h.days}`, open: t.open === 1 ? '1 result is not settled' : `${t.open} results are not settled`, many: `${t.many} of ${h.least} results compared` };
    return t.missing.map((m) => says[m]);
}

export type Verdict = 'none' | 'keep' | 'nearly' | 'go' | 'done';
/** May the old laboratory system be switched off? Only signatures decide, never a percentage. */
export function labVerdict(l: SwitchingPage['lab']): Verdict {
    if (!l || l.trial.stopped) return 'none';
    if (l.trial.ended) return 'done';
    if (l.tests.length > 0 && l.tests.every((t) => t.state === 'signed')) return 'go';
    return l.tests.every((t) => t.missing.length === 0) ? 'nearly' : 'keep';
}
/** And the old way of claims? */
export function claimsVerdict(c: SwitchingPage['claims']): Verdict {
    if (!c || c.numbers.many === 0) return 'none';
    const all = c.schemes.every((s) => s.enough);
    return all && c.numbers.open === 0 && c.money.items === 0 && c.money.fits && c.gone === 0 ? 'go' : all ? 'nearly' : 'keep';
}
export const verdictWords: Record<Verdict, { area: Area; words: string }> = {
    none: { area: 'control', words: 'Not begun' }, keep: { area: 'day', words: 'Keep the old one' }, nearly: { area: 'centres', words: 'Nearly there' }, go: { area: 'money', words: 'Ready to switch off' }, done: { area: 'money', words: 'Finished' },
};
