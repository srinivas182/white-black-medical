import type { Urgency } from '@bwm/domain/queue';
import { router, useForm, usePoll } from '@inertiajs/react';
import { BellRing, Clock, DoorOpen, Hourglass, Monitor, Plus, Siren, Stethoscope, UserX, X } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { UrgentChoice, UrgentPill } from '@/kit/Urgent';

interface Line { id: string; visit: string; number: number; patient: string; patientId: string; unchecked: boolean; person: string; personId: string; anyone: boolean; service: string; booked: string | null }
interface Waiting extends Line { waited: number; urgency: Urgency; because: string | null; skipped: number; byPatient: boolean; about: number }
interface Inside extends Line { inside: number; planned: number }
interface Props extends CentreFrame {
    waiting: Waiting[]; rooms: { id: string; name: string; who: Inside | null }[]; elsewhere: Inside[]; people: { id: string; name: string }[];
    numbers: { waiting: number; longest: number; urgent: number; average: number | null; seen: number; walkIns: number };
    hours: { labels: string[]; came: number[]; waited: number[] }; code: string; screens: { id: string; name: string; on: boolean }[]; mayScreens: boolean;
}
const min = (n: number) => (n < 60 ? `${n} min` : `${Math.floor(n / 60)} h ${n % 60} min`);
const post = (path: string, data: Record<string, string | null> = {}) => router.post(`/centre/queue/${path}`, data, { preserveScroll: true });

function Ticket({ n, urgent }: { n: number; urgent: boolean }) {
    return <span className={`num grid size-14 shrink-0 place-items-center rounded-2xl ${urgent ? 'bg-white' : 'bg-k-tint'} text-2xl text-k-ink`}><span className="sr-only">Number </span>{n}</span>;
}

/** Who is in the room and for how long. */
function RoomCard({ name, who }: { name: string; who: Inside | null }) {
    const late = who !== null && who.inside > who.planned;
    return (
        <li data-area={who ? 'support' : 'money'} className={`rounded-3xl border-2 p-4 ${who ? 'border-k-light bg-k-tint' : 'border-line'}`}>
            <p className="flex items-center justify-between gap-2 font-head text-xl font-bold"><span className="flex items-center gap-2"><DoorOpen size={22} aria-hidden className="text-k" />{name}</span>{!who && <Pill area="money">Free</Pill>}</p>
            {who && (
                <>
                    <button type="button" onClick={() => router.visit(`/centre/visits/${who.visit}`)} className="mt-2 min-h-11 text-left"><b className="block font-head text-lg">{who.number}, {who.patient}</b><span className="block">{who.person}</span></button>
                    <p className={`mt-1 ${late ? 'font-semibold' : 'text-mute'}`}>{min(who.inside)} inside{late ? `, planned ${who.planned}` : ''}</p>
                    <div className="mt-2.5 flex flex-wrap gap-2"><Button className="!min-h-11 flex-1 !px-3 !text-base" onClick={() => router.post(`/centre/visits/${who.visit}/step`, { to: 'done' }, { preserveScroll: true })} aria-label={`Visit of ${who.patient} is done`}>Done</Button><Button quiet icon={BellRing} className="!min-h-11 !px-3 !text-base" onClick={() => post(`${who.id}/again`)} aria-label={`Call number ${who.number} again`}>Again</Button><Button quiet icon={UserX} className="!min-h-11 !px-3 !text-base" onClick={() => post(`${who.id}/not-there`)} aria-label={`Number ${who.number} is not there`}>Not there</Button></div>
                </>
            )}
        </li>
    );
}

