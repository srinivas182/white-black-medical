type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';

export interface RoomLimit { key: 'centres' | 'pages' | 'disk' | 'jobs' | 'lines'; title: string; todo: string; now: number | null; most: number | null; /** Percent. Null: something is missing. */ share: number | null; /** So many centres fit in by this limit alone. Null: it says nothing about centres yet. */ fits: number | null; about: string }
export interface RoomJob { job: string; /** Minutes between two starts, 0: once a day or less. */ every: number; longest: number; usual: number; runs: number; failed: number; share: number | null }
export interface RoomNumber { key: string; group: 'fixed' | 'use' | 'room'; kind: 'money' | 'number'; title: string; hint: string; value: number | null; source: string; by: string; on: string | null }
export interface RoomCost {
    /** Measured last night. */ centres: number; fullWith: number; month: { fixed: number; database: number; files: number; messages: number; total: number }; perCentre: number; whenFull: number; /** What each new centre adds. */ use: number; /** Prices that nobody has typed. */ missing: string[]; income: number | null; breakEven: number | null;
    packages: { title: string; centres: number; price: number; per: string; /** Null: so few that it would show one of them. */ cost: number | null; patients: number | null; income: number | null }[];
}
export interface RoomPage {
    cell: string; used: number; fits: number; perWeek: number; full: number; splitWeeks: number; /** Null: no new centres, so nobody can say. */ weeksLeft: number | null; limits: RoomLimit[]; jobs: RoomJob[]; sets: boolean; numbers: RoomNumber[];
    size: { day: string; centres: number; database: number; files: number | null; messages: number; tables: { name: string; bytes: number }[] } | null; days: { labels: string[]; database: number[]; centres: number[] }; cost: RoomCost | null;
}

/** "3.4 GB", "120 MB". */
export function bytesWords(bytes: number): string {
    const units = ['bytes', 'KB', 'MB', 'GB', 'TB'];
    const n = bytes < 1 ? 0 : Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));
    const value = bytes / 1024 ** n;
    return `${n === 0 || value >= 100 ? Math.round(value) : Number(value.toFixed(1))} ${units[n]}`;
}
/** "under 1 s", "42 s", "3 min 20 s". */
export function tookWords(ms: number): string {
    const s = Math.round(ms / 1000);
    if (s < 1) return 'under 1 s';
    return s < 60 ? `${s} s` : `${Math.floor(s / 60)} min${s % 60 ? ` ${s % 60} s` : ''}`;
}
export const everyWords = (minutes: number): string => (minutes === 0 ? 'Once a day' : minutes === 1 ? 'Each minute' : minutes === 60 ? 'Each hour' : `Every ${minutes} minutes`);
export const limitArea = (share: number | null, full: number): Area => (share === null ? 'control' : share >= 100 ? 'support' : share >= full ? 'day' : 'money');
export const limitWords = (share: number | null, full: number): string => (share === null ? 'Not known' : share >= 100 ? 'Reached' : share >= full ? 'Nearly reached' : 'Room left');
/** 10 000, and never on two lines. */
export const spaced = (n: number): string => String(n).replace(/\B(?=(\d{3})+$)/g, '\u00a0');
/** What decides how many centres fit in. */
export const tightest = (limits: RoomLimit[]): RoomLimit | null => [...limits].filter((l) => l.fits !== null).sort((a, b) => a.fits! - b.fits!)[0] ?? null;
/** Is it time for the next cell? In one sentence. */
export function roomHead(p: Pick<RoomPage, 'used' | 'fits' | 'weeksLeft' | 'splitWeeks'>): { area: Area; title: string; text: string } {
    if (p.used >= p.fits) return { area: 'support', title: 'This cell is full', text: 'New centres go into the next cell. If there is none, prepare it now.' };
    const left = `Room for about ${spaced(p.fits - p.used)} more ${p.fits - p.used === 1 ? 'centre' : 'centres'}`;
    if (p.weeksLeft === null) return { area: 'money', title: left, text: 'No new centre came in the last 12 weeks, so nobody can say when it is full.' };
    if (p.weeksLeft <= p.splitWeeks) return { area: 'day', title: 'Prepare the next cell now', text: `${left}. At this speed it is full in about ${p.weeksLeft} ${p.weeksLeft === 1 ? 'week' : 'weeks'}.` };
    return { area: 'money', title: left, text: `At this speed it is full in about ${p.weeksLeft} weeks. The next cell can wait.` };
}

export interface CostRow { /** Empty: all cells together. */ cell: string; title: string; limit: number | null; source: string; by: string; on: string | null; charged: number; before: number; share: number | null; /** What we count for a full month. Null: another cell. */ counted: number | null; complete: boolean; state: 'none' | 'good' | 'near' | 'over' }
export interface CostLine { id: number; cell: string; month: string; cents: number; source: string; by: string; on: string; gone: boolean; back: boolean }
export interface CostPage { month: string; warn: number; maySet: boolean; rows: CostRow[]; months: { labels: string[]; values: number[] }; choices: { key: string; title: string }[]; lines: CostLine[] }
export const costLook: Record<CostRow['state'], { area: Area; words: string }> = { none: { area: 'control', words: 'No limit' }, good: { area: 'money', words: 'Inside' }, near: { area: 'day', words: 'Nearly reached' }, over: { area: 'support', words: 'Over it' } };
/** The worst first. */
export function costHead(rows: CostRow[], warn: number): string {
    const over = rows.filter((r) => r.state === 'over');
    const near = rows.filter((r) => r.state === 'near');
    if (over.length) return `${over[0]!.title}: more than a month may cost. Nothing is switched off because of that.`;
    if (near.length) return `${near[0]!.title}: nearly at the limit. Look now, while there is time.`;
    if (rows.every((r) => r.state === 'none')) return 'Say what a month may cost. Without a limit nobody gets a message.';
    return `Inside the limits. The person on call gets a message at ${warn} percent.`;
}
