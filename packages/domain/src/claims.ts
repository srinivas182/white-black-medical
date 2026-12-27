import data from '../claims.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const claimRules = data;
export type ProblemKey = keyof typeof data.problems;
export type Who = 'doctor' | 'desk' | 'claims' | 'setup';
export type ClaimState = 'open' | 'ready' | 'given' | 'closed' | 'gone';
export interface Problem { key: ProblemKey; /** What it is about, for example a service. */ about: string }
export interface Code { code: string; words: string }
export interface ClaimRow {
    id: string; bill: number; billId: string; patient: string; patientId: string; file: number; scheme: string; person: string; mine: boolean; day: string; cents: number;
    state: ClaimState; confirmed: boolean; asked: boolean; problems: Problem[]; /** The last day on which it can be sent. */ until: string; days: number;
}
export interface ToCheck { visitId: string; patientId: string; patient: string; scheme: string; at: string }
export interface ClaimBoard {
    may: { work: boolean; confirm: boolean; check: boolean; setup: boolean }; rows: ClaimRow[]; toCheck: ToCheck[]; older: number;
    numbers: { doctor: number; repair: number; ready: number; soon: number }; openCents: number; missing: { key: ProblemKey; count: number }[];
    weeks: { labels: string[]; made: number[]; ready: number[] }; setup: { number: boolean; codes: number; services: number; list: boolean };
}
export interface Check { id: number; day: string; way: keyof typeof data.checkWays; active: keyof typeof data.active; left: keyof typeof data.left; cents: number | null; reference: string; words: string; by: string }
export interface MedicalAidPage {
    patient: { id: string; name: string; number: number; birthDate: string }; aid: { scheme: string; plan: string; member: string; dependant: string } | null;
    member: string; agreed: 'yes' | 'no' | null; agreedOn: string | null; agreedWay: string | null; agreedBy: string; checks: Check[]; today: string;
}
export interface ClaimLine { id: string; name: string; code: string; quantity: number; cents: number }
export interface ClaimFile extends ClaimRow {
    codes: Code[]; confirmedBy: string; confirmedAt: string | null; question: string; lines: ClaimLine[]; auth: string; authUntil: string | null; referral: string; needs: { auth: boolean; referral: boolean };
    aid: MedicalAidPage['aid']; member: string; check: Check | null; share: { aid: number; patient: number } | null; looked: ProblemKey[]; ready: { by: string; at: string } | null;
    given: { way: string; on: string; reference: string; by: string } | null; backUntil: string | null; closed: string; history: { id: number; words: string; by: string; at: string }[];
    may: { work: boolean; confirm: boolean; codes: boolean; check: boolean }; /** Of the person who treated, for this person only. */ note: string | null; before: Code[]; often: Code[]; hasList: boolean;
}

export const problemOf = (k: ProblemKey): { stop: boolean; who: Who; title: string; todo: string } => data.problems[k] as { stop: boolean; who: Who; title: string; todo: string };
export const whoWords: Record<Who, string> = { doctor: 'The person who treated', desk: 'The desk', claims: 'Claims', setup: 'Settings' };
/** What stops it first, then what somebody has to look at. */
export const sorted = (p: Problem[]): Problem[] => [...p].sort((a, b) => Number(problemOf(b.key).stop) - Number(problemOf(a.key).stop));
export const stops = (p: Problem[]): Problem[] => p.filter((x) => problemOf(x.key).stop);
export const looks = (p: Problem[]): Problem[] => p.filter((x) => !problemOf(x.key).stop);

/** One word for the list: whose turn it is. */
export function claimSays(r: Pick<ClaimRow, 'state' | 'confirmed' | 'problems'>): { key: 'doctor' | 'repair' | 'send' | 'ready' | 'given' | 'closed'; area: Area; words: string } {
    if (r.state === 'ready') return { key: 'ready', area: 'money', words: 'Ready' };
    if (r.state === 'given') return { key: 'given', area: 'centres', words: 'Sent by hand' };
    if (r.state === 'closed' || r.state === 'gone') return { key: 'closed', area: 'control', words: r.state === 'gone' ? 'Bill cancelled' : 'No claim' };
    if (!r.confirmed) return { key: 'doctor', area: 'day', words: 'Waits for the code' };
    const n = stops(r.problems).length;
    return n ? { key: 'repair', area: 'support', words: `${n} to repair` } : { key: 'send', area: 'setup', words: 'Look and finish' };
}
/** What was typed, as it is written on a claim. */
export const cleanCode = (typed: string): string => typed.toUpperCase().replace(/[^0-9A-Z.]/g, '');
export const goodCode = (code: string): boolean => new RegExp(data.codeForm).test(code);
/** Each code once, the first one stays first. */
export const addCode = (codes: Code[], c: Code): Code[] => (codes.some((x) => x.code === c.code) || codes.length >= data.mostCodes ? codes : [...codes, c]);
export const firstCode = (codes: Code[], code: string): Code[] => [...codes.filter((c) => c.code === code), ...codes.filter((c) => c.code !== code)];
/** "12 days left", "Today is the last day", "3 days too late". */
export function leftWords(days: number): string {
    if (days < 0) return `${-days} ${days === -1 ? 'day' : 'days'} too late`;
    return days === 0 ? 'Today is the last day' : `${days} ${days === 1 ? 'day' : 'days'} left`;
}
