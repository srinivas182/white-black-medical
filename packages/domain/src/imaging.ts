import book from '../imaging.json' with { type: 'json' };

type Area = 'centres' | 'day' | 'money' | 'support' | 'control' | 'setup' | 'store';
export type ImageKind = keyof typeof book.kinds;
export type DoseKey = keyof typeof book.doses;
export type RepeatReason = keyof typeof book.repeats;
export type ImageState = 'wait' | 'plan' | 'here' | 'stop' | 'ready' | 'done' | 'off';
export interface ImageQuestion { key: string; ask: string; stops: boolean; todo: string }
export interface ImageMachine { id: string; name: string; kind: ImageKind; place: string; dapUnit: string; from: string; until: string; licence: string; licenceUntil: string | null; active: boolean }
export interface ImageExam { id: string; name: string; kind: ImageKind; minutes: number; prepare: string; sided: boolean; womb: boolean; asks: string[]; level: number | null; levelFrom: string; active: boolean }
export interface ImageRow {
    id: string; number: number; patientId: string; patient: string; age: number; exam: string; kind: ImageKind; side: string; urgent: boolean; state: ImageState;
    machineId: string | null; at: string | null; minutes: number; late: boolean; by: string; since: string;
}
export interface ImageNumbers { pictures: number; repeats: number; labels: string[]; perMonth: number[]; again: number[]; why: { name: string; value: number }[] }
export interface ImageBoard { day: string; today: string; now: string; machines: ImageMachine[]; exams: ImageExam[]; planned: ImageRow[]; /** Started before midnight, and not over on this day yet. */ before: Pick<ImageRow, 'id' | 'machineId' | 'at' | 'minutes' | 'state'>[]; waiting: ImageRow[]; stopped: ImageRow[]; numbers: ImageNumbers; accepted: boolean; may: { order: boolean; plan: boolean; take: boolean; decide: boolean; setUp: boolean; register: boolean } }

export const imageKinds = book.kinds as Record<ImageKind, { title: string; radiation: boolean; magnet: boolean; dose: DoseKey[]; main: DoseKey | null }>;
export const doses = book.doses as Record<DoseKey, { title: string; unit: string }>;
export const dapUnits = Object.keys(book.units);
export const repeatReasons = book.repeats as Record<RepeatReason, string>;
export const imageWays = book.ways;
export const imageSources = book.sources;
export const imageRules = { checkMinutes: book.checkMinutes, repeatDays: book.repeatDays, middleOf: book.middleOf, keepYears: book.keepYears, mostFiles: book.mostFiles, pregnantFrom: book.pregnantFrom, pregnantTo: book.pregnantTo };
export const examWords = (r: Pick<ImageRow, 'exam' | 'side'>): string => (r.side ? `${r.exam}, ${r.side}` : r.exam);

const states: Record<ImageState, [string, Area]> = {
    wait: ['Needs a time', 'day'], plan: ['Planned', 'setup'], here: ['Is here', 'centres'], stop: ['Stopped, a doctor decides', 'store'], ready: ['May go in', 'money'], done: ['Picture is made', 'control'], off: ['Not made', 'setup'],
};
export const imageSays = (r: Pick<ImageRow, 'state' | 'late'>): string => (r.state === 'plan' && r.late ? 'Late' : states[r.state][0]);
export const imageArea = (r: Pick<ImageRow, 'state' | 'late'>): Area => (r.state === 'plan' && r.late ? 'support' : states[r.state][1]);

/** Any "yes" or "I do not know" to a question that stops. The answer of a person who does not know is not a no. */
export const stopsNow = (asks: ImageQuestion[], said: Record<string, string>): ImageQuestion[] => asks.filter((q) => q.stops && (said[q.key] === 'yes' || said[q.key] === 'unknown'));

const minute = (t: string): number => Number(t.slice(0, 2)) * 60 + Number(t.slice(3, 5));
const clock = (m: number): string => `${String(Math.floor(m / 60)).padStart(2, '0')}:${String(m % 60).padStart(2, '0')}`;
/** Free times of a machine on one day, each quarter of an hour. `after` hides what is over already. */
export function freeTimes(m: Pick<ImageMachine, 'id' | 'from' | 'until'>, rows: Pick<ImageRow, 'machineId' | 'at' | 'minutes' | 'state'>[], length: number, after = ''): string[] {
    const taken = rows.filter((r) => r.machineId === m.id && r.at !== null && r.state !== 'off').map((r) => [minute(r.at!.slice(11)), minute(r.at!.slice(11)) + r.minutes] as const);
    const free: string[] = [];
    for (let t = minute(m.from); t + length <= minute(m.until); t += 15) if (!(after && t < minute(after)) && !taken.some(([a, b]) => t < b && t + length > a)) free.push(clock(t));
    return free;
}
export function imagingHead(b: Pick<ImageBoard, 'stopped' | 'waiting' | 'planned' | 'day' | 'today'>): { title: string; note: string } {
    if (b.stopped.length > 0) return { title: `${b.stopped.length} ${b.stopped.length === 1 ? 'person waits' : 'people wait'} for a doctor`, note: 'An answer has stopped the picture. Decide, so that nobody sits there for nothing.' };
    const urgent = b.waiting.filter((r) => r.urgent).length;
    if (urgent > 0) return { title: `${urgent} urgent ${urgent === 1 ? 'one needs' : 'ones need'} a time`, note: 'Give it the next free time.' };
    const left = b.planned.filter((r) => ['plan', 'here', 'ready'].includes(r.state)).length;
    if (left > 0) return { title: `${left} still to do${b.day === b.today ? ' today' : ''}`, note: b.waiting.length === 0 ? 'Everybody has a time.' : `${b.waiting.length} more ${b.waiting.length === 1 ? 'needs' : 'need'} a time.` };
    return b.waiting.length > 0 ? { title: `${b.waiting.length} ${b.waiting.length === 1 ? 'needs' : 'need'} a time`, note: 'Tap Give a time.' } : { title: 'Nothing is waiting', note: 'New orders come up here by themselves.' };
}

