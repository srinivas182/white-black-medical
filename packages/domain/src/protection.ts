import rules from '../protection.json' with { type: 'json' };

export type BreachWhose = 'centres' | 'own' | 'both';
export type DrillKind = 'restore' | 'access' | 'keys' | 'breach' | 'outside';
export const breachWhose = rules.whose as { key: BreachWhose; title: string; note: string }[];

export interface ServerCheckRow { key: string; title: string; ok: boolean; todo: string }
export interface BreachStep { key: string; title: string; note: string; link: string | null; due: string; late: boolean; done: { by: string; at: string; words: string; skipped: boolean } | null }
export interface Breach { id: string; number: number; title: string; words: string; whose: BreachWhose; found: string; by: string; open: number; late: number; steps: BreachStep[] }
export interface Drill { key: DrillKind; title: string; note: string; auto: boolean; days: number; state: 'ok' | 'failed' | 'due' | 'never'; last: { at: string; by: string; ok: boolean; minutes: number; words: string } | null; next: string | null }
export interface HqPerson { id: string; name: string; role: string; may: string[]; last: string | null }
export interface ProtectionPage {
    checks: ServerCheckRow[]; breaches: Breach[]; drills: Drill[]; team: HqPerson[];
    numbers: { checksOpen: number; stepsOpen: number; drillsDue: number; leaving: number; erased: number };
    /** Accounts that were erased, per month. */
    gone: { labels: string[]; values: number[] };
    restores: { labels: string[]; seconds: number[]; rows: number | null };
}

/** The one sentence on top: what is worst comes first. */
export function protectionHead(p: Pick<ProtectionPage, 'numbers' | 'breaches'>): { good: boolean; title: string; note: string } {
    const late = p.breaches.reduce((n, b) => n + b.late, 0);
    const { stepsOpen, checksOpen, drillsDue } = p.numbers;
    const n = (count: number, one: string, many: string) => (count === 1 ? `1 ${one}` : `${count} ${many}`);
    if (late > 0) return { good: false, title: `${n(late, 'step', 'steps')} of a breach ${late === 1 ? 'is' : 'are'} late`, note: 'Do this first. The law says: as soon as reasonably possible.' };
    if (stepsOpen > 0) return { good: false, title: 'A breach is open', note: `${n(stepsOpen, 'step', 'steps')} to go.` };
    if (checksOpen > 0) return { good: false, title: `${n(checksOpen, 'setting', 'settings')} of this server ${checksOpen === 1 ? 'is' : 'are'} not safe yet`, note: 'No real patients before this list is green.' };
    if (drillsDue > 0) return { good: false, title: `${n(drillsDue, 'practice', 'practices')} to do`, note: 'What nobody has tried is only a hope.' };
    return { good: true, title: 'Nothing is open', note: 'Settings, practices and breaches are all looked at.' };
}
