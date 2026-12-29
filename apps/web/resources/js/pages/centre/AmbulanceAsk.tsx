import { levels, needs, type AmbulanceForm, type AmbulancePlace, type Level, type Need } from '@bwm/domain/ambulances';
import { newKey } from '@bwm/domain/bill';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Send } from 'lucide-react';
import { NotTheNumber } from '@/kit/ambulances';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Chips, wrong } from '@/kit/special';
import { Button, Card, Choice, Field } from '@/kit/ui';

interface Spot { name: string; address: string; lat: number | null; long: number | null }
interface Typed { name: string; born: string; file: number | null; words: string; call_name: string; call_phone: string; from: Spot; to: Spot; level: Level | ''; can: Need[]; when: 'now' | 'then'; at: string; services: string[]; called: boolean; key: string }
const none: Spot = { name: '', address: '', lat: null, long: null };
const pick = (p: AmbulancePlace): Spot => ({ name: p.name, address: p.address, lat: p.lat, long: p.long });

/** From where, to where, what is needed. Four short parts. */
export default function AmbulanceAsk({ form: f, ...frame }: CentreFrame & { form: AmbulanceForm }) {
    const form = useForm<Typed>({ name: f.patient?.name ?? '', born: f.patient?.born ?? '', file: f.patient?.file ?? null, words: '', call_name: f.me.name, call_phone: f.me.phone, from: f.places[0] ? pick(f.places[0]) : none, to: none, level: '', can: [], when: 'now', at: '', services: f.services.map((s) => s.id), called: false, key: newKey() });
    const d = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const set = <K extends keyof Typed>(k: K, v: Typed[K]) => { form.setData((x) => ({ ...x, [k]: v })); form.clearErrors(); };
    const text = (k: 'name' | 'call_name' | 'call_phone', label: string, max: number, unit?: string) => <Field label={label} unit={unit} htmlFor={`a-${k}`} error={e[k]}><input id={`a-${k}`} maxLength={max} autoComplete="off" value={d[k]} onChange={(ev) => set(k, ev.target.value)} /></Field>;
    const place = (k: 'from' | 'to', label: string) => {
        const chosen = f.places.find((p) => p.address === d[k].address && p.name === d[k].name)?.id ?? 'other';
        return <div className="grid content-start gap-3"><Chips label={label} options={[...f.places.map((p) => [p.id, p.name] as [string, string]), ['other', 'Another place']]} value={chosen} onPick={(id) => { const p = f.places.find((x) => x.id === id); set(k, p ? pick(p) : none); }} />
            {chosen === 'other' ? <><Field label={k === 'from' ? 'Area or town where the patient is' : 'Area or town where the patient goes'} unit="each service reads this" htmlFor={`a-${k}-area`} error={e[`${k}.name`]}><input id={`a-${k}-area`} maxLength={80} autoComplete="off" value={d[k].name} onChange={(ev) => set(k, { ...d[k], name: ev.target.value })} /></Field><Field label={k === 'from' ? 'Where is the patient?' : 'Where does the patient go?'} unit="street, number, which door. Only the service that comes reads it" htmlFor={`a-${k}`} error={e[`${k}.address`]}><textarea id={`a-${k}`} rows={2} maxLength={200} value={d[k].address} onChange={(ev) => set(k, { ...d[k], address: ev.target.value })} /></Field></> : <p className="text-mute break-words">{d[k].address}</p>}</div>;
    };
    const bad = Object.keys(e).length > 0;
    return (
        <CentreShell at="ambulances" title="Ask for an ambulance" frame={frame}>
            <NotTheNumber numbers={f.emergency} />
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/ambulances')}>Ambulances</Button></div>
            <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.transform((x) => ({ ...x, born: x.born || null, at: x.when === 'then' ? x.at : null }) as never); form.post('/centre/ambulances', { onError: () => window.scrollTo(0, 0) }); }}>
                {bad && <p role="alert" className="rounded-2xl bg-[#fde7ea] p-3.5 font-semibold text-bad">Not sent yet. Look for the red words below.</p>}
                <Card area="centres" title="Where?"><div className="grid gap-5 lg:grid-cols-2">{place('from', 'From')}{place('to', 'To')}</div></Card>
                <Card area="control" title="What does the crew have to be able to do?" note="A doctor or a nurse decides this, not the program"><div className="grid gap-4"><div className="grid gap-2.5 lg:grid-cols-3">{levels.map((l) => <Choice key={l.key} on={d.level === l.key} title={l.title} note={l.note} onPick={() => set('level', l.key)} />)}</div>{wrong(e.level)}
                    <fieldset><legend className="mb-1.5 font-semibold">What does it have to bring?</legend><div className="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">{(Object.keys(needs) as Need[]).map((n) => <Tick key={n} on={d.can.includes(n)} onFlip={() => set('can', d.can.includes(n) ? d.can.filter((x) => x !== n) : [...d.can, n])}>{needs[n]}</Tick>)}</div></fieldset>
                    <Chips label="When?" options={[['now', 'As soon as possible'], ['then', 'On another day or time']]} value={d.when} onPick={(v) => set('when', v)} />{d.when === 'then' && <div className="max-w-72"><Field label="At the door at" htmlFor="a-at" error={e.at}><input id="a-at" type="datetime-local" min={f.now.replace(' ', 'T')} value={d.at} onChange={(ev) => set('at', ev.target.value)} /></Field></div>}</div></Card>
                <Card area="support" title="Who?" note="Only the service that says yes reads this, and only until the trip has ended"><div className="grid gap-4"><div className="grid gap-4 sm:grid-cols-2">{text('name', 'Patient', 120, 'if nobody knows: Unknown')}<Field label="Born on" unit="can stay empty" htmlFor="a-born" error={e.born ?? e.file}><input id="a-born" type="date" max={f.now.slice(0, 10)} value={d.born} onChange={(ev) => set('born', ev.target.value)} /></Field></div>
                    {d.file !== null && <p className="text-mute">It is written into file {d.file} too.</p>}
                    <Field label="What does the crew have to know?" unit="as little as possible: what is needed on the way" htmlFor="a-words" error={e.words}><textarea id="a-words" rows={3} maxLength={600} value={d.words} onChange={(ev) => set('words', ev.target.value)} /></Field>
                    <div className="grid gap-4 sm:grid-cols-2">{text('call_name', 'Whom does the crew call?', 100)}{text('call_phone', 'Phone', 30)}</div></div></Card>
                <Card area="day" title="Ask which services?" note="The first one that says yes gets it"><div className="grid gap-4"><div className="grid gap-2 sm:grid-cols-2">{f.services.map((s) => <Tick key={s.id} on={d.services.includes(s.id)} onFlip={() => set('services', d.services.includes(s.id) ? d.services.filter((x) => x !== s.id) : [...d.services, s.id])}>{s.name}</Tick>)}</div>{f.services.length === 0 && <p>No service can be asked today. Whoever runs the centre lets one in.</p>}{wrong(e.services)}
                    <div><Tick on={d.called} onFlip={() => set('called', !d.called)}><b>Nobody is in danger now, or I have called the emergency number already.</b></Tick>{wrong(e.called)}</div>
                    <Button type="submit" icon={Send} className="min-h-14 sm:justify-self-start max-sm:w-full" disabled={form.processing || f.services.length === 0}>Send the request</Button></div></Card>
            </form>
        </CentreShell>
    );
}
