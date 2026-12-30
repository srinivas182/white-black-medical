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
    numbers: { doctor: number; repair: number; ready: number; soon: number }; openCents: number; /** The page with what helps. */ learns?: boolean; /** Two systems side by side. */ side?: boolean; /** Paid at the first try, and own checks. */ better?: boolean; /** Papers for medical aids. Null: not here. */ proof?: { waiting: number } | null; missing: { key: ProblemKey; count: number }[];
    weeks: { labels: string[]; made: number[]; ready: number[] }; setup: { number: boolean; codes: number; services: number; list: boolean }; /** Null: no link here. */ link: { works: boolean; waiting: number; lost: number } | null;
    /** Null: answers are not read here. */ answers: { waiting: number; soon: number } | null;
}
export interface Check { id: number; day: string; way: keyof typeof data.checkWays; active: keyof typeof data.active; left: keyof typeof data.left; cents: number | null; reference: string; words: string; by: string }
export interface MedicalAidPage {
    patient: { id: string; name: string; number: number; birthDate: string }; aid: { scheme: string; plan: string; member: string; dependant: string } | null;
    member: string; agreed: 'yes' | 'no' | null; agreedOn: string | null; agreedWay: string | null; agreedBy: string; checks: Check[]; today: string; link: { works: boolean; job: LinkJob | null } | null;
}
export interface ClaimLine { id: string; name: string; code: string; quantity: number; cents: number }
export interface ClaimFile extends ClaimRow {
    /** The claim of a whole stay in hospital. */ stay: boolean;
    codes: Code[]; confirmedBy: string; confirmedAt: string | null; question: string; lines: ClaimLine[]; auth: string; authUntil: string | null; referral: string; needs: { auth: boolean; referral: boolean };
    aid: MedicalAidPage['aid']; member: string; check: Check | null; share: { aid: number; patient: number } | null; looked: ProblemKey[]; ready: { by: string; at: string } | null;
    given: { way: string; on: string; reference: string; by: string } | null; backUntil: string | null; closed: string; history: { id: number; words: string; by: string; at: string }[];
    may: { work: boolean; confirm: boolean; codes: boolean; check: boolean }; /** Of the person who treated, for this person only. */ note: string | null; before: Code[]; often: Code[]; hasList: boolean; /** Compare the note with the list. */ hints: boolean; /** Write down what came back because of a code. */ learns: boolean; /** Papers and letters for this claim. */ proof?: boolean; link: { works: boolean; job: (LinkJob & { reason: string; cents: number | null }) | null } | null;
    /** The bill was cancelled after the claim had gone out. Null: nothing to take back here. */ takeBack?: { state: 'none' | LinkJob['state']; reason: string } | null;
    /** Null: answers are not read here, or it is not sent. */ answer: AnswerSide | null;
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
    /** Before the first real claim. Null: it has begun. */ start?: { open: boolean; needs: string[] } | null;
    works: boolean; state: 'works' | 'down' | 'off'; workedAt: string | null; downSince: string | null; numbers: { asked: number; sent: number; waiting: number; lost: number; ms: number | null };
    days: { labels: string[]; answered: number[]; silent: number[] }; open: (LinkJob & { kind: 'ask' | 'send' | 'back'; patient: string; patientId: string; claimId: string | null })[];
    log: { id: number; what: 'ask' | 'send' | 'status' | 'answer' | 'back'; result: 'yes' | 'no' | 'new' | 'silent' | 'failed'; ms: number; at: string; patient: string }[];
}
export interface HqLinks { rows: { id: string; name: string; state: 'works' | 'down' | 'off'; service: string; workedAt: string | null; downSince: string | null; waiting: number; lost: number }[]; numbers: { works: number; down: number; off: number; waiting: number }; active: number }
export const linkSays: Record<LinkPage['state'], { area: Area; words: string }> = { works: { area: 'money', words: 'Works' }, down: { area: 'store', words: 'No answer' }, off: { area: 'control', words: 'Not connected' } };
/** One line of the log in words. */
export function callSays(c: Pick<LinkPage['log'][number], 'what' | 'result'>): string {
    if (c.result === 'silent') return 'No answer';
    if (c.result === 'failed') return 'The service refused our keys';
    if (c.what === 'answer') return c.result === 'yes' ? 'Says what it pays' : 'Has not decided yet';
    if (c.what === 'back') return c.result === 'yes' ? 'Claim taken back' : 'Not taken back';
    if (c.what === 'ask') return c.result === 'yes' ? 'Is a member' : 'Not a member, or they could not say';
    return c.result === 'yes' ? 'The medical aid has the claim' : c.result === 'no' ? 'Claim refused' : 'It had not arrived, so it goes out again';
}
export const seconds = (ms: number): string => (ms < 950 ? 'under 1 s' : `${Math.round(ms / 1000)} s`);

