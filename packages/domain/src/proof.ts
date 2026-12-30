import data from '../proof.json' with { type: 'json' };
import { t } from './words';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type PaperKind = keyof typeof data.papers;
export type NoWhy = keyof typeof data.noWhys;
export type AppealState = 'draft' | 'signed' | 'given' | 'won' | 'part' | 'lost' | 'silent';
export const proofRules = { askDays: data.askDays, answerDays: data.answerDays, doorDays: data.doorDays, openMinutes: data.openMinutes };
export const paperKinds = data.papers as Record<PaperKind, { title: string; who: 'desk' | 'doctor'; health: boolean }>;
export const noWhys = data.noWhys as Record<NoWhy, string>;
export const proofWays = data.giveWays as Record<'page' | 'site' | 'paper', string>;
export const handWays: ['site' | 'paper', string][] = [['site', data.giveWays.site], ['paper', data.giveWays.paper]];

export const appealWords: Record<AppealState, { title: string; area: Area }> = {
    draft: { title: 'Read and sign it', area: 'store' }, signed: { title: 'Send it', area: 'store' }, given: { title: 'They look again', area: 'centres' },
    won: { title: 'They pay all of it', area: 'money' }, part: { title: 'They pay a part', area: 'money' }, lost: { title: 'They said no again', area: 'support' }, silent: { title: 'No answer', area: 'support' },
};
export const stepWords: Record<'doctor' | 'patient' | 'no' | 'give', { title: string; area: Area }> = {
    doctor: { title: 'Waits for the person who treated', area: 'day' }, patient: { title: 'Waits for the yes of the patient', area: 'day' }, no: { title: 'The patient said no', area: 'support' }, give: { title: 'Ready to give', area: 'money' },
};

export type PaperBody =
    | { packet: { codes: string[]; lines: { name: string; code: string; quantity: number; cents: number }[]; total: number; person: { name: string; practice: string }; centre: { practice: string }; auth: string } }
    | { words: string; minimum: boolean; person: string; registration: string }
    | { test: string; day: string; values: { name: string; value: string; unit: string; low: string; high: string }[] }
    | { day: string; person: string; items: { name: string; quantity: string; how: string }[] }
    | { stay: { number: number; from: string | null; until: string | null; nights: number; yes: string; yesUntil: string | null } }
    | { operations: { day: string; times: { name: string; at: string }[] }[] }
    | { implants: { day: string; name: string; amount: number; unit: string; batch: string; serial: string; vendor: string }[] }
    | { title: string; day: string; signer: string; parts: { title: string; words: string }[] };

export interface ProofPaperRow { id: string; kind: PaperKind; state: 'wanted' | 'ready' | 'no'; why: NoWhy | null; by: string; at: string | null }
export interface ProofAsk {
    id: string; day: string; until: string; days: number; words: string; state: 'open' | 'given'; by: string; papers: ProofPaperRow[]; health: boolean; agreed: 'yes' | 'no' | null; agreedWay: 'app' | 'paper' | 'here' | null; agreedAt: string | null;
    /** What still has to happen before it may leave. */ missing: string[]; givenWay: 'page' | 'site' | 'paper' | null; givenOn: string | null;
}
export interface ProofLetter { id: string; step: 1 | 2; state: AppealState; cents: number; to: string; keys: string[]; own: string; signer: string; givenOn: string | null; due: string | null; resultOn: string | null; won: number | null }
export interface Sentence { key: string; title: string; /** Null: this claim does not prove it. */ words: string | null; not: string }
export interface DoorRow { id: string; who: string; company: string; until: string; live: boolean; stopped: 'centre' | 'patient' | 'codes' | null; looks: { id: number; what: string; at: string }[]; questions: { id: string; words: string; answer: string | null; at: string }[] }
export interface ClaimProofPage {
    claim: { id: string; bill: number; patient: string; scheme: string; day: string; cents: number; open: number; state: string }; may: { work: boolean; release: boolean }; /** What can be asked for here. */ kinds: PaperKind[]; died: boolean; today: string; country: string;
    answer: { kind: 'paid' | 'less' | 'none' | 'needs'; day: string; until: string | null; words: string; read: boolean } | null;
    asks: ProofAsk[]; sources: { results: Source[]; scripts: Source[]; notes: Source[] } | null; /** Papers of a stay as they would leave now, to be read first. By kind, a note by its operation. */ drafts: Record<string, { body: PaperBody | null; why: string; seen: string }>; note: string | null; letters: ProofLetter[]; /** 1: to the medical aid. 2: to the council. */ step: 1 | 2 | null; sentences: Sentence[]; doors: DoorRow[];
}
export interface Source { id: string; name: string; day: string }
interface About { claimId: string; bill: number; patient: string; scheme: string; cents: number }
export interface ProofBoard {
    work: boolean; asks: (About & { id: string; until: string; days: number; step: keyof typeof stepWords; ready: number; all: number })[];
    letters: (About & { id: string; state: AppealState; open: number; to: string; due: string | null; days: number | null })[]; doors: (About & { id: string; who: string; company: string; until: string; questions: number })[];
    numbers: { open: number; late: number; given: number; inTime: number; asked: number; won: number; wonCents: number; bankCents: number; questions: number };
    weeks: { labels: string[]; inTime: number[]; late: number[] }; schemes: Won[]; reasons: Won[];
}
export interface Won { name: string; all: number; won: number; cents: number }
export interface Letter {
    id?: string; state: AppealState; step: 1 | 2; cents: number; to: string; scheme: string; reason: string; parts: { key: string; words: string }[]; own: string; signer: string; signedAt: string | null; today: string; seen?: string;
    head: { centre: string; address: string; practice: string; patient: string; member: string; dependant: string; bill: number; day: string; total: number; answered: string; reference: string; lines: { name: string; cents: number }[] };
}
/** For the patient, on one bill. */
export interface MyProof { asks: { id: string; day: string; agreed: 'yes' | 'no' | null; given: string | null; papers: { kind: PaperKind; body: PaperBody | null }[] }[]; doors: DoorRow[] }

