import data from '../claims.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const claimRules = data;
export type ProblemKey = keyof typeof data.problems;
export type Who = 'doctor' | 'desk' | 'claims' | 'setup';
export type ClaimState = 'open' | 'ready' | 'going' | 'given' | 'closed' | 'gone';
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
    weeks: { labels: string[]; made: number[]; ready: number[] }; setup: { number: boolean; codes: number; services: number; list: boolean }; /** Null: no link here. */ link: { works: boolean; waiting: number; lost: number } | null;
}
export interface Check { id: number; day: string; way: keyof typeof data.checkWays; active: keyof typeof data.active; left: keyof typeof data.left; cents: number | null; reference: string; words: string; by: string }
export interface MedicalAidPage {
    patient: { id: string; name: string; number: number; birthDate: string }; aid: { scheme: string; plan: string; member: string; dependant: string } | null;
    member: string; agreed: 'yes' | 'no' | null; agreedOn: string | null; agreedWay: string | null; agreedBy: string; checks: Check[]; today: string; link: { works: boolean; job: LinkJob | null } | null;
}
export interface ClaimLine { id: string; name: string; code: string; quantity: number; cents: number }
export interface ClaimFile extends ClaimRow {
    codes: Code[]; confirmedBy: string; confirmedAt: string | null; question: string; lines: ClaimLine[]; auth: string; authUntil: string | null; referral: string; needs: { auth: boolean; referral: boolean };
    aid: MedicalAidPage['aid']; member: string; check: Check | null; share: { aid: number; patient: number } | null; looked: ProblemKey[]; ready: { by: string; at: string } | null;
    given: { way: string; on: string; reference: string; by: string } | null; backUntil: string | null; closed: string; history: { id: number; words: string; by: string; at: string }[];
    may: { work: boolean; confirm: boolean; codes: boolean; check: boolean }; /** Of the person who treated, for this person only. */ note: string | null; before: Code[]; often: Code[]; hasList: boolean; link: { works: boolean; job: (LinkJob & { reason: string; cents: number | null }) | null } | null;
}

export const problemOf = (k: ProblemKey): { stop: boolean; who: Who; title: string; todo: string } => data.problems[k] as { stop: boolean; who: Who; title: string; todo: string };
export const whoWords: Record<Who, string> = { doctor: 'The person who treated', desk: 'The desk', claims: 'Claims', setup: 'Settings' };
/** What stops it first, then what somebody has to look at. */
export const sorted = (p: Problem[]): Problem[] => [...p].sort((a, b) => Number(problemOf(b.key).stop) - Number(problemOf(a.key).stop));
export const stops = (p: Problem[]): Problem[] => p.filter((x) => problemOf(x.key).stop);
export const looks = (p: Problem[]): Problem[] => p.filter((x) => !problemOf(x.key).stop);

/** One word for the list: whose turn it is. */
export function claimSays(r: Pick<ClaimRow, 'state' | 'confirmed' | 'problems'>): { key: 'doctor' | 'repair' | 'send' | 'ready' | 'going' | 'given' | 'closed'; area: Area; words: string } {
    if (r.state === 'ready') return { key: 'ready', area: 'money', words: 'Ready' };
    if (r.state === 'going') return { key: 'going', area: 'setup', words: 'On its way' };
    if (r.state === 'given') return { key: 'given', area: 'centres', words: 'Sent' };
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

/** What waits for an answer of a medical aid. */
export interface LinkJob { state: 'waiting' | 'done' | 'refused' | 'lost' | 'stopped'; tries: number; note: string; at: string; /** The next try. Null: it is out for the first time. */ next: string | null }
export interface LinkPage {
    works: boolean; state: 'works' | 'down' | 'off'; workedAt: string | null; downSince: string | null; numbers: { asked: number; sent: number; waiting: number; lost: number; ms: number | null };
    days: { labels: string[]; answered: number[]; silent: number[] }; open: (LinkJob & { kind: 'ask' | 'send'; patient: string; patientId: string; claimId: string | null })[];
    log: { id: number; what: 'ask' | 'send' | 'status'; result: 'yes' | 'no' | 'new' | 'silent' | 'failed'; ms: number; at: string; patient: string }[];
}
export interface HqLinks { rows: { id: string; name: string; state: 'works' | 'down' | 'off'; service: string; workedAt: string | null; downSince: string | null; waiting: number; lost: number }[]; numbers: { works: number; down: number; off: number; waiting: number }; active: number }
export const linkSays: Record<LinkPage['state'], { area: Area; words: string }> = { works: { area: 'money', words: 'Works' }, down: { area: 'store', words: 'No answer' }, off: { area: 'control', words: 'Not connected' } };
/** One line of the log in words. */
export function callSays(c: Pick<LinkPage['log'][number], 'what' | 'result'>): string {
    if (c.result === 'silent') return 'No answer';
    if (c.result === 'failed') return 'The service refused our keys';
    if (c.what === 'ask') return c.result === 'yes' ? 'Is a member' : 'Not a member, or they could not say';
    return c.result === 'yes' ? 'The medical aid has the claim' : c.result === 'no' ? 'Claim refused' : 'It had not arrived, so it goes out again';
}
export const seconds = (ms: number): string => (ms < 950 ? 'under 1 s' : `${Math.round(ms / 1000)} s`);
