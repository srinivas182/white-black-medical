import book from '../watch.json' with { type: 'json' };

export type Level = 'now' | 'day';
export interface AlarmLine {
    id: string; kind: string; title: string; words: string; level: Level; todo: string[];
    began: string; minutes: number; takenBy: string | null; mine: boolean; takenAfter: number | null; ended: string | null; lesson: string | null;
    calls: { name: string; at: string; arrived: boolean }[]; notes: { by: string; words: string; at: string }[];
    /** Only for the call of a hospital. */ hospital: { by: string; phone: string; words: string; real: boolean; /** Minutes until the hospital was called back. */ back: number | null } | null;
}
export interface WatchCheck { key: string; title: string; ok: boolean; words: string }
export interface DutyWeek { start: string; first: string | null; second: string | null; firstId: string | null; secondId: string | null; now: boolean }
export interface CellLine {
    name: string; title: string; own: boolean; test: boolean; address: string | null; version: string | null;
    state: 'works' | 'trouble' | 'silent' | 'waiting'; used: number | null; room: number | null; alarms: number; seen: string | null; samePhones: boolean;
    country: string | null; place: string | null; /** Weeks until it is full. */ weeks: number | null; /** Its setup came to the end. */ setup: boolean | null; /** Only for this group. */ only: string | null; backup: string | null; /** Null: an older program does not say it. */ backupFresh: boolean | null;
}
/** Where the next centre should go. Null: nowhere. */
export interface NextPlace { cell: string | null; title: string; own: boolean; address: string | null; why: string; not: { title: string; why: string }[]; /** This cell is promised to a group, and a yes does not help. */ never: boolean }
export interface WatchPage {
    open: AlarmLine[]; toExplain: AlarmLine[]; past: AlarmLine[]; checks: WatchCheck[];
    now: DutyWeek; weeks: DutyWeek[]; people: { id: string; name: string; role: string; nights: number }[]; mayPlan: boolean;
    good: { share: number | null; minutes: number; bad: number; missing: number }; answered: number | null; perWeek: number;
    hours: { labels: string[]; errors: number[]; slow: number[]; pages: number[] }; kinds: { name: string; value: number }[]; cells: CellLine[];
    /** Calls of hospitals in the last 6 months, in minutes until somebody had them. */ nights: { real: number; practised: number; half: number | null; back: number | null; chart: { labels: string[]; night: number[]; day: number[] } };
}

export const watchAim = book.aim;
/** Never rounded up: 99.96 is not 100. */
export const goodShare = (share: number | null): string => (share === null ? 'None yet' : `${(Math.floor(share * 100) / 100).toFixed(2).replace(/\.?0+$/, '')}%`);
/** Minutes that may be bad in 30 days, when the aim is reached exactly. */
export const badMinutesAllowed = (days = 30): number => Math.floor((days * 1440 * (100 - book.aim)) / 100);
export const ago = (minutes: number): string => (minutes < 1 ? 'now' : minutes < 60 ? `${minutes} min` : minutes < 1440 ? `${Math.floor(minutes / 60)} h` : `${Math.floor(minutes / 1440)} ${minutes < 2880 ? 'day' : 'days'}`);

/** What stands on top: the worst first. */
export function watchHead(p: Pick<WatchPage, 'open' | 'toExplain' | 'now' | 'checks'>): { title: string; note: string; state: 'bad' | 'look' | 'good' } {
    const free = p.open.filter((a) => a.takenBy === null);
    if (free.length > 0) return { title: free.length === 1 ? free[0]!.title : `${free.length} alarms wait for you`, note: free.length === 1 ? 'Nobody has taken it yet.' : 'Take one, so that the others know.', state: 'bad' };
    if (p.open.length > 0) return { title: `${p.open[0]!.takenBy} is on it`, note: `${p.open.length === 1 ? p.open[0]!.title : `${p.open.length} alarms are open, all are taken`}.`, state: 'look' };
    if (p.now.first === null) return { title: 'Nobody is on call this week', note: 'An alarm goes to all super admins until somebody is planned.', state: 'look' };
    if (p.toExplain.length > 0) return { title: 'It works again', note: 'Write down what it was, so that it does not come back.', state: 'look' };
    const bad = p.checks.filter((c) => !c.ok).length;
    if (bad > 0) return { title: `${bad} ${bad === 1 ? 'check is' : 'checks are'} not fine`, note: 'No alarm yet. The program looks again each minute.', state: 'look' };
    return { title: 'Everything works', note: `${p.now.first} is on call this week.`, state: 'good' };
}
