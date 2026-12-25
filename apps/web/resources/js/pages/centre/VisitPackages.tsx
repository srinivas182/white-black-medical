import { leastVisits, mostVisits, type PackageLine, type PackageOffer } from '@bwm/domain/package';
import { router, useForm } from '@inertiajs/react';
import { CalendarCheck, HandCoins, Package, Plus, Undo2, Users } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { Dots, PackagePill } from '@/kit/packages';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Line = PackageLine & { patient: string; patientId: string; /** Bought long ago. */ old: boolean; /** The service is not offered any more. */ stuck: boolean };
interface Props extends CentreFrame {
    sells: boolean; offers: PackageOffer[]; services: { id: string; name: string; price: number | null }[]; packages: Line[]; maySet: boolean; mayEnd: boolean;
    numbers: { left: number; owed: number; patients: number; month: number; asked: number }; weeks: { labels: string[]; values: number[] };
}

function New({ services, onBack }: { services: Props['services']; onBack: () => void }) {
    const [own, setOwn] = useState(false);
    const form = useForm({ service: services.length === 1 ? services[0]!.id : '', visits: 5, name: '' });
    const { data, errors } = form;
    const service = services.find((s) => s.id === data.service);
    const name = own ? data.name : service ? `${data.visits} times ${service.name}` : '';
    return (
        <Card area="money" title="A new package" note="At your normal price. The rules for doctors allow no lower fee for paying ahead." className="mt-4 max-w-4xl">
            <form noValidate className="grid gap-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, name })); form.post('/centre/visit-packages', { onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') onBack(); } }); }}>
                <Field label="Which visit?" htmlFor="service" error={errors.service}><select id="service" value={data.service} onChange={(e) => { form.setData('service', e.target.value); form.clearErrors(); }}><option value="">Choose</option>{services.map((s) => <option key={s.id} value={s.id} disabled={s.price === null}>{s.name}{s.price === null ? ', no price yet' : `, ${money(s.price)}`}</option>)}</select></Field>
                <Field label="How many visits?" htmlFor="visits" error={errors.visits}><select id="visits" value={data.visits} onChange={(e) => form.setData('visits', Number(e.target.value))}>{Array.from({ length: mostVisits - leastVisits + 1 }, (_, i) => i + leastVisits).map((n) => <option key={n} value={n}>{n}</option>)}</select></Field>
                <Field label="Name" htmlFor="name" error={errors.name}><input id="name" autoComplete="off" maxLength={80} value={name} onChange={(e) => { setOwn(true); form.setData('name', e.target.value); form.clearErrors(); }} /></Field>
                <p className="self-end rounded-2xl bg-k-tint p-3.5">Patients pay <b className="num text-xl">{service?.price ? money(service.price * data.visits) : '...'}</b></p>
                <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onBack}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>Start selling it</Button></div>
            </form>
        </Card>
    );
}

