import type { AllergyNote } from './hospital-day';
import type { FormKey, Prescriber, Schedule } from './script';
import type { SpecialPatient } from './specialists';
import { t } from './words';
import book from '../wards.json' with { type: 'json' };

export type MedicineWay = keyof typeof book.medicine.ways;
export type HomeSource = keyof typeof book.medicine.sources;
export type RiskKind = keyof typeof book.medicine.risks;
export const medicineWays = book.medicine.ways as Record<MedicineWay, string>;
export const homeSources = book.medicine.sources as Record<HomeSource, string>;
export const riskTitles = book.medicine.risks as Record<RiskKind, string>;
export const riskKinds = Object.keys(riskTitles) as RiskKind[];
export const mostMedicineLines: number = book.medicine.mostLines;
export const mostRiskParts: number = book.medicine.mostParts;
/** These need a number beside them. */
export const riskNumber = (k: RiskKind): boolean => k === 'many' || k === 'older' || k === 'younger';

export type HourKind = 'times' | 'once' | 'need';
export interface MedicineHours { kind: HourKind; at: string[]; why: string; most: number | null; gap: number | null }
export interface MedicineWords { name: string; strength: string; form: FormKey; amount: string; spelled: string; way: MedicineWay; schedule: Schedule; hours: MedicineHours; words: string }
export type CheckState = 'new' | 'fine' | 'ask' | 'dose' | 'stop' | 'again';
export type TalkKind = 'fine' | 'ask' | 'dose' | 'stop';
export interface MedicineTalk { id: string; kind: TalkKind; words: string | null; source: string | null; by: string; at: string; end: { as: 'said' | 'done' | 'no' | 'back'; words: string | null; by: string; at: string } | null }
export interface StayMedicine extends MedicineWords {
    id: string; from: string; until: string | null; by: string; mine: boolean; at: string; /** practice: a test service, counts for nobody. fits: we checked the signature. */ signed: { way: 'paper' | 'service' | 'practice'; by: string | null; fits: boolean };
    state: CheckState; /** Words that stand in the allergies too. */ same: string[]; talks: MedicineTalk[]; /** There was another line before it. */ before: boolean; end: { by: string; at: string; words: string } | null;
}
export type Moment = 'in' | 'move' | 'out';
export type ListAnswer = 'go' | 'changed' | 'stopped' | 'new';
export interface HomeMedicine { id: string; name: string; strength: string; how: string; source: HomeSource; by: string; at: string }
export interface PairRow { home: HomeMedicine | null; medicine: string | null; answer: { is: ListAnswer; words: string | null; doctor: string; by: string; at: string } | null }
export interface Told { words: string; name: string; strength: string; how: string; source: HomeSource; day: string }
export interface Risk { points: number; why: { words: string; points: number }[] }
export type LineState = ListAnswer | 'now';
export interface PatientLine { state: LineState; name: string; how: string; for: string }
export interface PatientList { id: string; kind: 'now' | 'home'; lines: PatientLine[]; by: string; at: string; /** The ward changed something afterwards. */ old: boolean }
export interface DraftLine extends PatientLine { home: string | null; medicine: string | null }
export interface MedicineCan { order: boolean; check: boolean; compare: boolean; risks: boolean; sign: boolean }

