import data from '../ward-lead.json' with { type: 'json' };
import type { SpecialPatient } from './specialists';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const aheadHours: number = data.rules.aheadHours;
export const leadRoles: Record<string, string> = { 'ward-nurse': 'Ward nurse', nurse: 'Nurse', midwife: 'Midwife', 'ward-manager': 'Ward manager', 'clinical-associate': 'Clinical associate', 'emergency-nurse-and-doctor': 'Emergency nurse and doctor' };

export interface BedRisk { root: string; name: string; todo: string[]; words: string; by: string; at: string; /** The hour until which somebody looks again. */ due: string | null; late: boolean }
export interface LeadPerson { id: string; name: string; place: string | null; ward: string; wardId: string | null; level: { key: string; name: string; by: string; at: string; /** Longer ago than the hospital wants. */ old: boolean } | null; risks: BedRisk[]; allergies: string[]; score: { total: number; call: boolean; at: string } | null; late: number; wishes: number; may: boolean }
export interface LeadShift {
    ward: string; shift: string; name: string; day: string; from: string; until: string; now: boolean; /** What the ward always needs. */ always: number | null; /** What the people who lie here now need. Null: no numbers. */ byPeople: number | null; need: number | null; there: number; missing: number; spare: number; people: number; /** Nobody has said how much care they need. */ unknown: number;
    who: { id: string; name: string; leads: boolean; counts: boolean; absent: boolean }[]; asked: number; notes: { id: number; words: string; by: string; at: string }[];
}
export interface LeadSupply { id: string; name: string; ward: string; low: { name: string; left: number; least: number | null; unit: string; coming: number }[]; soon: number; bad: number; coming: number }
export interface LeadBoard {
    at: string; elsewhere: number; wards: { id: string; name: string }[]; levels: { key: string; name: string }[] | null; risks: number; people: LeadPerson[]; shifts: LeadShift[]; week: Record<string, { labels: string[]; there: number[]; missing: number[] }>; /** Null: not here. */ supplies: LeadSupply[] | null; can: { lead: boolean; grade: boolean; rules: boolean; report: boolean };
}
export interface LeadAsk { ward: { id: string; name: string }; shift: { id: string; name: string }; day: string; from: string; until: string; team: { id: string; name: string; phone: string; /** Hours of rest, when they are short. */ before: number | null; after: number | null; /** Hours planned in this week. */ week: number; said: { kind: 'asked' | 'yes' | 'no'; at: string } | null }[] }
export interface StayRisksPage { open: boolean; patient: SpecialPatient; row: LeadPerson; levels: { key: string; name: string; words: string }[] | null; known: { root: string; name: string; todo: string[] }[]; steps: { id: number; kind: 'level' | 'on' | 'look' | 'off'; what: string; words: string | null; by: string; at: string }[]; can: { grade: boolean } }
export interface LeadRuleRow { id: string; kind: 'care' | 'risk'; root: string; body: { levels?: { key: string; name: string; words: string; per: Record<string, number> }[]; roles?: string[]; again: number | null; name?: string; todo?: string[] }; by: string; byId: string; at: string; signed: { by: string; at: string } | null }
export interface LeadRulesPage { me: string; can: { write: boolean; sign: boolean }; shifts: { id: string; name: string }[]; most: { levels: number; todo: number; per: number; again: number }; rules: LeadRuleRow[] }

const people = (n: number) => (n === 1 ? '1 person' : `${n} people`);
const nurses = (n: number) => (n === 1 ? '1 nurse' : `${n} nurses`);

/** What stands on a shift. "Safe" is a word that this page never says. */
export function shiftLook(s: LeadShift): { area: Area; words: string } {
    if (s.need === null) return { area: 'control', words: 'No number yet' };
    if (s.missing > 0) return { area: 'store', words: `${s.missing} missing` };
    if (s.unknown > 0) return { area: 'day', words: `${people(s.unknown)} without a level` };
    return { area: 'money', words: s.spare > 0 ? `${s.spare} more than the number` : 'As many as the number' };
}

/** Why the number is what it is, in one line. */
export function needWords(s: LeadShift): string {
    if (s.need === null) return 'Your hospital has not written a number for this shift.';
    const parts = [s.always !== null && `the ward always needs ${s.always}`, s.byPeople !== null && s.people > s.unknown && `for the ${people(s.people - s.unknown)} here now it needs ${s.byPeople}`].filter(Boolean);
    return parts.length === 0 ? '' : `${parts.join(', ')}.`.replace(/^./, (c) => c.toUpperCase());
}

export const riskLate = (p: LeadPerson): number => p.risks.filter((r) => r.late).length;
/** Something waits at this bed: a call, a risk to look at again, or a task that is late. */
export const wants = (p: LeadPerson): boolean => !!p.score?.call || riskLate(p) > 0 || p.late > 0;
const weight = (p: LeadPerson) => (p.score?.call ? 0 : riskLate(p) > 0 ? 1 : p.late > 0 ? 2 : p.risks.length > 0 ? 3 : 4);
export const bedOrder = (all: LeadPerson[]): LeadPerson[] => [...all].sort((a, b) => weight(a) - weight(b) || (a.place ?? '').localeCompare(b.place ?? '', undefined, { numeric: true }));

export function leadHead(shifts: LeadShift[], all: LeadPerson[]): { state: 'good' | 'look' | 'bad'; title: string; text: string } {
    const now = shifts.filter((s) => s.now).reduce((n, s) => n + s.missing, 0);
    const later = shifts.filter((s) => !s.now).reduce((n, s) => n + s.missing, 0);
    const beds = all.filter(wants).length;
    if (now > 0) return { state: 'bad', title: `${nurses(now)} missing now`, text: 'See who can come, or write down what you decided.' };
    if (beds > 0) return { state: 'look', title: beds === 1 ? 'One bed needs somebody' : `${beds} beds need somebody`, text: 'They stand on top of the list.' };
    if (later > 0) return { state: 'look', title: `${nurses(later)} missing in the next shifts`, text: 'There is still time to ask.' };
    if (shifts.some((s) => s.need === null) || shifts.length === 0) return { state: 'look', title: 'Some numbers are not written yet', text: 'Without a number nobody sees a gap here.' };
    return { state: 'good', title: 'Nothing is open on this page', text: 'The page only counts. You see the ward.' };
}

/** How many people have each level, for the chart. */
export const byLevel = (levels: LeadBoard['levels'], all: LeadPerson[]): { name: string; value: number }[] => [...(levels ?? []).map((l) => ({ name: l.name, value: all.filter((p) => p.level?.key === l.key).length })), { name: 'Not said yet', value: all.filter((p) => !p.level).length }];

/** Facts for whoever plans. No advice: how much rest is enough stands in the law and in the contract. */
export const restWords = (m: LeadAsk['team'][number]): string => [m.before !== null && (m.before === 0 ? 'Works right before it' : `${m.before} hours of rest before it`), m.after !== null && (m.after === 0 ? 'works right after it' : `${m.after} hours of rest after it`), `${m.week} hours planned that week`].filter(Boolean).join(', ').replace(/^./, (c) => c.toUpperCase());
