import data from '../ambulances.json' with { type: 'json' };

type Area = 'day' | 'centres' | 'store' | 'money' | 'support' | 'control' | 'setup';
export const ambulanceRules = data.rules;
export type Level = 'planned' | 'intermediate' | 'advanced';
export type Need = keyof typeof data.can;
export type AskState = 'asked' | 'taken' | 'way' | 'there' | 'left' | 'arrived' | 'handed' | 'off';
export const levels = data.levels as { key: Level; title: string; note: string }[];
export const needs = data.can as Record<Need, string>;
export const noWords = data.no as Record<string, string>;
export const backWords = data.back as Record<string, string>;
export const offWords = data.off as Record<string, string>;

export interface EmergencyNumber { title: string; number: string }
export interface AmbulanceSpot { name: string; /** Null: only during the trip, because it can be a home. */ address: string | null; point: { lat: number; long: number } | null }
export interface AmbulanceRow {
    id: string; number: number; state: AskState; from: AmbulanceSpot; to: AmbulanceSpot; level: Level; can: Need[]; /** Null: as soon as possible. */ for: string | null; at: string; /** Since it was asked. */ minutes: number;
    service: string | null; team: string | null; /** As the service typed it. Below zero: over. */ come: { at: string; minutes: number } | null; ended: string | null; why: string | null;
}
export interface AmbulanceBoard {
    at: string; emergency: EmergencyNumber[]; keeps: boolean; services: number; open: (AmbulanceRow & { name: string; asked: { all: number; no: number } })[]; old: (AmbulanceRow & { name: string })[];
    parts: { name: string; value: number }[]; weeks: { labels: string[]; done: number[]; off: number[] };
}
export interface AmbulancePlace { id: string; name: string; address: string; lat: number | null; long: number | null }
export interface AmbulanceForm { emergency: EmergencyNumber[]; now: string; me: { name: string; phone: string }; services: { id: string; name: string }[]; places: AmbulancePlace[]; patient: { file: number; name: string; born: string } | null }
export interface AmbulanceStep { id: number; kind: 'asked' | 'taken' | 'no' | 'back' | 'team' | 'way' | 'there' | 'left' | 'arrived' | 'handed' | 'off' | 'said' | 'read'; side: 'centre' | 'service'; by: string | null; service: string | null; words: string | null; at: string }
export interface AmbulancePerson { who: { name: string; born: string | null }; words: string; call: { name: string; phone: string } }
export interface AmbulanceOne extends AmbulanceRow, AmbulancePerson { emergency: EmergencyNumber[]; patient: string | null; sends: { name: string; phone: string; state: 'open' | 'no' | 'taken' | 'gone' | 'ended' }[]; near: { km: number; minutes: number } | null; steps: AmbulanceStep[] }
export interface AmbulanceLinkRow { id: string; name: string; service: string | null; phone: string | null; person: string; licence: string; ended: boolean; state: 'invited' | 'old' | 'on' | 'stopped'; trips: number }
export interface AmbulanceKeep { today: string; places: AmbulancePlace[]; links: AmbulanceLinkRow[] }

export interface Team { id: string; name: string; level: Level; can: Need[]; state: 'free' | 'busy' | 'off'; /** Minutes since it shared its place. */ spot: number | null }
export interface RankedTeam extends Team { fits: 'yes' | 'busy' | 'off' | 'cannot'; /** In a straight line. */ km: number | null; chosen: boolean }
export type SendState = 'open' | 'no' | 'taken' | 'gone' | 'ended';
export interface RideRow extends AmbulanceRow { is: SendState; created: string; centre: string; teams: RankedTeam[] }
export interface RoomPage { at: string; room: boolean; emergency: EmergencyNumber[]; open: RideRow[]; mine: RideRow[]; old: RideRow[]; numbers: { free: number; on: number; done: number; no: number; gone: number }; team: Team | null }
export interface RidePage extends Omit<RideRow, 'teams'> { emergency: EmergencyNumber[]; room: boolean; /** Only during the trip. */ person: AmbulancePerson | null; steps: AmbulanceStep[]; teams: RankedTeam[] }
export interface CrewPage { me: string; teams: (Team & { crew: string[] })[]; people: { id: string; name: string; role: 'room' | 'crew'; team: string | null; state: 'active' | 'invited' | 'old' }[] }