function Change({ place, onDone }: { place: Waiting; onDone: () => void }) {
    const form = useForm<{ urgency: Urgency; because: string }>({ urgency: place.urgency === 'normal' ? 'soon' : place.urgency, because: place.because ?? '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-white p-3.5" onSubmit={(e) => { e.preventDefault(); form.put(`/centre/queue/${place.id}/urgency`, { preserveScroll: true, onSuccess: onDone }); }}>
            <UrgentChoice urgency={form.data.urgency} because={form.data.because} error={form.errors.because} onChange={(c) => form.setData((d) => ({ ...d, ...c }))} />
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>Change the queue</Button></div>
        </form>
    );
}

function Screens({ screens, code, may }: { screens: Props['screens']; code: string; may: boolean }) {
    const form = useForm({ code: '', name: 'Waiting room' });
    return (
        <Card title="Screen in the waiting room" note="It shows numbers and rooms, never a name.">
            <p className="flex items-center justify-between gap-3 rounded-2xl bg-k-tint p-3.5"><span>Number of today, to check in on the phone</span><b data-testid="check-in-code" className="num text-3xl text-k-ink">{code}</b></p>
            <ul className="mt-3 grid gap-2">{screens.map((s) => <li key={s.id} className="flex items-center gap-3 rounded-2xl border-[1.5px] border-line py-1 pr-1 pl-3.5"><Monitor size={20} aria-hidden /><span className="flex-1 font-semibold">{s.name}</span><Pill area={s.on ? 'money' : 'control'}>{s.on ? 'On' : 'Off'}</Pill>{may && <button type="button" aria-label={`Take off the screen ${s.name}`} onClick={() => router.delete(`/centre/queue/screens/${s.id}`, { preserveScroll: true })} className="grid size-11 place-items-center rounded-xl"><X size={20} aria-hidden /></button>}</li>)}</ul>
            {may && (
                <form noValidate className="mt-4 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/centre/queue/screens', { preserveScroll: true, onSuccess: () => form.setData('code', '') }); }}>
                    <p>Open <b className="break-all">{window.location.host}/screen</b> on the television or tablet. It shows 6 letters. Type them here.</p>
                    <div className="grid gap-3 sm:grid-cols-2"><Field label="Letters on the screen" htmlFor="screen-code" error={form.errors.code}><input id="screen-code" autoComplete="off" autoCapitalize="characters" maxLength={8} value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} /></Field><Field label="Name" htmlFor="screen-name" error={form.errors.name}><input id="screen-name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field></div>
                    <Button type="submit" quiet icon={Plus} disabled={form.processing}>Connect the screen</Button>
                </form>
            )}
        </Card>
    );
}

const mine = 'bwm-my-room';
const kept = (): string => { try { return localStorage.getItem(mine) ?? ''; } catch { return ''; } };

