import data from '../trips.json' with { type: 'json' };
import vitals from '../vitals.json' with { type: 'json' };

const of = <T>(x: unknown): T => x as T;
export type TapGroup = 'time' | 'see' | 'do';
export interface Tap { key: string; title: string; group: TapGroup; /** Needs words: nobody gives a medicine without saying which one. */ ask?: string }
export type CardReason = keyof typeof data.reasons;
export type TripEnd = keyof typeof data.ends;
export type Sex = keyof typeof data.sexes;
export const tripRules = data.rules;
export const cardReasons = data.reasons as Record<CardReason, string>;
export const withoutCard = data.withoutCard;
export const tapGroups = data.groups as Record<TapGroup, string>;
export const taps = of<Tap[]>(data.taps);
export const tripEnds = data.ends as Record<TripEnd, string>;
export const sexWords = data.sexes as Record<Sex, string>;
export const awakeWords: Record<string, string> = vitals.awake;
export const tripMeasures = data.measures.map((key) => vitals.measures.find((m) => m.key === key)!);

export interface Who { name: string; age: string; sex: Sex }
export type LineKind = 'tap' | 'values' | 'words' | 'card' | 'who' | 'to' | 'undo' | 'handed' | 'end';
export interface NewLine { key: string; kind: LineKind; body: Record<string, unknown>; at: string }
export interface TripLine { key: string; kind: LineKind; body: Record<string, unknown>; at: string; clock: string; gone: boolean; /** Came after somebody had taken over. */ late: boolean }
export interface CardOpen { allergies: string[]; medicines: string[]; illnesses: string[]; more: string; contacts: { name: string; who: string; phone: string }[]; name: string; birthDate: string; until: string }
export interface Taken { name: string; job: string; place: string; way: string; at: string }
export interface TripRow {
    id: string; number: number; state: 'on' | 'handed' | 'off'; name: string; age: string; crew: string; own: boolean; started: string; toUs: boolean; due: { at: string; minutes: number } | null; ended: string | null; taken: Taken | null; late?: boolean;
}
export interface TripPage extends TripRow { key: string; who: Who; mine: boolean; /** Number of the newest line. */ read: number; centre: string; mayTake: boolean; filed: string | null; card: CardOpen | null; lines: TripLine[] }
export interface TripBoard {
    open: TripRow[]; old: TripRow[]; numbers: { on: number; coming: number; handed: number; late: number; /** Minutes with the patient until the handover, the middle. */ whole: number | null };
    parts: { name: string; value: number }[]; weeks: { labels: string[]; values: number[] };
}
export interface TripPack { meId: string; centre: { id: string; name: string }; emergency: { title: string; number: string }[]; trips: TripPage[] }

const tapOf = (l: Pick<TripLine, 'body'>): Tap | undefined => taps.find((t) => t.key === l.body.tap);
const words = (l: Pick<TripLine, 'body'>): string => (typeof l.body.words === 'string' ? l.body.words : '');

/** Blood pressure 120/80 mmHg, Pulse 90 a minute. */
export function valueWords(values: Record<string, number | string>): string[] {
    const v = { ...values };
    const out: string[] = [];
    if (v.systolic !== undefined && v.diastolic !== undefined) { out.push(`Blood pressure ${v.systolic}/${v.diastolic} mmHg`); delete v.systolic; delete v.diastolic; }
    for (const m of vitals.measures) if (v[m.key] !== undefined) out.push(`${m.title} ${v[m.key]} ${m.unit}`);
    if (typeof v.awake === 'string') out.push(awakeWords[v.awake] ?? '');
    return out.filter(Boolean);
}

/** One line as a person reads it. */
export function lineWords(l: Pick<TripLine, 'kind' | 'body'>): string {
    if (l.kind === 'tap') return [tapOf(l)?.title ?? '', words(l)].filter(Boolean).join(': ');
    if (l.kind === 'values') return valueWords(l.body.values as Record<string, number | string>).join(', ');
    return words(l);
}

/** The next time that is not written down yet. Null: all are there. */
export function nextTime(lines: Pick<TripLine, 'kind' | 'body' | 'gone'>[]): Tap | null {
    const times = taps.filter((t) => t.group === 'time');
    const last = times.reduce((at, t, i) => (lines.some((l) => !l.gone && l.kind === 'tap' && l.body.tap === t.key) ? i : at), -1);
    return times[last + 1] ?? null;
}

export interface Handover { card: string[]; did: { clock: string; text: string }[]; saw: { clock: string; text: string }[]; /** The newest of each, and the one before. */ measured: { title: string; now: string; clock: string; before: string | null }[]; said: { clock: string; text: string }[]; times: { clock: string; text: string }[] }

/** What the next person needs first. What was taken back is not in it. */
export function handoverOf(lines: TripLine[]): Handover {
    const real = lines.filter((l) => !l.gone);
    const group = (g: TapGroup) => real.filter((l) => l.kind === 'tap' && tapOf(l)?.group === g).map((l) => ({ clock: l.clock, text: lineWords(l) }));
    const sets = real.filter((l) => l.kind === 'values').map((l) => ({ clock: l.clock, v: l.body.values as Record<string, number | string> }));
    const row = (title: string, read: (v: Record<string, number | string>) => string | null) => {
        const all = sets.flatMap((s) => { const now = read(s.v); return now === null ? [] : [{ now, clock: s.clock }]; });
        const last = all.at(-1);
        return last ? [{ title, now: last.now, clock: last.clock, before: all.at(-2)?.now ?? null }] : [];
    };
    return {
        card: real.filter((l) => l.kind === 'card').map(words), did: group('do'), saw: group('see'), times: group('time'), said: real.filter((l) => l.kind === 'words').map((l) => ({ clock: l.clock, text: words(l) })),
        measured: [
            ...row('Blood pressure', (v) => (v.systolic === undefined ? null : `${v.systolic}/${v.diastolic}`)),
            ...tripMeasures.filter((m) => !m.key.endsWith('stolic')).flatMap((m) => row(m.title, (v) => (v[m.key] === undefined ? null : `${v[m.key]} ${m.unit}`))),
            ...row('Awake', (v) => (typeof v.awake === 'string' ? (awakeWords[v.awake] ?? null) : null)),
        ],
    };
}

