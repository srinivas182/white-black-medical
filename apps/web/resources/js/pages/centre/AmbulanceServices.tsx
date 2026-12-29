import type { AmbulanceKeep, AmbulanceLinkRow } from '@bwm/domain/ambulances';
import { newKey } from '@bwm/domain/bill';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, MapPin, Plus } from 'lucide-react';
import { useState } from 'react';
import { whereNow } from '@/kit/ambulances';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const looks = { on: ['money', 'Works with you'], invited: ['day', 'Invited'], old: ['store', 'The invitation has ended'], stopped: ['setup', 'Ended'] } as const;

function Invite({ today, onDone }: { today: string; onDone: () => void }) {
    const form = useForm({ name: '', person: '', phone: '', licence: '', seen: false, key: newKey() });
    const text = (k: 'name' | 'person' | 'phone', label: string, max: number, unit?: string) => <Field label={label} unit={unit} htmlFor={`s-${k}`} error={form.errors[k]}><input id={`s-${k}`} maxLength={max} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/ambulances/services', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-4 sm:grid-cols-2">{text('name', 'Name of the service', 120)}{text('person', 'Who runs the control room?', 100)}{text('phone', 'Phone of this person', 30, 'to sign in')}<Field label="Licence good until" htmlFor="s-licence" error={form.errors.licence}><input id="s-licence" type="date" min={today} value={form.data.licence} onChange={(e) => { form.setData('licence', e.target.value); form.clearErrors('licence'); }} /></Field></div>
            <div><Tick on={form.data.seen} onFlip={() => { form.setData('seen', !form.data.seen); form.clearErrors('seen'); }}>I have seen the licence, and an agreement is signed on paper.</Tick>{wrong(form.errors.seen)}</div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Invite</Button></div>
        </form>
    );
}

function Place({ onDone }: { onDone: () => void }) {
    const form = useForm<{ name: string; address: string; lat: number | null; long: number | null; key: string }>({ name: '', address: '', lat: null, long: null, key: newKey() });
    const [spot, setSpot] = useState<'' | 'wait' | 'no'>('');
    const here = async () => { setSpot('wait'); const p = await whereNow(); setSpot(p ? '' : 'no'); if (p) form.setData((x) => ({ ...x, ...p })); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/ambulances/places', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Name" unit="for example Main gate" htmlFor="p-name" error={form.errors.name}><input id="p-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
            <Field label="Address" unit="street, town, which door" htmlFor="p-address" error={form.errors.address}><input id="p-address" maxLength={200} autoComplete="off" value={form.data.address} onChange={(e) => { form.setData('address', e.target.value); form.clearErrors('address'); }} /></Field>
            <div className="grid gap-2">{form.data.lat === null ? <Button quiet icon={MapPin} className="sm:justify-self-start" disabled={spot === 'wait'} onClick={() => void here()}>{spot === 'wait' ? 'One moment' : 'I stand at this door now'}</Button> : <p><Pill area="money">The point is noted</Pill></p>}<p className="text-mute">{spot === 'no' ? 'We could not read the place. It works without it, but then nobody sees which team is near.' : 'With the point, a service sees which team is near.'}</p></div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save</Button></div>
        </form>
    );
}

function Row({ l, today }: { l: AmbulanceLinkRow; today: string }) {
    const [does, setDoes] = useState<'' | 'licence' | 'stop'>('');
    const form = useForm({ licence: '' });
    return (
        <li className={`grid gap-2.5 rounded-2xl border-2 p-4 ${l.ended && l.state === 'on' ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}><div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{l.name}</h3><Pill area={looks[l.state][0]}>{looks[l.state][1]}</Pill></div>
            {l.service && l.service !== l.name && <p className="break-words">It calls itself {l.service}</p>}<p className="break-words">{l.person}{l.phone && `, ${l.phone}`}</p>
            {l.state !== 'stopped' && <p className={l.ended ? 'font-semibold text-bad' : ''}>{l.ended ? `The licence ended on ${day(l.licence)}. It cannot be asked` : `Licence until ${day(l.licence)}`}</p>}{l.trips > 0 && <p className="text-mute">{l.trips} {l.trips === 1 ? 'trip' : 'trips'} in 30 days</p>}
            {l.state !== 'stopped' && does === '' && <div className="flex flex-wrap gap-2.5"><Button quiet className={small} aria-label={`New licence: ${l.name}`} onClick={() => setDoes('licence')}>New licence</Button><Button quiet className={small} aria-label={`End: ${l.name}`} onClick={() => setDoes('stop')}>End</Button></div>}
            {does === 'licence' && <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/ambulances/services/${l.id}/licence`, { onSuccess: (p) => { if (taken(p)) setDoes(''); } }); }}><Field label="Good until" unit="as you have seen it" htmlFor="l-day" error={form.errors.licence}><input id="l-day" type="date" min={today} value={form.data.licence} onChange={(e) => { form.setData('licence', e.target.value); form.clearErrors(); }} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setDoes('')}>Back</Button><Button type="submit" disabled={form.processing}>Save</Button></div></form>}
            {does === 'stop' && <div className="grid gap-3 rounded-2xl bg-k-tint p-3.5"><p>It cannot be asked any more, and sees nothing of you. Old trips stay in your list.</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setDoes('')}>Back</Button><Button onClick={() => router.post(`/centre/ambulances/services/${l.id}/stop`)}>End it</Button></div></div>}
        </li>
    );
}

/** Whom the centre can ask, and from which door. */
export default function AmbulanceServices({ page: p, ...frame }: CentreFrame & { page: AmbulanceKeep }) {
    const [adds, setAdds] = useState<'' | 'service' | 'place'>('');
    return (
        <CentreShell at="ambulances" title="Services and places" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/ambulances')}>Ambulances</Button></div>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Card area="centres" title="Ambulance services" note="We know none of them. You look at the licence yourself">{adds === 'service' ? <Invite today={p.today} onDone={() => setAdds('')} /> : <><Button icon={Plus} className="mb-4 max-sm:w-full" onClick={() => setAdds('service')}>Let a service in</Button>{p.links.length === 0 ? <p>Nobody yet.</p> : <ul className="grid gap-3">{p.links.map((l) => <Row key={l.id} l={l} today={p.today} />)}</ul>}</>}</Card>
                <Card area="setup" title="Your doors" note="The first one is filled in as the place where the patient is">{adds === 'place' ? <Place onDone={() => setAdds('')} /> : <><Button icon={Plus} quiet className="mb-4 max-sm:w-full" onClick={() => setAdds('place')}>Write down a place</Button>{p.places.length === 0 ? <p>Nothing yet. Then each address is typed.</p> : <ul className="grid gap-3">{p.places.map((x) => <li key={x.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-2 border-line p-3"><span className="min-w-40 flex-1 break-words"><b className="block font-head text-lg">{x.name}</b>{x.address}<span className="block text-mute">{x.lat === null ? 'Without a point: nobody sees which team is near' : 'With a point'}</span></span><Button quiet className={small} aria-label={`Take away: ${x.name}`} onClick={() => router.post(`/centre/ambulances/places/${x.id}/off`)}>Take away</Button></li>)}</ul>}</>}</Card>
            </div>
        </CentreShell>
    );
}
