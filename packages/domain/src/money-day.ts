type Area = 'centres' | 'money' | 'day' | 'setup' | 'store' | 'support' | 'control';
export type JobKind = 'write' | 'look' | 'repair' | 'close' | 'send' | 'asked' | 'refused' | 'less' | 'over' | 'ends';
export interface MoneyJob { kind: JobKind; id: string; title: string; /** Since the stay ended, the bill was made, or the person came. */ days: number; cents: number | null; /** Why it waits, in the words of a colleague. */ note: string | null; who: string | null; /** Look again on this day, or the last day. */ again: string | null; path: string | null }
export type DayState = 'empty' | 'open' | 'why' | 'closed' | 'new';
export interface MoneyDayRow { day: string; state: DayState; off: number | null; count: number }
export interface StartLine { key: string; words: string; done: { by: string; at: string } | null }
export interface MoneyStart { looks: number | null; print: string; ready: boolean; signed: boolean; lines: StartLine[]; signs: { name: string; words: string; at: string; old: boolean }[] }
export interface MoneyBoard { today: string; jobs: MoneyJob[]; more: number; days: MoneyDayRow[]; /** Things that do not fit in the Money check of this month. Null: not for this person. */ fits: number | null; begun: boolean; start: MoneyStart | null; first: { done: number; of: number } | null; team: { id: string; name: string }[]; may: { lead: boolean } }
interface Side { read: number | null; /** Ours. Null until somebody has typed what stands there. */ ours: number | null; waits: boolean }
export interface MoneyDayFile extends MoneyDayRow { today: string; print: string; waits: ('drawers' | 'card' | 'bank')[]; drawers: { person: string; state: string; off: number | null }[]; cash: number; card: Side; bank: Side; later: { aid: number; online: number }; said: { words: string; by: string; mine: boolean } | null; story: { agrees: boolean; off: number; words: string | null; by: string; at: string; old: boolean }[] }
export interface BillLookAt { state: 'none' | 'fine' | 'found'; words: string | null; by: string | null; mine: boolean }

export const jobKinds: Record<JobKind, { title: string; next: string; area: Area; group: 'bills' | 'claims' | 'yes' }> = {
    repair: { title: 'Something was found', next: 'Repair the bill', area: 'store', group: 'bills' },
    write: { title: 'No bill yet', next: 'Write the bill', area: 'day', group: 'bills' },
    look: { title: 'Needs a second look', next: 'Look at it', area: 'control', group: 'bills' },
    close: { title: 'Ready to close', next: 'Close the bill', area: 'money', group: 'bills' },
    refused: { title: 'The medical aid said no', next: 'Open the claim', area: 'store', group: 'claims' },
    asked: { title: 'The medical aid asks for more', next: 'Open the claim', area: 'store', group: 'claims' },
    less: { title: 'Paid less', next: 'Open the claim', area: 'day', group: 'claims' },
    send: { title: 'Claim to send', next: 'Open the claim', area: 'centres', group: 'claims' },
    over: { title: 'The yes of the medical aid is over', next: 'Ask for more days', area: 'store', group: 'yes' },
    ends: { title: 'The yes of the medical aid ends soon', next: 'Ask for more days', area: 'day', group: 'yes' },
};
export const jobGroups = { bills: 'Bills of stays', claims: 'Claims', yes: 'Yes of the medical aid' } as const;
export type JobGroup = keyof typeof jobGroups;
export const dayStates: Record<DayState, { words: string; area: Area }> = {
    empty: { words: 'No money', area: 'setup' }, open: { words: 'Not closed', area: 'day' }, why: { words: 'Needs a second person', area: 'control' }, closed: { words: 'Closed', area: 'money' }, new: { words: 'Something is new since', area: 'store' },
};
export const waitsFor = { drawers: 'Every drawer has to be counted, and a difference answered', card: 'Read the card machine', bank: 'Read the bank' } as const;