/** One picture that waits for a report. */
export interface ReadRow { id: string; number: number; patientId: string; patient: string; age: number; exam: string; kind: ImageKind; side: string; why: string; urgent: boolean; at: string; /** Since it was made. */ minutes: number; late: boolean }
export interface ReadPage {
    rows: (ReadRow & { files: number; older: number; /** "me", or the name of who reads it now. */ reader: string | null })[]; /** Cannot wait, and nobody has confirmed it. */ unheard: (ReadRow & { holder: string; since: number })[];
    last: { id: string; patient: string; exam: string; at: string; version: number; seen: boolean }[]; numbers: { waiting: number; urgent: number; late: number; oldest: number | null; /** Minutes from the picture to the report, the middle one of 30 days. */ middle: number | null };
    weeks: { labels: string[]; reports: number[]; hours: number[] }; kinds: { name: string; value: number }[]; /** Made before the list was there. */ left: number; lateHours: number; lateUrgentHours: number; bringDays: number; viewer: { practice: boolean } | null;
}
/** A signed report that a doctor still has to read. */
export interface FreshReport extends ReadRow { conclusion: string; found: string; version: number; by: string; /** Minutes since it was signed. */ since: number; /** Cannot wait, and nobody has confirmed it. */ call: boolean; holder: string; mine: boolean; hands: { name: string; why: string; at: string }[] }
export interface ReportWords { seen: string; conclusion: string; limits: string }
export interface ReportVersion extends ReportWords { compared: { id: string; words: string }[]; version: number; urgent: boolean; readOn: string; drafted: boolean; why: string | null; by: string; title: string; registration: string; at: string }
export type PictureReport = ReportVersion & { old: ReportVersion[] };
export interface OlderPicture { id: string; words: string; /** The same part of the body. */ same: boolean; files: string[]; conclusion: string | null }
export type ReadOn = keyof typeof book.report.readOn;
export const readOn = book.report.readOn as Record<ReadOn, { title: string; words: string }>;
/** Where a report can be read. "Live" is only for an ultrasound. */
export const readPlaces = (kind: ImageKind): [ReadOn, string][] => (Object.keys(readOn) as ReadOn[]).filter((k) => k !== 'live' || kind === 'sono').map((k) => [k, readOn[k].title]);

/** 45 minutes, 5 hours, 3 days: rounded down, because nobody has waited longer than it says. */
export function waitWords(minutes: number): string {
    const [n, word] = minutes < 90 ? [minutes, 'minute'] : minutes < 48 * 60 ? [Math.floor(minutes / 60), 'hour'] : [Math.floor(minutes / 1440), 'day'];
    return `${n} ${word}${n === 1 ? '' : 's'}`;
}
export const agoWords = (minutes: number): string => (minutes < 1 ? 'just now' : `${waitWords(minutes)} ago`);
export function readHead(p: Pick<ReadPage, 'rows' | 'unheard' | 'numbers'>): { title: string; note: string } {
    if (p.unheard.length > 0) return { title: p.unheard.length === 1 ? '1 finding is not confirmed' : `${p.unheard.length} findings are not confirmed`, note: 'It goes from doctor to doctor by itself. A call is faster.' };
    if (p.numbers.urgent > 0) return { title: `${p.numbers.urgent} urgent ${p.numbers.urgent === 1 ? 'picture waits' : 'pictures wait'}`, note: 'Read them first.' };
    return p.rows.length > 0 ? { title: `${p.rows.length} ${p.rows.length === 1 ? 'picture waits' : 'pictures wait'}`, note: 'The one that waits longest is on top.' } : { title: 'Everything is read', note: 'New pictures come up here by themselves.' };
}

/** What a patient reads about a picture. */
export interface MyPicture {
    link: string; id: string; who: string; centre: string; phone: string | null; title: string; side: string; day: string; again: boolean; fresh: boolean; head: 'well' | 'small' | 'talk' | null; next: 'none' | 'plan' | 'again' | 'come' | 'call' | null; nextOn: string | null; advice: string;
    lang: 'en' | 'zu' | 'xh' | 'af' | 'st' | 'nso' | 'tn' | 'ts' | 'ss' | 've' | 'nr'; by: string; /** The words of the radiologist, when the doctor lets the patient read them. */ report: { seen: string; conclusion: string; by: string; title: string } | null;
}
