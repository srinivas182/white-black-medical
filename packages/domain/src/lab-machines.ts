import data from '../lab-machines.json' with { type: 'json' };
import type { Tube } from './lab';

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export type TalkWay = keyof typeof data.ways;
export type LinkState = 'off' | 'stopped' | 'never' | 'silent' | 'trouble' | 'quiet' | 'on';
export const talkWays = data.ways;
export const samplePlaces = data.samplePlaces;
export const fileColumns = data.columns as Record<'sample' | 'code' | 'value' | 'unit' | 'flag', string>;

export interface Reason { key: string; words: string; next: string; /** It can never be confirmed. */ hard: boolean }
export interface SayValue { code: string; value: string; unit: string; /** The sign of the machine. */ flag: string; words: string; /** Our own value. Empty: unknown. */ key: string; name: string; why: string }
export interface SayRow {
    id: string; machine: string; machineId: string; /** The machine has a good check now. */ right: boolean; sample: string; rows: SayValue[]; came: string; waits: number; reasons: Reason[]; hard: boolean; /** Something has to be typed as well. */ open: boolean;
    work: string | null; version: number; test: string; patient: string; tube: Tube | null; urgent: boolean; /** What a person typed before, by the key of the value. */ typed: Record<string, string>;
}
export interface LinkSide { state: LinkState; beat: string | null; lastMessage: string | null; queue: number; trouble: string }
export interface ControlRow { machine: string; name: string; say: string; came: string; missing: string[]; hard: Reason | null; soft: boolean; outside: boolean; values: { key: string; name: string; unit: string; low: string; high: string; value: string }[] }
export interface TalkPage {
    rows: SayRow[]; controls: ControlRow[]; machines: ({ id: string; name: string; right: boolean } & LinkSide)[]; days30: number;
    numbers: { /** Percent. Null: no result yet. */ share: number | null; waits: number; away: number; silent: number; minutes: number | null };
    days: { labels: string[]; machine: number[]; hand: number[] }; why: { name: string; value: number }[]; may: { take: boolean; setUp: boolean };
}
export interface WorkTalk { says: SayRow[]; /** By the number of the version. */ from: Record<string, { machine: string; changed: boolean; at: string; values: Record<string, string> }> }
export interface CodeLine { code: string; /** Empty: not used here. */ test: string; part: string; unit: string }
export interface ControlLine { sample: string; code: string; level: string; unit: string }
export interface LinkPage extends LinkSide {
    id: string; name: string; active: boolean; levels: { key: string; name: string; unit: string; low: string; high: string }[]; way: TalkWay | ''; sampleAt: string; columns: Partial<Record<keyof typeof fileColumns, string>>; plain: string; quietHours: number | null;
    codes: (CodeLine & { ours: string })[]; controls: ControlLine[]; keyAt: string | null; tests: { id: string; name: string; parts: { key: string; name: string; unit: string }[] }[]; /** Came in, and nobody has explained them. */ seenCodes: { code: string; unit: string }[]; seenControls: { sample: string; code: string; unit: string }[];
    address: string; messages: { id: string; at: string; size: number; cut: boolean; /** Null: only for the laboratory. */ text: string | null }[];
}

export type SayStep = 'confirm' | 'look' | 'wait' | 'hand';
/** What a person can do with it. A machine without a good check comes first, but only where nothing else is in the way. */
export const sayStep = (r: SayRow): SayStep => (r.hard ? 'hand' : !r.right ? 'wait' : r.reasons.length ? 'look' : 'confirm');
export const sayWords: Record<SayStep, [Area, string]> = { confirm: ['money', 'Ready to confirm'], look: ['day', 'Look first'], wait: ['day', 'Waits for the check'], hand: ['support', 'Does not fit'] };
export type SayFilter = 'all' | SayStep;
export const pickSays = (rows: SayRow[], f: SayFilter): SayRow[] => rows.filter((r) => f === 'all' || sayStep(r) === f);
/** Reading it again helps only when somebody has changed something here. */
export const canReadAgain = (r: SayRow): boolean => r.reasons.some((x) => ['here', 'code', 'level', 'unit', 'other', 'test', 'unread', 'sample'].includes(x.key));

/** Never only a colour. "since" comes ready to read. */
export function linkSays(m: LinkSide, when: (at: string) => string): { area: Area; pill: string; words: string } {
    const last = m.lastMessage ? `Last message ${when(m.lastMessage)}` : 'No message yet';
    const queue = m.queue ? `. ${m.queue} still wait on the computer there` : '';
    switch (m.state) {
        case 'on': return { area: 'money', pill: 'Sends', words: last + queue };
        case 'quiet': return { area: 'day', pill: 'Quiet', words: `${last}. That is longer than usual here` };
        case 'silent': return { area: 'support', pill: 'Silent', words: `Nothing heard since ${when(m.beat!)}. Look at the computer beside it, and type by hand` };
        case 'trouble': return { area: 'support', pill: 'Trouble', words: `${m.trouble}${queue}. Type by hand until it is repaired` };
        case 'never': return { area: 'day', pill: 'Not heard yet', words: 'The key is made. Now start the program beside the machine' };
        case 'stopped': return { area: 'control', pill: 'Ended', words: 'Its key is ended. Results are typed by hand' };
        default: return { area: 'control', pill: 'By hand', words: 'It does not send. Results are typed by hand' };
    }
}

const tidy = (v: string) => v.replace(',', '.').replace(/\s/g, '');
/** Values where the person and the machine say something different. 5.40 and 5.4 are the same. */
export function different(values: { key: string; name: string; value: string }[], machine: Record<string, string>): { name: string; here: string; machine: string }[] {
    const same = (a: string, b: string) => tidy(a) === tidy(b) || (tidy(a) !== '' && tidy(b) !== '' && Number(tidy(a)) === Number(tidy(b)));
    return values.filter((v) => machine[v.key] !== undefined && !same(v.value, machine[v.key]!)).map((v) => ({ name: v.name, here: v.value, machine: machine[v.key]! }));
}

/** For the file of the small program. The number and the folder are filled in on the computer there. */
export const settingsText = (p: Pick<LinkPage, 'address' | 'name' | 'way'>, key: string): string => JSON.stringify({ address: p.address, machines: [{ name: p.name.replace(/[^\w -]/g, '').slice(0, 40) || 'Machine', key, way: p.way, ...(p.way === 'file' ? { folder: 'C:/results' } : { listen: 4001 }) }] }, null, 2);