/** What stands on the card, for the record of the crew. */
export function cardWords(c: CardOpen): string {
    const part = (title: string, lines: string[]) => (lines.length ? `${title}: ${lines.join('; ')}.` : '');
    return ['From the emergency card, in the words of the patient.', part('Allergies', c.allergies) || 'Allergies: nothing is written.', part('Medicines', c.medicines), part('Long illnesses', c.illnesses), c.more && `Also: ${c.more}`].filter(Boolean).join('\n');
}

/* ---------- On the phone, also without internet ---------- */
/** One trip as the phone keeps it: what the server knows, and what it does not know yet. */
export interface KeptTrip { key: string; started: string; page: TripPage | null; waiting: NewLine[]; refused: { line: NewLine; why: string }[] }

/** Whole years, as text for the form. */
export function ageOn(birthDate: string, now = new Date()): string {
    const [y, m, d] = birthDate.split('-').map(Number) as [number, number, number];
    const before = now.getMonth() + 1 < m || (now.getMonth() + 1 === m && now.getDate() < d);
    return String(now.getFullYear() - y - (before ? 1 : 0));
}

const clockOf = (iso: string): string => new Date(iso).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });

/** Everything together, in the order of the taps. */
export function tripView(t: KeptTrip): { who: Who; lines: TripLine[]; state: TripRow['state']; to: { here: boolean; minutes: number | null } | null; takenBy: string | null } {
    const known = new Set(t.page?.lines.map((l) => l.key));
    const fresh = t.waiting.filter((l) => !known.has(l.key));
    const gone = new Set(fresh.filter((l) => l.kind === 'undo').map((l) => l.body.key as string));
    const lines = [...(t.page?.lines ?? []), ...fresh.filter((l) => ['tap', 'values', 'words', 'card'].includes(l.kind)).map((l) => ({ key: l.key, kind: l.kind, body: l.body, at: l.at, clock: clockOf(l.at), gone: false, late: false }))]
        .map((l) => (gone.has(l.key) ? { ...l, gone: true } : l)).sort((a, b) => Date.parse(a.at) - Date.parse(b.at));
    const last = (kind: LineKind) => fresh.filter((l) => l.kind === kind).at(-1)?.body;
    const handed = last('handed');
    const to = last('to') as { here: boolean; minutes: number | null } | undefined;
    return {
        who: (last('who') as unknown as Who | undefined) ?? t.page?.who ?? { name: '', age: '', sex: 'unknown' }, lines,
        state: t.page && t.page.state !== 'on' ? t.page.state : handed ? 'handed' : last('end') ? 'off' : 'on',
        to: to ?? (t.page ? { here: t.page.toUs, minutes: t.page.due?.minutes ?? null } : null), takenBy: t.page?.taken?.name ?? (handed ? String(handed.name) : null),
    };
}

/** Ended, and the server has everything: then it goes from the phone. */
export const mayForget = (t: KeptTrip): boolean => t.page !== null && t.page.state !== 'on' && t.waiting.length === 0 && t.refused.length === 0;

export const whoWords = (w: Who): string => [w.name || { female: 'Unknown woman or girl', male: 'Unknown man or boy', unknown: 'Unknown person' }[w.sex], w.age && `about ${w.age.replace(/^about /i, '')}`].filter(Boolean).join(', ');

/* ---------- The card, for the patient ---------- */
export type CardPart = 'allergies' | 'medicines' | 'illnesses';
export interface MyCard { allergies: string[]; medicines: string[]; illnesses: string[]; more: string; contacts: { name: string; who: string; phone: string }[]; /** Print the words too. */ paper: boolean; code: string; picture: string; changed: string }
export interface CardPerson { id: string; name: string; birthDate: string; adult: boolean; private: boolean; offers: { allergies: string[]; medicines: string[] }; card: MyCard | null; looks: { id: number; at: string; by: string | null; reason: string | null }[] }
export interface MyCards { people: CardPerson[] }
export interface NewCard { allergies: string[]; medicines: string[]; illnesses: string[]; more: string; contacts: { name: string; who: string; phone: string }[]; paper: boolean; yes: boolean; asked: boolean }
export const cardStart = (p: CardPerson): NewCard => ({ allergies: p.card?.allergies ?? [], medicines: p.card?.medicines ?? [], illnesses: p.card?.illnesses ?? [], more: p.card?.more ?? '', contacts: p.card?.contacts ?? [], paper: p.card?.paper ?? true, yes: false, asked: false });
/** 1234 5678 9012 */
export const spacedCode = (code: string): string => code.replace(/\D/g, '').replace(/(\d{4})(?=\d)/g, '$1 ');
/** Read each one before the yes. */
export const cardPoints = [
    'Whoever has the number and works with a crew or a clinic here can open the card. They cannot ask you first.',
    'They read only what stands on it. Nothing else of your passport opens.',
    'The crew may write it into its own record, and give it to the hospital.',
    'You get a message each time. You can change the number or delete the card at any time.',
];