function End({ p, onBack }: { p: Line; onBack: () => void }) {
    const form = useForm({ why: p.asked ? 'The patient asked for it' : '' });
    return (
        <Card area="store" title={`Give ${p.patient} the rest back?`} note={p.toPay > 0 ? 'It is not paid in full. The bill then says what to give back, if anything.' : `${p.left} visits were not used: ${money(p.back)}. This cannot be undone.`} className="mt-4 max-w-4xl">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/visit-packages/${p.id}/end`, { onSuccess: onBack }); }}>
                <Field label="Why?" htmlFor="why" error={form.errors.why}><input id="why" autoComplete="off" maxLength={200} value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors(); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Keep it</Button><Button type="submit" icon={Undo2} className="flex-1 sm:flex-none" disabled={form.processing}>Yes, end it</Button></div>
            </form>
        </Card>
    );
}

export default function VisitPackages({ sells, offers, services, packages, maySet, mayEnd, numbers: n, weeks, ...frame }: Props) {
    const [open, setOpen] = useState<'' | 'new' | Line>('');
    const top = (what: typeof open) => { setOpen(what); window.scrollTo(0, 0); };
    return (
        <CentreShell at="bills" title="Visits paid ahead" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.asked > 0 ? `${n.asked} ${n.asked === 1 ? 'patient wants' : 'patients want'} money back` : n.owed > 0 ? `${money(n.owed)} still belongs to patients` : 'Nothing is paid ahead'}</h2><p className="mt-1 text-lg">{n.owed > 0 ? 'Keep it apart. It is yours only after each visit.' : 'Patients pay for some visits at once, and use them when they need them.'}</p></div>
                {sells && maySet && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => top('new')}>New package</Button>}
            </section>
            {!sells && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4 sm:p-5"><b>New ones cannot be sold now.</b> What patients have bought can still be used, or given back.</p>}
            {open === 'new' && <New services={services} onBack={() => setOpen('')} />}
            {open !== '' && open !== 'new' && <End key={open.id} p={open} onBack={() => setOpen('')} />}
            <Tiles tiles={[
                { area: 'store', icon: HandCoins, value: money(n.owed), label: 'Belongs to patients', note: 'Not income yet' }, { area: 'money', icon: Package, value: String(n.left), label: 'Visits not used yet' },
                { area: 'centres', icon: Users, value: String(n.patients), label: 'Patients with a package' }, { area: 'control', icon: CalendarCheck, value: String(n.month), label: 'Used this month' },
            ]} />
            <Card title="Who has visits left" className="mt-4"><List rows={packages} id={(p) => p.id} caption="Packages with visits left" empty="Nobody yet. Sell one from the file of a patient." columns={[
                { title: 'Patient', cell: (p) => <span><b className="font-head text-lg break-words">{p.patient}</b><span className="block text-mute break-words">{p.name}, {day(p.bought)}</span></span> },
                { title: 'Left', cell: (p) => <span className="grid gap-1"><Dots left={p.left} visits={p.visits} /><span>{p.left} of {p.visits}, {money(p.back)}</span></span> },
                { title: 'State', cell: (p) => <span className="flex flex-wrap gap-1.5"><PackagePill state={p.state} />{p.asked && <Pill area="store" icon={Undo2}>Wants the rest back</Pill>}{p.old && <Pill area="day">Older than 3 years: call</Pill>}{p.stuck && <Pill area="store">Service has stopped: give back</Pill>}</span> },
                { title: '', right: true, cell: (p) => <span className="flex flex-wrap justify-end gap-2"><Button quiet className="!min-h-11" aria-label={`Open the bill of ${p.patient}`} onClick={() => router.visit(`/centre/bills/${p.bill}`)}>Bill</Button>{mayEnd && <Button quiet className="!min-h-11" aria-label={`Give the rest back to ${p.patient}`} onClick={() => top(p)}>Give back</Button>}</span> },
            ]} /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="What you sell">{offers.length === 0 ? <p>No package yet.</p> : <ul className="grid gap-2.5">{offers.map((o) => (
                    <li key={o.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-40 flex-1"><b className="font-head text-lg break-words">{o.name}</b><span className="block text-mute">{o.price === null ? 'No price today, so it cannot be sold' : `${o.visits} times ${money(o.price)}, together ${money(o.total ?? 0)}`}</span></span>
                        <Pill area={o.open ? 'money' : 'control'}>{o.open ? 'On sale' : 'Stopped'}</Pill>{maySet && (sells || o.open) && <Button quiet className="!min-h-11" aria-label={`${o.open ? 'Stop selling' : 'Sell again'}: ${o.name}`} onClick={() => router.post(`/centre/visit-packages/offers/${o.id}/turn`, { open: !o.open }, { preserveScroll: true })}>{o.open ? 'Stop' : 'Sell again'}</Button>}</li>
                ))}</ul>}</Card>
                <ChartCard title="Visits used" note="Per week" first="Week" labels={weeks.labels} series={[{ name: 'Visits', values: weeks.values }]}><ColumnChart label="Visits used per week" labels={weeks.labels} series={[{ name: 'Visits', values: weeks.values }]} /></ChartCard>
            </div>
        </CentreShell>
    );
}
