import data from '../desk.json' with { type: 'json' };
import type { Urgency } from './queue';
import type { VisitState } from './visit';

export const deskRules = data;
export type DeskKind = keyof typeof data.kinds;
export const deskKinds = data.kinds;

export interface PackVisit { id: string; patient: string; file: number; at: string; person: string; personId: string; service: string; serviceId: string; state: VisitState; number: number | null; walkIn: boolean; online: boolean; came: string | null; urgency: Urgency; /** There is a bill for this visit. */ billed: boolean }
export interface Pack {
    v: 1; person: { id: string; name: string }; centre: { name: string; address: string | null }; now: string; day: string; until: string; /** Time zone of the centre: the computer can stand on another one. */ zone: string; cash: boolean; bookings: number;
    visits: PackVisit[]; people: { id: string; name: string }[]; services: { id: string; name: string; prices: Record<string, number> }[];
}
export interface Card { first: string; last: string; birth: string; sex: string; phone: string; file: string }
interface Said { key: string; /** Order on this computer. */ seq: number; /** When it happened, by the clock of the server as well as we know it. */ at: string }
export type Tap = Said & (
    | { kind: 'arrive'; on: string }
    | { kind: 'inside' | 'done' | 'gone'; /** A visit, or the key of somebody without appointment. */ on: string }
    | { kind: 'walkin'; who: Card; service: string; person: string; urgency: Urgency; because: string; label: string }
    | { kind: 'cash'; on: string; who: Card | null; name: string; doctor: string; lines: { service: string; quantity: number }[]; expected: number; paper: string }
    | { kind: 'wish'; who: Card; service: string; person: string; part: 'any' | 'morning' | 'afternoon'; until: string }
);
export interface Double { id: string; number: number; name: string; birthDate: string; why: string; sure: boolean }
export type Answer = { state: 'done'; text: string; visit: string | null; now: string } | { state: 'stopped'; text: string } | { state: 'doubles'; list: Double[] };
/** What lies on the computer. Without an answer it waits. */
export interface Kept { tap: Tap; answer: Answer | null }

export interface DeskRow { id: string; patient: string; note: string; at: string; person: string; service: string; serviceId: string; personId: string; state: VisitState; label: string; came: string | null; urgency: Urgency; waits: boolean; online: boolean; billed: boolean }

const order: VisitState[] = ['booked', 'arrived', 'inside', 'done'];
const rank: Record<Urgency, number> = { now: 0, soon: 1, normal: 2 };
export const nameOf = (c: Card): string => `${c.first} ${c.last}`.trim();

/** Today as the desk sees it: the last list of the server, and on top of it what was tapped since. */
export function deskRows(pack: Pack, kept: Kept[]): DeskRow[] {
    const names = new Map(pack.people.map((p) => [p.id, p.name]));
    const services = new Map(pack.services.map((s) => [s.id, s.name]));
    const rows = new Map<string, DeskRow>(pack.visits.map((v) => [v.id, { id: v.id, patient: v.patient, note: `File ${v.file}`, at: v.at, person: v.person, personId: v.personId, service: v.service, serviceId: v.serviceId, state: v.state, label: v.number === null ? '' : String(v.number), came: v.came, urgency: v.urgency, waits: false, online: v.online, billed: v.billed }]));
    const same = new Map<string, string>();
    for (const { tap, answer } of [...kept].sort((a, b) => a.tap.seq - b.tap.seq)) {
        const sent = answer?.state === 'done' ? answer : null;
        if (tap.kind === 'walkin') {
            // The list of the server has this person by now.
            if (sent?.visit && rows.has(sent.visit)) { same.set(tap.key, sent.visit); continue; }
            rows.set(tap.key, { id: tap.key, patient: nameOf(tap.who), note: 'No appointment', at: '', person: names.get(tap.person) ?? 'Who is free first', personId: tap.person, service: services.get(tap.service) ?? '', serviceId: tap.service, state: 'arrived', label: tap.label, came: tap.at, urgency: tap.urgency, waits: !sent, online: false, billed: false });
        } else if (tap.kind === 'arrive' || tap.kind === 'inside' || tap.kind === 'done' || tap.kind === 'gone') {
            const row = rows.get(same.get(tap.on) ?? tap.on);
            if (!row) continue;
            if (!sent) row.waits = true;
            const to: VisitState = tap.kind === 'arrive' ? 'arrived' : tap.kind === 'gone' ? 'missed' : tap.kind;
            // Somebody at another desk may be further already.
            if (to !== 'missed' && order.indexOf(to) <= order.indexOf(row.state) && row.state !== 'missed') continue;
            row.state = to;
            if (to === 'arrived') row.came = tap.at;
        }
    }
    return [...rows.values()];
}

/** Whose turn it is: urgent first, then who came first. The computers of the centre may sort it again when they are back. */
export const deskQueue = (rows: DeskRow[]): DeskRow[] => rows.filter((r) => r.state === 'arrived').sort((a, b) => rank[a.urgency] - rank[b.urgency] || (a.came ?? '').localeCompare(b.came ?? ''));

export const priceOn = (s: Pack['services'][number], doctor: string): number | null => s.prices[doctor] ?? s.prices[''] ?? null;

export const cashWaiting = (kept: Kept[]): number => kept.reduce((sum, k) => sum + (k.tap.kind === 'cash' ? k.tap.expected : 0), 0);

/** What still has to go, oldest first. After one that needs a person, the ones that hang on it wait too. */
export function toSend(kept: Kept[]): Kept[] {
    const held = new Set(kept.filter((k) => k.answer && k.answer.state !== 'done').map((k) => k.tap.key));
    return [...kept].sort((a, b) => a.tap.seq - b.tap.seq).filter((k) => {
        if (k.answer) return false;
        if (!('on' in k.tap) || !held.has(k.tap.on)) return true;
        held.add(k.tap.key);
        return false;
    });
}

/** The list of the server is newer than the answer: then the line is not needed any more. */
export const finished = (kept: Kept[], pack: Pack): Kept[] => kept.filter((k) => k.answer?.state === 'done' && k.answer.now <= pack.now && !kept.some((o) => !(o.answer?.state === 'done') && 'on' in o.tap && o.tap.on === k.tap.key));

/** Checks what somebody typed. The server checks again. */
export function cardErrors(c: Card, today: string): Partial<Record<keyof Card, string>> {
    const e: Partial<Record<keyof Card, string>> = {};
    if (!/\p{L}/u.test(c.first)) e.first = 'Type the first name.';
    if (!/\p{L}/u.test(c.last)) e.last = 'Type the last name.';
    if (!/^\d{4}-\d\d-\d\d$/.test(c.birth) || c.birth > today || c.birth <= '1900-01-01') e.birth = 'Check the birth date. It cannot be in the future.';
    if (!['female', 'male', 'other'].includes(c.sex)) e.sex = 'Choose one.';
    if (c.phone.trim() !== '' && !/^(\+\d{10,14}|0\d{9})$/.test(c.phone.replace(/[\s().-]/g, ''))) e.phone = 'Check the number. It has 10 digits, for example 082 123 4567.';
    if (c.file.trim() !== '' && !/^\d{1,8}$/.test(c.file.trim())) e.file = 'Only the number of the file.';
    return e;
}

const easy = /^(.)\1+$|^0?1234567\d*$|^(password|sunrise|medical)\d*$/i;
export function codeError(code: string): string | null {
    if (code.length < data.codeLeast) return `Use at least ${data.codeLeast} letters or numbers.`;
    return easy.test(code) ? 'This one is easy to guess. Choose another one.' : null;
}