/** What somebody at the medical aid did, for the patient and for the desk. */
export function lookWords(what: string): string {
    return what === 'opened' ? t`Opened the page` : what === 'wrong' ? t`Typed a wrong code` : what === 'letter' ? t`Read the letter` : t`Read a paper`;
}
export function doorState(d: Pick<DoorRow, 'live' | 'stopped'>): string {
    return d.live ? t`Can look now` : d.stopped === 'patient' ? t`Stopped by the patient` : d.stopped === 'codes' ? t`Closed after wrong codes` : d.stopped === 'centre' ? t`Stopped by the centre` : t`The time is over`;
}
/** Only the parts that a person reads, as plain lines: for the phone app and the website of the patient. */
export function paperLines(kind: PaperKind, body: PaperBody | null): string[] {
    if (!body) return [];
    if (kind === 'report' && 'words' in body) return [body.words, `${body.person}, ${body.registration}`];
    if (kind === 'result' && 'values' in body) return [body.test, ...body.values.map((v) => `${v.name}: ${v.value} ${v.unit}`.trim())];
    if ('implants' in body) return body.implants.map((i) => [`${i.amount} × ${i.name}`, i.batch && t`batch ${i.batch}`, i.serial && t`serial number ${i.serial}`].filter(Boolean).join(', '));
    if ('operations' in body) return body.operations.flatMap((o) => o.times.map((x) => `${o.day}, ${x.at}: ${x.name}`));
    if ('parts' in body) return [`${body.title}, ${body.day}`, ...body.parts.map((p) => `${p.title}: ${p.words}`), body.signer];
    if (kind === 'script' && 'items' in body) return body.items.map((i) => `${i.name}, ${i.quantity}. ${i.how}`);
    return [];
}
/** The number that matters first. */
export function boardHead(b: ProofBoard): { title: string; note: string } {
    const n = b.numbers;
    if (!b.work) return b.asks.length ? { title: `${b.asks.length} ${b.asks.length === 1 ? 'claim needs' : 'claims need'} a paper of you`, note: 'Release only what answers the question.' } : { title: 'Nothing waits for you', note: 'When a medical aid asks for more, it comes up here.' };
    if (n.questions) return { title: `${n.questions} ${n.questions === 1 ? 'question' : 'questions'} of medical aids`, note: 'Answer them first. They decide while they read.' };
    if (n.late) return { title: `${n.late} ${n.late === 1 ? 'is' : 'are'} too late`, note: 'Give the papers today, or call the medical aid.' };
    return n.open ? { title: `${n.open} ${n.open === 1 ? 'claim needs' : 'claims need'} papers`, note: 'The one with the least time stands first.' } : { title: 'Nobody waits for papers', note: 'When a medical aid asks for more, write it down in the claim.' };
}
