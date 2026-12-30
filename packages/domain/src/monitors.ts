import rules from '../monitors.json';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';

export type SignKey = keyof typeof rules.signs;
export const signs = rules.signs as Record<SignKey, { title: string; units: string[]; low: number; high: number; steady: boolean }>;
export const signKeys = Object.keys(signs) as SignKey[];
export const gapMinutes = rules.rules.gap;

export type MonitorState = 'off' | 'stopped' | 'never' | 'silent' | 'codes' | 'clock' | 'on';
/** Minute, value, who wrote it, crossed out. */
export type Point = [string, number, 'monitor' | 'typed', boolean];
export interface SignLine { key: SignKey; title: string; unit: string; points: Point[] }
export interface Gap { from: string; till: string; minutes: number; open: boolean; monitor: string }
export interface MonitorWith { id: string; monitor: string; place: string; since: string; by: string; till: string | null; ended: string | null; wrong: boolean; sure: boolean; compared: { by: string; at: string } | null; state: MonitorState; drift: number; /** Minutes since the last number. */ quiet: number | null; last: string | null; missing: string[] }
export interface MonitorChoice { id: string; name: string; place: string; state: MonitorState; busy: string | null; out: boolean }
export interface NumbersFile {
    id: string; name: string; number: number | null; what: string; day: string; open: boolean; may: boolean; at: string; every: number; links: MonitorWith[]; signs: SignLine[]; gaps: Gap[]; monitors: MonitorChoice[];
    typed: { id: number; at: string; by: string; written: string | null; values: Partial<Record<SignKey, [string, string]>> }[]; marks: { id: string; sign: SignKey | null; since: string; till: string; words: string; by: string; undone: string | null }[];
}
export interface CodeRow { code: string; sign: SignKey | ''; unit: string }
export interface MonitorRow { id: string; name: string; place: string; serial: string; machine: string | null; service: string | null; out: boolean; state: MonitorState; heard: string | null; drift: number; codes: CodeRow[]; strange: { code: string; unit: string; why: 'code' | 'unit' }[]; keyAt: string | null; by: string; with: { id: string; name: string; since: string } | null }
export interface MonitorList { can: boolean; at: string; every: number; machines: { id: string; name: string }[]; rows: MonitorRow[]; chart: { labels: string[]; with: number[]; without: number[] } }

export const monitorLook: Record<MonitorState, { area: Area; words: string; next: string }> = {
    on: { area: 'money', words: 'Sends', next: '' },
    clock: { area: 'day', words: 'Clock is wrong', next: 'Times are put right here. Set the clock of the device all the same.' },
    codes: { area: 'day', words: 'Codes missing', next: 'Say what its codes mean. Until then nothing is kept.' },
    never: { area: 'day', words: 'Not heard yet', next: 'Put the key into the program beside the device.' },
    silent: { area: 'store', words: 'Not heard', next: 'Look at the cable, the network and the program beside it.' },
    off: { area: 'setup', words: 'No key yet', next: 'Make a key.' },
    stopped: { area: 'setup', words: 'Ended', next: '' },
};

const stamp = (at: string): number => Date.UTC(+at.slice(0, 4), +at.slice(5, 7) - 1, +at.slice(8, 10), +at.slice(11, 13), +at.slice(14, 16)) / 60_000;
/** Whole minutes from one clock time to another, also over midnight. */
export const minutesFrom = (a: string, b: string): number => stamp(b) - stamp(a);
export const clockAfter = (at: string, minutes: number): string => new Date((stamp(at) + minutes) * 60_000).toISOString().slice(11, 16);
export const spanWords = (minutes: number): string => (minutes < 1 ? 'less than a minute' : minutes === 1 ? '1 minute' : minutes < 120 ? `${minutes} minutes` : `${Math.floor(minutes / 60)} hours${minutes % 60 ? ` ${minutes % 60} min` : ''}`);
export const driftWords = (seconds: number): string => `${spanWords(Math.max(1, Math.round(Math.abs(seconds) / 60)))} ${seconds > 0 ? 'behind' : 'ahead'}`;