/** A day that a colleague chose to look again. Until then it is not for today. */
export const later = (j: MoneyJob, today: string): boolean => jobKinds[j.kind].group === 'bills' && j.again !== null && j.again > today;
export const forToday = (jobs: MoneyJob[], today: string): MoneyJob[] => jobs.filter((j) => !later(j, today));
/** Today is still going on, so it is not late. */
export const openDays = (days: MoneyDayRow[], today: string): MoneyDayRow[] => days.filter((d) => d.day < today && ['open', 'why', 'new'].includes(d.state));
/** Stays without a bill, by how long they wait. Groups for the eye, not a limit. */
export function byAge(jobs: MoneyJob[]): { name: string; value: number }[] {
    const bills = jobs.filter((j) => jobKinds[j.kind].group === 'bills');
    const between = (a: number, b: number) => bills.filter((j) => j.days >= a && j.days <= b).length;
    return [{ name: 'Up to 3 days', value: between(0, 3) }, { name: '4 to 7 days', value: between(4, 7) }, { name: '8 to 14 days', value: between(8, 14) }, { name: 'Longer', value: between(15, Infinity) }];
}
export const byKind = (jobs: MoneyJob[]): { name: string; value: number }[] => (Object.keys(jobKinds) as JobKind[]).map((k) => ({ name: jobKinds[k].title, value: jobs.filter((j) => j.kind === k).length })).filter((r) => r.value > 0);
export function boardHead(b: Pick<MoneyBoard, 'jobs' | 'days' | 'today' | 'begun'>): { title: string; text: string } {
    if (!b.begun) return { title: 'No real bill of a stay yet', text: 'First your hospital writes what has to be ready, and two people sign.' };
    const now = forToday(b.jobs, b.today);
    const days = openDays(b.days, b.today).length;
    if (now.length === 0 && days === 0) return { title: 'Nothing waits for you', text: 'Every bill is on its way, and every day is closed.' };
    const oldest = now.filter((j) => jobKinds[j.kind].group === 'bills').sort((x, y) => y.days - x.days)[0];
    return {
        title: now.length === 0 ? (days === 1 ? 'One day is not closed' : `${days} days are not closed`) : now.length === 1 ? 'One thing to do' : `${now.length} things to do`,
        text: [oldest && `The oldest stay without a bill ended ${oldest.days === 0 ? 'today' : oldest.days === 1 ? 'yesterday' : `${oldest.days} days ago`}.`, now.length > 0 && days > 0 && (days === 1 ? 'One day is not closed.' : `${days} days are not closed.`)].filter(Boolean).join(' ') || 'Begin at the top.',
    };
}
/** Words for a difference: which side has more. */
export const sideWords = (s: Side, money: (c: number) => string): string => {
    if (s.read === null || s.ours === null) return s.waits ? 'Not read yet' : 'Nothing written for this day';
    const d = s.read - s.ours;
    return d === 0 ? 'The same' : d > 0 ? `${money(d)} more there than here` : `${money(-d)} less there than here`;
};
export function dayHead(f: Pick<MoneyDayFile, 'state' | 'waits' | 'off' | 'said'>, money: (c: number) => string): { title: string; text: string } {
    if (f.state === 'closed') return { title: 'This day is closed', text: 'Nothing was written since then.' };
    if (f.state === 'empty') return { title: 'No money on this day', text: 'Nobody has to close it.' };
    const first = f.state === 'new' ? 'This day was closed, and something is new since. ' : '';
    if (f.waits.length > 0) return { title: f.waits.length === 1 ? 'One thing is missing' : `${f.waits.length} things are missing`, text: `${first}Then you see if everything agrees.` };
    if (f.off === 0) return { title: 'Everything agrees', text: `${first}One person closes the day.` };
    return { title: `${money(f.off ?? 0)} does not agree`, text: `${first}${f.said ? 'Somebody has written why. A second person looks at it.' : 'Look for it first. Then one person writes why, and another one agrees.'}` };
}
