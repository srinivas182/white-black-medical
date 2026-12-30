import type { NameAsk } from './lab-trial';

export interface CountryTestRow { id: string; title: string; names: string[]; source: string; by: string; mine: boolean; state: 'waits' | 'used' | 'off'; checked: { by: string; expert: string; is: string; on: string } | null }
export interface CountryTestsPage { code: string; title: string; today: string; tests: CountryTestRow[] }

export interface LocalTest { id: string; name: string; lab: string; own: boolean; /** The test of the country. Null: nobody has said it. */ link: string | null; /** The name is exactly one of the known names. A person still says yes. */ maybe: string | null; described: boolean }
export interface OtherLab { id: string; name: string; parts: { key: string; title: string; unit: string }[] }
export interface OutsideFile { id: string; lab: string; at: string; by: string; number: string; signed: string; day: string; taken: number; same: number; look: number; rows: { code: string; test: string; words: string }[] }
export interface LocalLabPage {
    country: string; today: string; month: string; reads: boolean; may: { link: boolean; read: boolean; month: boolean }; names: { id: string; title: string; names: string[] }[]; tests: LocalTest[]; labs: OtherLab[]; files: OutsideFile[];
    waits: number; missing: number; weeks: { labels: string[]; out: number[]; open: number[] };
}
/** A name, a word or a unit that this laboratory uses, and that we do not know yet. */
export type FileAsk = Omit<NameAsk, 'kind'> & { kind: 'test' | 'word' | 'unit' };

export interface MonthRow { title: string; own: number; outside: number; out: number; /** From taking the blood until a doctor could read it. The middle one. */ hours: number | null }
export interface LabMonthPage {
    month: string; title: string; over: boolean; country: string; before: string; after: string | null; rows: MonthRow[]; unnamed: number; numbers: { tests: number; out: number; hours: number | null; tubes: number; bad: number };
    labs: { name: string; own: boolean; tubes: number; tests: number; hours: number | null; bad: number }[]; reasons: { name: string; value: number }[];
}
export interface BesideValue { name: string; value: string; unit: string; low: string; high: string; flag: string }
export interface Beside { title: string; /** The laboratories use different units. */ units: boolean; rows: { id: string; day: string; lab: string; values: BesideValue[] }[] }

const plain = (words: string): string => words.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '');

/** Under which other name was it found? "" when the own name fits already, null when nothing fits. */
export function foundAs(name: string, alike: string[], typed: string): string | null {
    const want = plain(typed);
    if (want === '' || plain(name).includes(want)) return '';
    return alike.find((n) => plain(n).includes(want)) ?? null;
}

/** Every test of the country, with what our laboratories call it. Those that nobody has named come first. */
export function groups(p: Pick<LocalLabPage, 'names' | 'tests'>): { open: LocalTest[]; named: { id: string; title: string; names: string[]; tests: LocalTest[] }[] } {
    return { open: p.tests.filter((t) => t.link === null || !p.names.some((n) => n.id === t.link)).sort((a, b) => Number(b.maybe !== null) - Number(a.maybe !== null) || a.name.localeCompare(b.name)), named: p.names.map((n) => ({ ...n, tests: p.tests.filter((t) => t.link === n.id) })).filter((n) => n.tests.length > 0) };
}
export const hoursSay = (h: number | null): string => (h === null ? 'Not yet' : h < 48 ? `${h} ${h === 1 ? 'hour' : 'hours'}` : `${Math.round(h / 24)} days`);
export const rangeSay = (v: Pick<BesideValue, 'low' | 'high'>): string => (v.low && v.high ? `${v.low} to ${v.high}` : v.low ? `from ${v.low}` : v.high ? `up to ${v.high}` : 'no range written down');
export const testRowSays: Record<CountryTestRow['state'], [string, 'day' | 'money' | 'setup']> = { waits: ['Waits for a reader', 'day'], used: ['In use', 'money'], off: ['Not used any more', 'setup'] };