export const askLook: Record<AskState, { area: Area; words: string }> = {
    asked: { area: 'day', words: 'Nobody has said yes' }, taken: { area: 'centres', words: 'A team is chosen' }, way: { area: 'centres', words: 'On the way' }, there: { area: 'control', words: 'At the door' }, left: { area: 'control', words: 'With the patient on the road' },
    arrived: { area: 'control', words: 'Arrived' }, handed: { area: 'money', words: 'Handed over' }, off: { area: 'setup', words: 'Ended' },
};
export const stepWords: Record<AmbulanceStep['kind'], string> = {
    asked: 'Asked', taken: 'Said yes', no: 'Cannot come', back: 'Gave it back', team: 'Changed team or time', way: 'On the way', there: 'At the door', left: 'Left with the patient', arrived: 'Arrived', handed: 'Handed over to', off: 'Ended', said: 'Wrote', read: 'Opened the page about the patient',
};
/** What the crew taps next. Null: nothing, or the handover with a name. */
export const nextTap: Partial<Record<AskState, { to: 'way' | 'there' | 'left' | 'arrived'; words: string }>> = {
    taken: { to: 'way', words: 'We are on the way' }, way: { to: 'there', words: 'We are at the door' }, there: { to: 'left', words: 'We leave with the patient' }, left: { to: 'arrived', words: 'We have arrived' },
};
export const levelTitle = (l: Level): string => levels.find((x) => x.key === l)?.title ?? l;
export const needsText = (r: Pick<AmbulanceRow, 'level' | 'can'>): string => [levelTitle(r.level), ...r.can.map((c) => needs[c])].join('. ');
export const placeText = (p: Pick<AmbulanceSpot, 'name' | 'address'>): string => (p.address ? `${p.name}, ${p.address}` : p.name);
const long = (m: number): string => (m < 60 ? `${m} min` : m < 2880 ? `${Math.floor(m / 60)} h${m % 60 ? ` ${m % 60} min` : ''}` : `${Math.floor(m / 1440)} days`);
export const waited = (minutes: number): string => (minutes < 1 ? 'just now' : `${long(minutes)} ago`);
/** The time that the service typed. If it is over, that is said and not hidden. */
export const comeWords = (c: { at: string; minutes: number }): string => (c.minutes >= 0 ? `at about ${c.at.slice(11)}, in ${long(c.minutes)}` : `should have come at ${c.at.slice(11)}, ${long(-c.minutes)} ago`);
/** Never only a distance: how old it is, and that no road is in it. */
export const nearWords = (km: number | null, minutes: number | null): string => (minutes === null ? 'Place not shared' : km === null ? `Distance not known, place ${waited(minutes)}` : `${km} km in a straight line, place ${waited(minutes)}`);
export const fitWords: Record<RankedTeam['fits'], string> = { yes: 'Can do it', busy: 'On another trip', off: 'Does not work now', cannot: 'Cannot do what is needed' };

export function askHead(b: Pick<AmbulanceBoard, 'open' | 'services'>): { title: string; text: string } {
    const waits = b.open.filter((r) => r.state === 'asked');
    const alone = waits.filter((r) => r.asked.all > 0 && r.asked.no === r.asked.all);
    if (alone.length > 0) return { title: alone.length === 1 ? 'One patient: nobody can come' : `${alone.length} patients: nobody can come`, text: 'Call another service now.' };
    if (waits.length > 0) return { title: waits.length === 1 ? 'One request waits for a yes' : `${waits.length} requests wait for a yes`, text: 'If nobody answers, call. The numbers stand on the page of the request.' };
    if (b.open.length > 0) return { title: b.open.length === 1 ? 'One trip is on' : `${b.open.length} trips are on`, text: 'You see each step with its time.' };
    return { title: 'No trip is open', text: b.services === 0 ? 'First somebody lets an ambulance service in.' : 'You can ask for one, now or for another day.' };
}
export function roomHead(p: Pick<RoomPage, 'open' | 'mine' | 'numbers' | 'room'>): { title: string; text: string } {
    if (!p.room) return p.mine.length === 0 ? { title: 'No trip for your team', text: 'It comes onto this page by itself.' } : { title: p.mine.length === 1 ? 'One trip for your team' : `${p.mine.length} trips for your team`, text: 'Open it, and tap each step.' };
    if (p.open.length > 0) return { title: p.open.length === 1 ? 'One request waits for you' : `${p.open.length} requests wait for you`, text: 'Say yes or no at once. The first service that says yes gets it.' };
    return { title: p.mine.length === 0 ? 'No request now' : p.mine.length === 1 ? 'One trip is on' : `${p.mine.length} trips are on`, text: `${p.numbers.free} of ${p.numbers.on} teams that work are free.` };
}
export const endText = (r: Pick<RideRow, 'is' | 'state' | 'why'>): string => (r.is === 'no' ? 'You could not come, or gave it back' : r.is === 'gone' ? 'Another service was faster' : r.state === 'handed' ? 'Handed over' : `Ended by the centre${r.why ? `. ${r.why}` : ''}`);