export type NumbersState = 'none' | 'over' | 'quiet' | 'compare' | 'missing' | 'on';
/** What somebody has to know first. Never whether a number is good or bad. */
export function numbersHead(f: Pick<NumbersFile, 'links' | 'open' | 'signs'>): { state: NumbersState; area: Area; title: string; text: string } {
    const now = f.links.filter((l) => l.till === null);
    if (!f.open && now.length === 0) return { state: 'over', area: 'setup', title: 'The operation is over', text: f.signs.length ? 'This is what came. Nothing new is added by itself.' : 'No numbers were kept.' };
    if (now.length === 0) return { state: 'none', area: 'day', title: 'No monitor is connected', text: 'Nothing is kept by itself. Connect one, or write by hand.' };
    const quiet = now.filter((l) => (l.quiet ?? 0) >= gapMinutes).sort((a, b) => (b.quiet ?? 0) - (a.quiet ?? 0))[0];
    if (quiet) return { state: 'quiet', area: 'store', title: `Nothing has come for ${spanWords(quiet.quiet ?? 0)}`, text: `Look at ${quiet.monitor} itself, and at the patient. Write by hand until it comes again.` };
    if (now.some((l) => !l.sure)) return { state: 'compare', area: 'support', title: 'Compare both screens', text: 'Is this the monitor of this patient? Only a person can say so.' };
    const missing = [...new Set(now.flatMap((l) => l.missing))];
    if (missing.length) return { state: 'missing', area: 'store', title: `Not coming now: ${missing.join(', ')}`, text: 'Look at the patient and at the cable. The other numbers still come.' };
    return { state: 'on', area: 'money', title: 'Numbers are coming in', text: 'A copy for the record, about one minute behind.' };
}

/** The newest number of each sign. Old ones are never shown as if they were now. */
export function newest(f: Pick<NumbersFile, 'signs' | 'at'>): { key: SignKey; title: string; unit: string; value: number | null; ago: number; typed: boolean }[] {
    return f.signs.flatMap((s) => {
        const last = s.points.filter((p) => !p[3]).at(-1);
        if (!last) return [];
        const ago = Math.max(0, minutesFrom(last[0], f.at));
        return [{ key: s.key, title: s.title, unit: s.unit, value: ago > (signs[s.key].steady ? gapMinutes : 15) ? null : last[1], ago, typed: last[2] === 'typed' }];
    });
}

/** From the first to the last thing that has to be seen, at least half an hour. */
export function shownTime(f: Pick<NumbersFile, 'links' | 'signs' | 'at'>): { from: string; minutes: number } {
    const all = [...f.signs.flatMap((s) => s.points.map((p) => p[0])), ...f.links.filter((l) => !l.wrong).flatMap((l) => [l.since, l.till ?? f.at])].sort();
    const from = all[0] ?? f.at;
    return { from, minutes: Math.max(30, minutesFrom(from, all.at(-1) ?? f.at)) };
}

/** Round clock times for the bottom of the picture. */
export function clockTicks(from: string, minutes: number, most: number): { at: number; words: string }[] {
    const step = [5, 10, 15, 30, 60, 120, 240, 480, 1440].find((s) => minutes / s <= most) ?? 1440;
    const first = (step - ((+from.slice(11, 13) * 60 + +from.slice(14, 16)) % step)) % step;
    return Array.from({ length: Math.floor((minutes - first) / step) + 1 }, (_, i) => first + i * step).map((at) => ({ at, words: clockAfter(from, at) }));
}

/** One line for each minute in which something stands, newest first. */
export function numberTable(lines: SignLine[]): { at: string; cells: Point[][] }[] {
    return [...new Set(lines.flatMap((s) => s.points.map((p) => p[0])))].sort().reverse().map((at) => ({ at, cells: lines.map((s) => s.points.filter((p) => p[0] === at)) }));
}

/** What the technician puts beside the program. */
export const monitorSettings = (address: string, place: string, key: string, every: number): string => JSON.stringify({ address: `${address}/api/monitors/${place}/say`, key, every }, null, 2);