export default function Queue({ waiting, rooms, elsewhere, people, numbers: n, hours, code, screens, mayScreens, ...frame }: Props) {
    usePoll(8000, { only: ['waiting', 'rooms', 'elsewhere', 'numbers', 'hours', 'screens'] });
    const [room, setRoom] = useState(kept);
    const [changing, setChanging] = useState<string | null>(null);
    const [all, setAll] = useState(false);
    const me = frame.me.id;
    const works = people.some((p) => p.id === me);
    const forMe = waiting.filter((w) => w.anyone || w.personId === me);
    const shown = works && !all ? forMe : waiting;
    const next = shown[0];
    const free = rooms.filter((r) => !r.who);
    const to = free.find((r) => r.id === room) ?? free[0];
    const pick = (id: string) => { setRoom(id); try { localStorage.setItem(mine, id); } catch { /* storage is blocked: the choice lasts for this page */ } };
    const call = (w: Waiting) => post(`${w.id}/call`, { room: to?.id ?? null });
    const now = waiting.filter((w) => w.urgency === 'now');
    return (
        <CentreShell at="queue" title="Queue" frame={frame}>
            {now.length > 0 && <p role="alert" className="mb-4 flex items-center gap-3 rounded-3xl bg-[#fde7ea] p-4 text-lg font-semibold"><Siren size={26} aria-hidden className="shrink-0 text-bad" />{now.map((w) => `${w.patient} (${w.number})`).join(', ')} needs help now.</p>}
            <section className="hero grid gap-4 rounded-3xl p-5 lg:grid-cols-[1fr_auto] lg:items-center lg:p-7">
                <div>
                    <h2 className="text-3xl lg:text-4xl">{next ? `Next: ${next.number}, ${next.patient}` : waiting.length ? 'Nobody waits for you' : 'Nobody is waiting'}</h2>
                    <p className="mt-1.5 text-lg">{next ? `${next.service}. Waits ${min(next.waited)}${next.booked ? `, booked at ${next.booked}` : ', no appointment'}.` : waiting.length ? `${waiting.length} ${waiting.length === 1 ? 'person waits' : 'people wait'} for others.` : 'Who arrives gets a number and shows here.'}</p>
                </div>
                <div className="flex flex-wrap items-end gap-2.5 max-lg:*:flex-1">
                    {next && rooms.length > 0 && <div className="min-w-36"><label htmlFor="room" className="mb-1 block">Into</label><select id="room" value={to?.id ?? ''} onChange={(e) => pick(e.target.value)}>{to === undefined && <option value="">All rooms are in use</option>}{rooms.map((r) => <option key={r.id} value={r.id} disabled={!!r.who}>{r.name}{r.who ? ', in use' : ''}</option>)}</select></div>}
                    {next && <Button icon={BellRing} className="min-h-14 max-sm:w-full lg:text-xl" disabled={rooms.length > 0 && !to} onClick={() => call(next)}>Call number {next.number}</Button>}
                    <Button quiet={!!next} icon={Plus} className="min-h-14" onClick={() => router.visit('/centre/patients')}>Somebody {next ? 'else ' : ''}is here</Button>
                </div>
            </section>
            <Tiles tiles={[
                { area: 'day', icon: Hourglass, value: String(n.waiting), label: 'Waiting now', note: n.waiting ? `Longest ${min(n.longest)}` : 'Nobody' },
                { area: 'store', icon: Siren, value: String(n.urgent), label: 'Cannot wait', note: n.urgent ? 'They go first' : 'All in order' },
                { area: 'control', icon: Clock, value: n.average === null ? 'None yet' : min(n.average), label: 'Average wait', note: 'Today, until called' },
                { area: 'money', icon: Stethoscope, value: String(n.seen), label: 'Seen today', note: `${n.walkIns} without appointment` },
            ]} />
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.6fr_1fr]">
                <div className="grid gap-4">
                <Card title="Waiting" action={works && waiting.length > forMe.length ? <Button quiet className="!min-h-11 !px-3 !text-base" onClick={() => setAll(!all)}>{all ? 'Only for me' : 'Show everybody'}</Button> : undefined}>
                    {shown.length === 0 && <p>Nobody.</p>}
                    <ol className="grid gap-2.5">
                        {shown.map((w) => (
                            <li key={w.id} data-area={w.urgency === 'now' ? 'store' : w.urgency === 'soon' ? 'day' : 'centres'} className={`rounded-2xl border-[1.5px] p-3 ${w.urgency === 'normal' ? 'border-line' : 'border-k-light bg-k-tint'}`}>
                                <div className="flex flex-wrap items-center gap-3">
                                    <Ticket n={w.number} urgent={w.urgency !== 'normal'} />
                                    <button type="button" onClick={() => router.visit(`/centre/visits/${w.visit}`)} aria-label={`Open the visit of ${w.patient}`} className="min-h-11 min-w-44 flex-1 text-left">
                                        <span className="flex flex-wrap items-center gap-x-2.5 gap-y-1"><b className="font-head text-lg">{w.patient}</b><UrgentPill urgency={w.urgency} />{w.unchecked && <Pill area="day">Check who this is</Pill>}</span>
                                        <span className="block text-mute">Waits {min(w.waited)}{w.booked ? `, booked ${w.booked}` : ', no appointment'}. {w.anyone ? 'Anybody' : w.person}, {w.service}</span>
                                        {w.because && <span className="block font-semibold">{w.because}</span>}
                                        {w.skipped > 0 && <span className="block text-mute">Was not there {w.skipped === 1 ? 'once' : `${w.skipped} times`}</span>}
                                    </button>
                                    <span className="flex gap-2 max-sm:w-full max-sm:*:flex-1"><Button quiet icon={Siren} className="!min-h-11 !px-3.5 !text-base" onClick={() => setChanging(changing === w.id ? null : w.id)} aria-expanded={changing === w.id} aria-label={`Urgent: ${w.patient}`}>Urgent</Button><Button quiet icon={BellRing} className="!min-h-11 !px-3.5 !text-base" disabled={rooms.length > 0 && !to} onClick={() => call(w)} aria-label={`Call number ${w.number}, ${w.patient}`}>Call</Button></span>
                                </div>
                                {changing === w.id && <Change place={w} onDone={() => setChanging(null)} />}
                            </li>
                        ))}
                    </ol>
                </Card>
                <Screens screens={screens} code={code} may={mayScreens} />
                </div>
                <div className="grid gap-4 max-xl:-order-1">
                    <Card title="Rooms now" note={rooms.length ? `${free.length} of ${rooms.length} free` : 'Add rooms under Diary, Hours and rooms.'}>
                        <ul className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-1">{rooms.map((r) => <RoomCard key={r.id} name={r.name} who={r.who} />)}{elsewhere.map((w) => <RoomCard key={w.id} name={w.person} who={w} />)}</ul>
                    </Card>
                </div>
            </div>
            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                <ChartCard title="When do people come?" note="People who arrived, per hour today" first="Hour" labels={hours.labels} series={[{ name: 'People', values: hours.came }]}><ColumnChart label="People who arrived per hour" labels={hours.labels} series={[{ name: 'People', values: hours.came }]} /></ChartCard>
                <ChartCard title="How long do they wait?" note="Minutes on average, by hour of arrival" first="Hour" labels={hours.labels} series={[{ name: 'Minutes', values: hours.waited }]}><ColumnChart label="Average minutes of waiting per hour" labels={hours.labels} series={[{ name: 'Minutes', values: hours.waited }]} /></ChartCard>
            </div>
        </CentreShell>
    );
}