/** What a medical aid pays. The words and codes are theirs, the title is ours. */
export type AnswerKind = keyof typeof data.answers.kinds;
export type LastKind = keyof typeof data.answers.last;
export interface AnswerLine { name: string; asked: number; cents: number; code: string; words: string }
export interface Answer {
    id: string; kind: AnswerKind; way: 'link' | 'hand'; day: string; /** Last day to ask again. */ until: string | null; cents: number; reference: string; words: string; lines: AnswerLine[]; /** Null: it came through the link. */ by: string | null;
    confirmed: { by: string; at: string; cents: number } | null;
}
export interface AnswerSide { open: number; paid: number; today: string; /** The medical aid has to answer until then. */ due: string | null; now: (Answer & { suggest: number }) | null; before: Answer[] }
interface SentRow { id: string; bill: number; billId: string; patient: string; scheme: string; day: string; cents: number }
export type AnswerStep = 'needs' | 'read' | 'rest';
export interface LastDay { claimId: string; bill: number; patient: string; scheme: string; kind: LastKind; day: string; days: number; cents: number }
export interface LeftOver { id: string; bill: number; why: string }
export interface AnswerBoard {
    works: boolean; most: number; ready: (SentRow & { /** Null: it can go. */ why: string | null })[]; work: (SentRow & { kind: AnswerKind; said: number; reason: string; answered: string; open: number; step: AnswerStep })[]; last: LastDay[];
    numbers: { waiting: number; waitingCents: number; work: number; soon: number; late: number; days: number | null }; weeks: { labels: string[]; asked: number[]; paid: number[] };
    reasons: { name: string; value: number; note: string }[]; schemes: { name: string; value: number; note: string }[]; groups: { number: number; many: number; cents: number; at: string; arrived: number; refused: number; answered: number }[];
}
export const answerWords = data.answers.kinds as Record<AnswerKind, { title: string; todo: string }>;
export const lastWords = data.answers.last as Record<LastKind, { title: string; todo: string }>;
export const answerAreas: Record<AnswerKind, Area> = { paid: 'money', less: 'day', none: 'support', needs: 'store' };
export const stepWords: Record<AnswerStep, { area: Area; words: string }> = { needs: { area: 'store', words: 'Send what they ask for' }, read: { area: 'day', words: 'Look at your account' }, rest: { area: 'support', words: 'Decide about the rest' } };
/** The amount in one sentence: "Pays R 400 of R 500". */
export const lineSays = (l: Pick<AnswerLine, 'asked' | 'cents'>, money: (cents: number) => string): string => (l.cents >= l.asked ? 'Paid in full' : l.cents === 0 ? 'Not paid' : `${money(l.cents)} of ${money(l.asked)}`);
/** How close a last day is. The last day of the medical aid is no alarm before it is over. */
export const lastArea = (r: Pick<LastDay, 'kind' | 'days'>): Area => (r.days <= data.answers.warnDays[1]! ? 'support' : r.days <= data.answers.warnDays[0]! ? 'day' : 'centres');
/** What goes out with one tap: everything that can go, at most as many as one group holds. */
export const canGo = (b: Pick<AnswerBoard, 'ready' | 'most'>): string[] => b.ready.filter((r) => r.why === null).slice(0, b.most).map((r) => r.id);