export interface MedicineRow { id: string; name: string; place: string | null; ward: string; medicines: number; open: number; /** Minutes since the oldest one waits. */ since: number | null; asks: number; mine: number; needs: Moment | null; allergy: boolean; risk: Risk | null; first: boolean }
export interface MedicineBoard { at: string; me: string; elsewhere: number; rows: MedicineRow[]; rule: { name: string; signed: string; day: string } | null; drafts: number; chart: { labels: string[]; fine: number[]; asked: number[] }; middle: number | null; can: MedicineCan }
export interface MedicineSheet {
    id: string; open: boolean; ready: boolean; patient: SpecialPatient; place: string | null; today: string; at: string; allergies: AllergyNote[]; medicines: StayMedicine[]; before: StayMedicine[]; risk: Risk | null; needs: Moment | null; phase: 'in' | 'out'; rows: PairRow[]; gone: (HomeMedicine & { why: string })[];
    compared: { moment: Moment; source: HomeSource; lines: number; differences: number; by: string; at: string }[]; told: Told[]; doctors: { id: string; name: string }[]; list: PatientList | null; draft: { kind: 'now' | 'home'; lines: DraftLine[] } | null; can: MedicineCan;
    sign: { me: Prescriber | null; ends: string | null; signer: { title: string; practice: boolean } | null; checker: string | null; address: boolean } | null;
}
export interface RiskPart { kind: RiskKind; points: number; from: number | null; words: string[] }
export interface RiskRule { id: string; name: string; source: string; parts: RiskPart[]; first: number; by: string; mine: boolean; at: string; signed: { by: string; as: string; at: string } | null }
export interface RiskPage { me: string; can: { write: boolean; sign: boolean }; rules: RiskRule[] }
export interface MyMedicineRow { id: string; who: string; self: boolean; centre: string; inside: boolean; list: PatientList }
export interface MyMedicinePage { rows: MyMedicineRow[] }

const and = (list: string[]): string => list.length < 2 ? list.join('') : `${list.slice(0, -1).join(', ')} and ${list.at(-1)}`;
/** When, in words. The figures are those that the doctor typed. */
export function hourWords(h: MedicineHours): string {
    if (h.kind === 'times') return `Each day at ${and(h.at)}`;
    if (h.kind === 'once') return `Once, at ${h.at[0]}`;
    return `Only when needed: ${h.why}. At most ${h.most} ${h.most === 1 ? 'time' : 'times'} in 24 hours${h.gap ? `, with ${h.gap} ${h.gap === 1 ? 'hour' : 'hours'} between` : ''}`;
}
/** One line to read aloud before signing. */
export const orderWords = (m: Pick<MedicineWords, 'amount' | 'way' | 'hours'>): string => `${m.amount}, ${medicineWays[m.way].toLowerCase()}. ${hourWords(m.hours)}`;
/** For the list of the patient. A person reads it and makes it simpler. */
export function patientHow(m: Pick<MedicineWords, 'amount' | 'hours'>): string {
    if (m.hours.kind === 'need') return `${m.amount} when you need it. At most ${m.hours.most} ${m.hours.most === 1 ? 'time' : 'times'} in 24 hours`;
    return m.hours.kind === 'once' ? `${m.amount}, once at ${m.hours.at[0]}` : `${m.amount} at ${and(m.hours.at)}`;
}

export const checkWords: Record<CheckState, { words: string; area: 'day' | 'money' | 'control' | 'store' }> = {
    new: { words: 'Not looked at', area: 'day' }, again: { words: 'Look once more', area: 'day' }, fine: { words: 'Looked at', area: 'money' }, ask: { words: 'Question to the doctor', area: 'control' }, dose: { words: 'Another dose proposed', area: 'control' }, stop: { words: 'Asked to stop it', area: 'store' },
};
export const talkWords: Record<TalkKind, string> = { fine: 'Looked at', ask: 'Question', dose: 'Proposes another dose', stop: 'Asks to stop it' };
export const endWords: Record<'said' | 'done' | 'no' | 'back', string> = { said: 'Answer', done: 'Done', no: 'No', back: 'Taken back' };
export const waits = (s: CheckState): boolean => s === 'new' || s === 'again';
export const asksDoctor = (s: CheckState): boolean => s === 'ask' || s === 'dose' || s === 'stop';

export const momentWords: Record<Moment, { title: string; text: string }> = {
    in: { title: 'Compare: coming in', text: 'What did this person take at home, and what does the hospital give?' }, move: { title: 'Compare: another ward', text: 'This person has moved. Look at both lists once more.' }, out: { title: 'Compare: going home', text: 'What does this person take at home from now on?' },
};
/** The same answer means something else before going home. */
export const answerWords = (a: ListAnswer, phase: 'in' | 'out'): string => (phase === 'in' ? { go: 'Goes on here', changed: 'Goes on, changed', stopped: 'Not given here', new: 'New in hospital' } : { go: 'Take on at home', changed: 'Take on, changed', stopped: 'Do not take at home', new: 'New for home' })[a];
/** What fits this line. */
export function answersFor(r: Pick<PairRow, 'home' | 'medicine'>, phase: 'in' | 'out'): ListAnswer[] {
    if (r.home === null) return phase === 'out' ? ['new', 'stopped'] : ['new'];
    return r.medicine === null ? (phase === 'out' ? ['go', 'changed', 'stopped'] : ['stopped', 'changed', 'go']) : ['go', 'changed', 'stopped'];
}

