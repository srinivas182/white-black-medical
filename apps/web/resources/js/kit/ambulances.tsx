import { askLook, comeWords, fitWords, levelTitle, nearWords, needsText, placeText, stepWords, type AmbulanceRow, type AmbulanceStep, type EmergencyNumber, type RankedTeam } from '@bwm/domain/ambulances';
import { router } from '@inertiajs/react';
import { Ambulance, ArrowDown, Phone, Siren, Truck } from 'lucide-react';
import type { ReactNode } from 'react';
import { day } from './money';
import { Shell, type MenuItem } from './Shell';
import { useMessage } from './page';
import { Notice, Pill } from './ui';

/** Stands on top of every page about ambulances. */
export function NotTheNumber({ numbers }: { numbers: EmergencyNumber[] }) {
    return <section aria-label="In an emergency" className="mb-4 flex flex-wrap items-center gap-x-4 gap-y-3 rounded-3xl border-2 border-bad bg-[#fff5f6] p-4"><Siren size={32} aria-hidden className="shrink-0 text-bad" /><p className="min-w-52 flex-1 text-lg"><b>Is somebody in danger now? Call first.</b> This page is not the emergency number.</p>
        <div className="flex flex-wrap gap-2.5">{numbers.map((n) => <a key={n.number} href={`tel:${n.number.replace(/\s/g, '')}`} aria-label={`Call ${n.number}, ${n.title}`} className="inline-flex min-h-12 items-center gap-2 rounded-2xl bg-bad px-4 font-head text-lg font-bold text-white"><Phone size={20} aria-hidden />{n.number}</a>)}</div></section>;
}

export const clock = (iso: string, now?: string) => (now?.slice(0, 10) === iso.slice(0, 10) ? iso.slice(11) : `${day(iso.slice(0, 10))}, ${iso.slice(11)}`);
export const StatePill = ({ r }: { r: Pick<AmbulanceRow, 'state'> }) => <Pill area={askLook[r.state].area}>{askLook[r.state].words}</Pill>;

/** From where, to where. */
export function Way({ r, large = false }: { r: Pick<AmbulanceRow, 'from' | 'to'>; large?: boolean }) {
    return <div className={`grid gap-1 break-words ${large ? 'text-lg' : ''}`}><p><span className="text-mute">From </span><b>{placeText(r.from)}</b></p><ArrowDown size={20} aria-hidden className="text-k" /><p><span className="text-mute">To </span><b>{placeText(r.to)}</b></p></div>;
}
export const Needed = ({ r }: { r: Pick<AmbulanceRow, 'level' | 'can'> }) => <p className="break-words"><b>Needed:</b> {needsText(r)}</p>;
export const When = ({ r }: { r: Pick<AmbulanceRow, 'for' | 'come' | 'team'> }) => <p className="break-words">{r.for ? <>For <b>{clock(r.for)}</b></> : <b>As soon as possible</b>}{r.team && `. ${r.team}`}{r.come && <span className={r.come.minutes < 0 ? 'font-semibold text-bad' : ''}>, {comeWords(r.come)}</span>}</p>;

/** Each step with its time and name. */
export function Steps({ steps }: { steps: AmbulanceStep[] }) {
    return <ol className="grid gap-2.5">{[...steps].reverse().map((s) => <li key={s.id} className="border-b border-line pb-2.5 last:border-0 last:pb-0"><div className="flex items-start justify-between gap-3"><b className="min-w-0 break-words">{stepWords[s.kind]}{s.kind === 'handed' && s.words ? ` ${s.words}` : ''}</b><span className="num shrink-0">{s.at.slice(11)}</span></div>{s.words && s.kind !== 'handed' && <p className="break-words">{s.words}</p>}{s.by && <p className="text-mute">{s.by}{s.service && `, ${s.service}`}</p>}</li>)}</ol>;
}

/** Teams in the order of who can come. */
export function TeamChoice({ teams, value, onPick, error }: { teams: RankedTeam[]; value: string; onPick: (id: string) => void; error?: string }) {
    return (
        <fieldset><legend className="mb-1.5 font-semibold">Which team? <span className="font-normal text-mute">The nearest free one that can do it stands on top</span></legend>
            {teams.length === 0 ? <p>You have no team yet. Write one down first.</p> : <div className="grid gap-2.5">{teams.map((t) => <button key={t.id} type="button" disabled={t.fits !== 'yes'} aria-pressed={value === t.id} onClick={() => onPick(t.id)} className={`flex min-h-16 items-center gap-3 rounded-2xl border-2 p-3 text-left ${value === t.id ? 'border-k bg-k-tint' : 'border-line bg-white'} ${t.fits === 'yes' ? '' : 'text-mute'}`}><Truck size={24} aria-hidden className="shrink-0" /><span className="min-w-0 flex-1 break-words"><b className="font-head text-lg">{t.name}</b><span className="block">{levelTitle(t.level)}. {t.fits === 'yes' ? nearWords(t.km, t.spot) : fitWords[t.fits]}</span></span></button>)}</div>}
            {error && <p role="alert" className="mt-1.5 font-semibold text-bad">{error}</p>}</fieldset>
    );
}

export interface RoomFrame { frame: { service: string; me: string; room: boolean } }
const paths = { home: '/ambulance', teams: '/ambulance/teams' } as const;
const help = [
    { question: 'Why do I not see who the patient is?', answer: 'You read it after your yes, and only until the end of the trip. Before that you see from where, to where, and what is needed.' },
    { question: 'How is the nearest team found?', answer: 'Each team shares its place with one tap. We count in a straight line, without roads and traffic. You decide.' },
    { question: 'Is this the emergency number?', answer: 'No. Centres ask here for trips. In an emergency people call the emergency number.' },
];

/** The frame of an ambulance service: requests and teams. A crew has only its own trips. */
export function RoomShell({ at, title, frame: f, children }: { at: keyof typeof paths; title: string; frame: RoomFrame['frame']; children: ReactNode }) {
    const menu: MenuItem<keyof typeof paths>[] = [{ key: 'home', label: f.room ? 'Requests' : 'My trips', icon: Ambulance, area: 'day' }, ...(f.room ? [{ key: 'teams' as const, label: 'Teams', icon: Truck, area: 'centres' as const }] : [])];
    return <Shell brand={f.service} menu={menu} at={at} go={(k) => router.visit(paths[k])} person={f.me} help={help} title={title} under={f.room ? 'Control room' : 'Crew'}><Notice message={useMessage()} />{children}</Shell>;
}

/** Asked only after a tap. */
export const whereNow = (): Promise<{ lat: number; long: number } | null> => new Promise((done) => {
    if (!('geolocation' in navigator)) { done(null); return; }
    navigator.geolocation.getCurrentPosition((p) => done({ lat: p.coords.latitude, long: p.coords.longitude }), () => done(null), { enableHighAccuracy: true, timeout: 10_000 });
});
