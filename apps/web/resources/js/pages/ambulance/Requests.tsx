import { endText, nearWords, roomHead, waited, type RideRow, type RoomPage } from '@bwm/domain/ambulances';
import { router } from '@inertiajs/react';
import { CircleCheck, CircleHelp, MapPin, Route, Truck, Zap } from 'lucide-react';
import { useState } from 'react';
import { clock, Needed, RoomShell, StatePill, Way, When, whereNow, type RoomFrame } from '@/kit/ambulances';
import { FreshLine } from '@/kit/beds';
import { List } from '@/kit/List';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

const open = (r: RideRow) => router.visit(`/ambulance/trips/${r.id}`);

/** The own team: works or not, and where it is. */
function MyTeam({ t }: { t: NonNullable<RoomPage['team']> }) {
    const [spot, setSpot] = useState<'' | 'wait' | 'no'>('');
    const share = async () => { setSpot('wait'); const p = await whereNow(); setSpot(p ? '' : 'no'); if (p) router.post(`/ambulance/teams/${t.id}/spot`, p, { preserveScroll: true }); };
    return (
        <Card area="centres" title={t.name} note={t.state === 'off' ? 'Does not work now' : t.state === 'busy' ? 'On a trip' : 'Free'} className="mt-4"><div className="flex flex-wrap items-center gap-2.5 max-sm:*:w-full">
            {t.state === 'off' ? <Button onClick={() => router.post(`/ambulance/teams/${t.id}/on`)}>We begin to work</Button> : <><Button quiet={t.spot !== null && t.spot < 1} icon={MapPin} disabled={spot === 'wait'} onClick={() => void share()}>{spot === 'wait' ? 'One moment' : 'Share where we are'}</Button>{t.state === 'free' && <Button quiet onClick={() => router.post(`/ambulance/teams/${t.id}/off`)}>We have finished</Button>}<p className="text-mute">{spot === 'no' ? 'The phone did not give the place. Look at its settings.' : t.spot === null ? 'Not shared yet' : `Shared ${waited(t.spot)}`}</p></>}</div></Card>
    );
}

/** The list of the control room, or of one crew. */
export default function Requests({ page: p, frame }: RoomFrame & { page: RoomPage }) {
    const { stale } = useLive('page', p, 10);
    const head = roomHead(p);
    const card = (r: RideRow, asks: boolean) => (
        <li key={r.id} className={`grid content-start gap-3 rounded-2xl border-2 p-4 ${asks ? 'border-k' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{r.centre}<span className="block font-body text-base font-normal text-mute">Number {r.number}, asked {waited(r.minutes)}</span></h3>{asks ? <Pill area="day">Waits for your answer</Pill> : <StatePill r={r} />}</div>
            <Way r={r} /><When r={r} /><Needed r={r} />
            {asks && <p className="rounded-2xl bg-k-tint p-3 break-words">{r.teams[0]?.fits === 'yes' ? <><b>{r.teams[0].name} can do it.</b> {nearWords(r.teams[0].km, r.teams[0].spot)}</> : <b>No free team can do this now.</b>}</p>}
            <Button className="justify-self-start max-sm:w-full" aria-label={`${asks ? 'Answer' : 'Open'} number ${r.number}, ${r.centre}`} onClick={() => open(r)}>{asks ? 'Answer' : 'Open'}</Button>
        </li>
    );
    return (
        <RoomShell at="home" title={p.room ? 'Requests' : 'My trips'} frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={p.at.slice(11)} stale={stale} /></section>
            {p.team && <MyTeam t={p.team} />}
            {p.room && <Tiles tiles={[{ area: 'day', icon: CircleHelp, value: String(p.open.length), label: 'Wait for you' }, { area: 'centres', icon: Route, value: String(p.mine.length), label: 'Trips on now' }, { area: 'money', icon: CircleCheck, value: String(p.numbers.done), label: 'Handed over', note: '30 days' }, { area: 'control', icon: Truck, value: `${p.numbers.free} of ${p.numbers.on}`, label: 'Teams free' }]} />}
            {p.open.length > 0 && <Card area="day" title="Answer now" note="Who the patient is, you read after your yes" className="mt-4"><ol className="grid gap-3 lg:grid-cols-2">{p.open.map((r) => card(r, true))}</ol></Card>}
            <Card area="centres" title="On now" className="mt-4">{p.mine.length === 0 ? <p>No trip is on.</p> : <ol className="grid gap-3 lg:grid-cols-2">{p.mine.map((r) => card(r, false))}</ol>}</Card>
            {p.room && p.numbers.gone > 0 && <p className="mt-4 flex items-start gap-3 rounded-2xl bg-[#fff1cf] p-3.5"><Zap size={22} aria-hidden className="mt-0.5 shrink-0" /><span>{p.numbers.gone} {p.numbers.gone === 1 ? 'time' : 'times'} in 30 days another service was faster.</span></p>}
            <Card area="control" title="Before" note="30 days. Nothing about the patient stands here any more" className="mt-4"><List rows={p.old} id={(r) => r.id} caption="Trips before" empty="Nothing yet." columns={[
                { title: 'Centre', cell: (r) => <span><b className="font-head text-lg break-words">{r.centre}</b><span className="block text-mute">Number {r.number}, {clock(r.at)}</span></span> }, { title: 'Way', cell: (r) => <span className="break-words">{r.from.name} to {r.to.name}</span> }, { title: 'How it ended', cell: (r) => endText(r) },
                { title: '', right: true, cell: (r) => (r.is === 'ended' ? <Button quiet className={small} aria-label={`Open number ${r.number}, ${r.centre}`} onClick={() => open(r)}>Open</Button> : null) }]} /></Card>
        </RoomShell>
    );
}