/** The same word in medicine and allergy always first. Then the points of the hospital, then whoever waits longest. */
export const medicineOrder = (rows: MedicineRow[]): MedicineRow[] => [...rows].sort((a, b) => {
    const [x, y] = [a, b].map((r) => (r.open > 0 ? 1 : 0)) as [number, number];
    return Number(b.allergy && y > 0) - Number(a.allergy && x > 0) || y - x || (b.risk?.points ?? 0) - (a.risk?.points ?? 0) || (b.since ?? 0) - (a.since ?? 0) || Number(b.needs !== null) - Number(a.needs !== null);
});
export function medicineHead(b: Pick<MedicineBoard, 'rows' | 'can'>): { title: string; text: string } {
    const mine = b.rows.reduce((n, r) => n + r.mine, 0);
    const open = b.rows.reduce((n, r) => n + r.open, 0);
    const lists = b.rows.filter((r) => r.needs).length;
    const text = lists === 0 ? 'All lists from home are compared.' : `${lists} ${lists === 1 ? 'list' : 'lists'} from home ${lists === 1 ? 'waits' : 'wait'} to be compared.`;
    if (b.can.order) return { title: mine === 0 ? 'No question of the pharmacist to you' : mine === 1 ? 'The pharmacist has a question to you' : `${mine} questions of the pharmacist to you`, text };
    const alarm = b.rows.filter((r) => r.allergy && r.open > 0).length;
    if (alarm > 0) return { title: alarm === 1 ? 'One patient: the same word in medicine and allergy' : `${alarm} patients: the same word in medicine and allergy`, text: `Look there first. ${text}` };
    return { title: open === 0 ? 'Every medicine has been looked at' : open === 1 ? 'One medicine to look at' : `${open} medicines to look at`, text };
}
export const waitWords = (minutes: number): string => minutes < 1 ? 'less than a minute' : minutes < 60 ? `${minutes} min` : minutes < 48 * 60 ? `${Math.floor(minutes / 60)} h ${minutes % 60} min` : `${Math.floor(minutes / 1440)} days`;
export const riskPart = (p: RiskPart): string => p.kind === 'words' ? `A medicine with one of these words: ${p.words.join(', ')}` : p.kind === 'many' ? `At least ${p.from} medicines` : p.kind === 'older' ? `${p.from} years or older` : p.kind === 'younger' ? `Younger than ${p.from} years` : riskTitles[p.kind];

/** In the language of the patient. */
export const lineWords = (s: LineState): string => ({ go: t`As before`, changed: t`Changed`, new: t`New`, stopped: t`Do not take it any more`, now: t`In hospital` })[s];
export const takes = (l: PatientList): PatientLine[] => l.lines.filter((x) => x.state !== 'stopped');
export const leaves = (l: PatientList): PatientLine[] => l.lines.filter((x) => x.state === 'stopped');
export function listHead(l: PatientList): { title: string; text: string } {
    const n = takes(l).length;
    const other = l.lines.filter((x) => x.state === 'changed' || x.state === 'new').length;
    if (l.kind === 'now') return { title: n === 1 ? t`You get one medicine in hospital` : t`You get ${n} medicines in hospital`, text: t`The ward gives them to you. Take nothing from home beside them without asking.` };
    return { title: n === 0 ? t`You take no medicine at home` : n === 1 ? t`You take one medicine at home` : t`You take ${n} medicines at home`, text: other === 0 ? t`Nothing is new or changed.` : other === 1 ? t`One is new or changed. Read it well.` : t`${other} are new or changed. Read them well.` };
}
