import data from '../claim-trial.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const trialRules = data;
export type SideKind = keyof typeof data.kinds;
export type SideReason = keyof typeof data.reasons;
export const kindWords = data.kinds as Record<SideKind, string>;
export const reasonWords = data.reasons as Record<SideReason, { title: string; breaks: boolean }>;

/** What went out and what came back, word for word. */
export interface TrialStep { ask: string; sent: Record<string, unknown>; came: Record<string, unknown> | string | null; ms: number }
export interface TrialCase { key: string; good: boolean; why: string; title: string; wants: string; group: string; steps: TrialStep[] }
export interface TrialRun { id: string; at: string; by: string; version: string; good: number; cases: TrialCase[] }
export interface Certificate { id: string; person: string; number: string; day: string; until: string | null; by: string; why: string | null; stopped: string | null; stoppedBy: string }
export interface TrialPage {
    services: { key: string; title: string }[]; service: string; /** Our own test switch is not real. */ real: boolean; today: string; /** May this person write down a certificate? */ decides: boolean;
    last: TrialRun | null; before: { id: string; at: string; by: string; version: string; good: number; cases: number }[]; certificate: Certificate | null; old: Certificate[]; aids: { id: string; scheme: string; by: string; at: string }[];
}
export interface TrialPaper { run: TrialRun; service: string; test: boolean; today: string }

const asks: Record<string, string> = { member: 'Is this person a member?', send: 'Here is a claim', status: 'What became of it?', outcome: 'What do you pay?', takeBack: 'Take it back' };
export const askWords = (ask: string): string => asks[ask] ?? ask;
/** The answer in one line. The whole message stands below it. */
export function cameWords(came: TrialStep['came']): string {
    if (came === 'silent') return 'No answer';
    if (came === 'keys') return 'Our keys are wrong';
    if (came === null) return 'Not known, or not decided yet';
    if (typeof came === 'string') return came;
    if (came.accepted === true) return `Yes, reference ${String(came.reference)}`;
    if (came.accepted === false) return `No: ${String(came.reason)}`;
    if (came.active !== undefined) return came.active === 'yes' ? 'Is a member' : came.active === 'no' ? 'Not a member' : 'Cannot say';
    if (came.needs === true) return 'Wants to know more';
    return 'Says what it pays';
}
/** What did not pass stands first, else the order of the file. */
export const casesFirst = (cases: TrialCase[]): TrialCase[] => [...cases].sort((a, b) => Number(a.good) - Number(b.good));
export function byGroup(cases: TrialCase[]): { name: string; good: number; many: number }[] {
    const names = [...new Set(Object.values(data.groups))];
    return names.map((name) => { const mine = cases.filter((c) => c.group === name); return { name, good: mine.filter((c) => c.good).length, many: mine.length }; }).filter((g) => g.many > 0);
}
/** How far a switch is: the trial, the certificate, and then the medical aids. */
export function stepOf(p: Pick<TrialPage, 'real' | 'last' | 'certificate' | 'aids'>): 'run' | 'repair' | 'ask' | 'open' | 'on' {
    if (!p.last) return 'run';
    if (p.last.good < p.last.cases.length) return 'repair';
    if (!p.certificate) return 'ask';
    return p.aids.length ? 'on' : 'open';
}

export interface MoneyWay { asked: number; said: number; came: number; own: number; credited: number; open: number }
export interface SideRow {
    id: string; bill: number; patient: string; scheme: string; day: string; cents: number; /** moved: one of the two has changed since. */ state: 'todo' | 'moved' | 'differs' | 'same';
    /** Null until somebody has typed what the other system says. */ ours: { kind: SideKind; cents: number } | null; theirs: { kind: SideKind; cents: number; reason: SideReason | null; words: string; by: string; at: string } | null;
}
export interface SidePage {
    rows: SideRow[]; /** The bill is cancelled, and the medical aid can still pay. */ gone: { id: string; bill: number; patient: string; scheme: string; cents: number }[]; schemes: (MoneyWay & { name: string; does: string; many: number; inRow: number; enough: boolean })[]; aim: number; days: number; numbers: { many: number; done: number; same: number; open: number };
    money: { sum: MoneyWay; fits: boolean; looked: number; items: { claimId: string; bill: number; title: string; text: string; cents: number; next: string; hard: boolean }[]; more: number };
}
export const sideSays: Record<SideRow['state'], { area: Area; words: string }> = { todo: { area: 'day', words: 'To compare' }, moved: { area: 'store', words: 'Something is new' }, differs: { area: 'support', words: 'Different' }, same: { area: 'money', words: 'The same' } };
/** A difference that stops us: our program is wrong, or nobody knows why. */
export const stopsUs = (r: Pick<SideRow, 'state' | 'theirs'>): boolean => r.state === 'moved' || (r.state === 'differs' && reasonWords[r.theirs?.reason ?? 'open'].breaks);
export const sideWords = (s: { kind: SideKind; cents: number }, money: (cents: number) => string): string => (s.kind === 'less' ? `Pays ${money(s.cents)}` : kindWords[s.kind]);
