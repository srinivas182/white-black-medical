import { percent } from '@bwm/domain/local-money';
import { land } from '@bwm/domain/place';
import type { Area } from '@bwm/design';
import { router, useForm } from '@inertiajs/react';
import { Banknote, CalendarClock, Check, CircleOff, FileText, FlaskConical, HeartPulse, Layers, ListPlus, Pencil, Percent, Plus, ShieldCheck, Stethoscope, TrendingUp, Undo2, Video, Wallet, type LucideIcon } from 'lucide-react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, IconBox, Pill } from '@/kit/ui';

type Payer = 'cash' | 'medical_aid';
type Kind = 'visit' | 'video' | 'treatment' | 'test' | 'paper';
type VatKind = 'standard' | 'zero' | 'exempt';
interface Price { now: number | null; vat: number | null; next: { cents: number | null; from: string } | null }
interface Service { id: string; name: string; kind: Kind; minutes: number; vatKind: VatKind; offered: boolean; prices: Record<Payer, Price>; history: { payer: Payer; cents: number | null; from: string; person: string | null }[] }
interface Plan { name: string; payer: Payer; now: number; then: number }
interface Props extends CentreFrame { /** The next change of the tax. Null: none, or not registered. */ nextTax: { rate: number; from: string } | null; today: string; mayChange: boolean; vat: { registered: boolean; number: string | null; rate: number; hint: string }; people: { id: string; name: string }[]; services: Service[]; plan?: Plan[] }
type View = { is: 'list' } | { is: 'edit'; service: Service | null } | { is: 'price'; id: string } | { is: 'raise' } | { is: 'vat' };

const kinds: Record<Kind, { title: string; icon: LucideIcon; area: Area }> = {
    visit: { title: 'Visit', icon: Stethoscope, area: 'centres' },
    video: { title: 'Video or phone', icon: Video, area: 'support' },
    treatment: { title: 'Treatment', icon: HeartPulse, area: 'store' },
    test: { title: 'Test', icon: FlaskConical, area: 'setup' },
    paper: { title: 'Paper', icon: FileText, area: 'control' },
};
const payers: Record<Payer, string> = { cash: 'Cash', medical_aid: 'Medical aid' };
const vats = (rate: number): Record<VatKind, [string, string]> => ({ standard: ['Standard', `${rate}% when you are registered`], zero: ['Zero', '0%'], exempt: ['Exempt', 'No VAT on this service'] });
const went = (page: { props: Record<string, unknown> }) => (page.props.message as { kind?: string } | null)?.kind === 'done';

function Amount({ price }: { price: Price }) {
    return (
        <span className="inline-block">
            {price.now === null ? <span className="text-mute">Not set</span> : <b className="num text-lg">{money(price.now)}</b>}
            {price.next && price.next.cents !== null && <span className="flex items-center gap-1 text-[0.95rem] text-mute max-lg:justify-end"><CalendarClock size={15} aria-hidden />{money(price.next.cents)} from {day(price.next.from)}</span>}
        </span>
    );
}

function Panel({ title, note, onBack, children }: { title: string; note?: string; onBack: () => void; children: ReactNode }) {
    return <Card title={title} note={note} className="lg:max-w-3xl lg:p-7" action={<Button quiet className="!min-h-11" onClick={onBack}>Back</Button>}>{children}</Card>;
}

function EditService({ service, rate, onDone, onAdded }: { service: Service | null; rate: number; onDone: () => void; onAdded: (id: string) => void }) {
    const form = useForm({ name: service?.name ?? '', kind: service?.kind ?? ('visit' as Kind), minutes: String(service?.minutes ?? 15), vat_kind: service?.vatKind ?? ('standard' as VatKind) });
    const save = (e: FormEvent) => { e.preventDefault(); if (service) form.put(`/centre/prices/services/${service.id}`, { onSuccess: (p) => { if (went(p)) onDone(); } }); else form.post('/centre/prices/services', { onSuccess: (p) => { const id = new URL(p.url, window.location.origin).searchParams.get('open'); if (went(p) && id) onAdded(id); } }); };
    const words = vats(rate);
    return (
        <Panel title={service ? service.name : 'Add a service'} onBack={onDone}>
            <form onSubmit={save} noValidate className="grid gap-5">
                <div className="grid gap-4 sm:grid-cols-[2fr_1fr]">
                    <Field label="Name" htmlFor="name" error={form.errors.name}><input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="For example: Doctor visit" /></Field>
                    <Field label="Minutes" htmlFor="minutes" error={form.errors.minutes}><input id="minutes" inputMode="numeric" value={form.data.minutes} onChange={(e) => form.setData('minutes', e.target.value)} /></Field>
                </div>
                <div><p className="mb-2 font-semibold">What is it?</p><div className="grid gap-2.5 sm:grid-cols-3" role="group" aria-label="What is it?">{(Object.keys(kinds) as Kind[]).map((k) => <Choice key={k} on={form.data.kind === k} onPick={() => form.setData('kind', k)} title={kinds[k].title} icon={kinds[k].icon} area={kinds[k].area} />)}</div></div>
                <div><p className="mb-2 font-semibold">VAT</p><div className="grid gap-2.5 sm:grid-cols-3" role="group" aria-label="VAT">{(Object.keys(words) as VatKind[]).map((k) => <Choice key={k} on={form.data.vat_kind === k} onPick={() => form.setData('vat_kind', k)} title={words[k][0]} note={words[k][1]} />)}</div><p className="mt-2 text-mute">Not sure? Ask your accountant.</p></div>
                <Button type="submit" icon={Check} className="sm:justify-self-start" disabled={form.processing}>{service ? 'Save' : 'Add and set the price'}</Button>
            </form>
        </Panel>
    );
}

function SetPrice({ service, today, people, onDone }: { service: Service; today: string; people: Props['people']; onDone: () => void }) {
    const form = useForm({ payer: 'cash' as Payer, amount: '', from: today, person: '' });
    const save = (e: FormEvent) => { e.preventDefault(); form.post(`/centre/prices/services/${service.id}/price`, { preserveState: true, onSuccess: (p) => { if (went(p)) form.setData('amount', ''); } }); };
    const who = people.find((p) => p.id === form.data.person);
    // One column per change of the cash price of the centre. The amounts are what people paid from that day on.
    const cash = service.history.filter((h) => h.payer === 'cash' && !h.person && h.cents !== null);
    return (
        <div className="grid items-start gap-4 xl:grid-cols-[1.2fr_1fr]">
            <Panel title={service.name} note="Prices include VAT" onBack={onDone}>
                <div className="mb-5 grid grid-cols-2 gap-2.5">
                    {(['cash', 'medical_aid'] as const).map((p) => <div key={p} data-area={p === 'cash' ? 'money' : 'centres'} className="rounded-2xl bg-k-tint p-3.5"><p>{payers[p]}</p><Amount price={service.prices[p]} />{!!service.prices[p].vat && <p className="text-[0.95rem] text-mute">VAT inside {money(service.prices[p].vat ?? 0)}</p>}</div>)}
                </div>
                <form onSubmit={save} noValidate className="grid gap-4">
                    <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="Who pays?">
                        <Choice on={form.data.payer === 'cash'} onPick={() => form.setData('payer', 'cash')} title="Cash" note="The patient pays" icon={Banknote} area="money" />
                        <Choice on={form.data.payer === 'medical_aid'} onPick={() => form.setData('payer', 'medical_aid')} title="Medical aid" note="The scheme pays" icon={ShieldCheck} area="centres" />
                    </div>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="New price" unit={`${land().moneyName}`} htmlFor="amount" error={form.errors.amount}><input id="amount" inputMode="decimal" autoComplete="off" className="num !text-2xl" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} placeholder="520" /></Field>
                        <Field label="From" htmlFor="from" error={form.errors.from}><input id="from" type="date" min={today} value={form.data.from} onChange={(e) => form.setData('from', e.target.value)} /></Field>
                    </div>
                    {people.length > 0 && (
                        <Field label="For" htmlFor="person" error={form.errors.person}>
                            <select id="person" value={form.data.person} onChange={(e) => form.setData('person', e.target.value)}><option value="">Everyone in the centre</option>{people.map((p) => <option key={p.id} value={p.id}>Only {p.name}</option>)}</select>
                            {who && <p className="mt-1.5 text-mute">Leave the price empty, and {who.name} uses the price of the centre again.</p>}
                        </Field>
                    )}
                    <Button type="submit" icon={Check} disabled={form.processing}>Save the price</Button>
                </form>
            </Panel>
            <div className="grid gap-4">
                {cash.length > 1 && <ChartCard title="Cash price" note="From each day on" first="From" labels={cash.map((h) => day(h.from).replace(/ \d{4}$/, ''))} series={[{ name: 'Price', values: cash.map((h) => (h.cents ?? 0) / 100) }]} format={(n) => `${land().sign}${n}`}><ColumnChart label="Cash price from each day on" labels={cash.map((h) => day(h.from).replace(/ \d{4}$/, ''))} series={[{ name: 'Price', values: cash.map((h) => (h.cents ?? 0) / 100) }]} format={(n) => `${land().sign}${n}`} /></ChartCard>}
                <Card title="History" note="Old prices stay, so old bills stay right">
                    {service.history.length === 0 ? <p>No price yet.</p> : <ul className="grid gap-3">{[...service.history].reverse().map((h, i) => <li key={i} className="flex items-center justify-between gap-3 border-b border-line pb-2.5 last:border-0 last:pb-0"><span><b>{payers[h.payer]}</b>{h.person && `, ${h.person}`}<span className="block text-mute">{h.from > today ? 'Starts' : 'Since'} {day(h.from)}</span></span><b className="num text-lg">{h.cents === null ? 'As the centre' : money(h.cents)}</b></li>)}</ul>}
                </Card>
            </div>
        </div>
    );
}

function Raise({ today, plan, onDone }: { today: string; plan?: Plan[]; onDone: () => void }) {
    const form = useForm({ percent: '', step: '500', from: today });
    const { percent, step, from } = form.data;
    const ready = /^-?\d{1,2}([.,]\d{1,2})?$/.test(percent) && from !== '';
    // The server works out the preview, so it is exactly what will be saved.
    useEffect(() => {
        if (!ready) return;
        const wait = setTimeout(() => router.reload({ only: ['plan'], data: { percent, step, from } }), 350);
        return () => clearTimeout(wait);
    }, [ready, percent, step, from]);
    const save = (e: FormEvent) => { e.preventDefault(); form.post('/centre/prices/raise', { onSuccess: (p) => { if (went(p)) onDone(); } }); };
    return (
        <div className="grid items-start gap-4 xl:grid-cols-2">
            <Panel title="Change all prices" note="Own prices of doctors do not change" onBack={onDone}>
                <form onSubmit={save} noValidate className="grid gap-4">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Percentage" unit="minus for lower" htmlFor="percent" error={form.errors.percent}><input id="percent" inputMode="text" className="num !text-2xl" value={percent} onChange={(e) => form.setData('percent', e.target.value)} placeholder="6,5" /></Field>
                        <Field label="From" htmlFor="raise-from" error={form.errors.from}><input id="raise-from" type="date" min={today} value={from} onChange={(e) => form.setData('from', e.target.value)} /></Field>
                    </div>
                    <div className="grid grid-cols-3 gap-2.5" role="group" aria-label="Round to">{([['100', money(100)], ['500', money(500)], ['1000', money(1000)]] as const).map(([v, t]) => <Choice key={v} on={step === v} onPick={() => form.setData('step', v)} title={t} note="Round to" />)}</div>
                    <Button type="submit" icon={TrendingUp} disabled={form.processing || !ready || !plan?.length}>{ready && plan?.length ? `Change ${plan.length} prices` : 'Change prices'}</Button>
                </form>
            </Panel>
            <Card title="Before you save" note={ready ? `From ${day(from)}` : 'Type a percentage to see the new prices'}>
                {ready && plan && (plan.length === 0 ? <p>No price would change.</p> : (
                    <table className="w-full tabular-nums"><thead><tr className="border-b-[1.5px] border-line text-left text-mute"><th className="pb-2 font-semibold">Service</th><th className="pb-2 text-right font-semibold">Now</th><th className="pb-2 text-right font-semibold">New</th></tr></thead>
                        <tbody>{plan.map((l) => <tr key={l.name + l.payer} className="border-b border-line last:border-0"><td className="py-2 pr-2">{l.name}<span className="block text-mute">{payers[l.payer]}</span></td><td className="text-right">{money(l.now)}</td><td className="text-right"><b className="num text-lg">{money(l.then)}</b></td></tr>)}</tbody></table>
                ))}
            </Card>
        </div>
    );
}

function Vat({ vat, onDone }: { vat: Props['vat']; onDone: () => void }) {
    const form = useForm({ registered: vat.registered, number: vat.number ?? '' });
    const save = (e: FormEvent) => { e.preventDefault(); form.put('/centre/prices/vat', { preserveState: true, onSuccess: (p) => { if (went(p)) onDone(); } }); };
    return (
        <Panel title="VAT" note="Prices always include VAT. This decides if the VAT part shows on bills." onBack={onDone}>
            <form onSubmit={save} noValidate className="grid gap-4">
                <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="Registered for VAT?">
                    <Choice on={!form.data.registered} onPick={() => form.setData('registered', false)} title="Not registered" note="Bills show no VAT" />
                    <Choice on={form.data.registered} onPick={() => form.setData('registered', true)} title="Registered" note={`Standard rate today: ${vat.rate}%`} />
                </div>
                {form.data.registered && <Field label="VAT number" htmlFor="number"><input id="number" inputMode="numeric" value={form.data.number} onChange={(e) => form.setData('number', e.target.value)} /><p className="mt-1.5 text-mute">{vat.hint}</p></Field>}
                <Button type="submit" icon={Check} className="sm:justify-self-start" disabled={form.processing}>Save VAT</Button>
            </form>
        </Panel>
    );
}

export default function Prices({ nextTax, today, mayChange, vat, people, services, plan, ...frame }: Props) {
    const [view, setView] = useState<View>(() => { const id = new URLSearchParams(window.location.search).get('open'); return id && mayChange ? { is: 'price', id } : { is: 'list' }; });
    const back = () => { setView({ is: 'list' }); window.scrollTo(0, 0); };
    const show = (v: View) => { setView(v); window.scrollTo(0, 0); };
    const offered = services.filter((s) => s.offered);
    const unpriced = offered.filter((s) => s.prices.cash.now === null && s.prices.medical_aid.now === null);
    const coming = services.reduce((n, s) => n + (s.prices.cash.next ? 1 : 0) + (s.prices.medical_aid.next ? 1 : 0), 0);
    const priced = offered.filter((s) => s.prices.cash.now !== null);
    const open = view.is === 'price' ? services.find((s) => s.id === view.id) : undefined;
    const perKind = (Object.keys(kinds) as Kind[]).map((k) => ({ name: kinds[k].title, value: offered.filter((s) => s.kind === k).length })).filter((r) => r.value > 0);

    return (
        <CentreShell at="prices" title="Prices" frame={frame}>
            {view.is === 'edit' && <EditService key={view.service?.id ?? 'new'} service={view.service} rate={vat.rate} onDone={back} onAdded={(id) => show({ is: 'price', id })} />}
            {open && <SetPrice key={open.id} service={open} today={today} people={people} onDone={back} />}
            {view.is === 'raise' && <Raise today={today} plan={plan} onDone={back} />}
            {view.is === 'vat' && <Vat vat={vat} onDone={back} />}
            {(view.is === 'list' || (view.is === 'price' && !open)) && (
                <>
                    <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                        <div className="min-w-60 flex-1">
                            <h2 className="text-3xl">{services.length === 0 ? 'What do you offer?' : unpriced.length > 0 ? `${unpriced.length} ${unpriced.length === 1 ? 'service needs' : 'services need'} a price` : 'Every service has a price'}</h2>
                            <p className="mt-1 text-lg">{services.length === 0 ? 'Start with nine common services, then change them as you like.' : 'Everyone sees the same price: the desk, the doctor and the patient.'}</p>
                        </div>
                        {mayChange && (
                            <div className="grid gap-2.5 max-sm:w-full sm:flex">
                                {services.length === 0
                                    ? <><Button icon={ListPlus} onClick={() => router.post('/centre/prices/starter')}>Add common services</Button><Button quiet icon={Plus} onClick={() => show({ is: 'edit', service: null })}>Add my own</Button></>
                                    : unpriced[0]
                                        ? <><Button icon={Wallet} onClick={() => show({ is: 'price', id: unpriced[0]!.id })}>Set the next price</Button><Button quiet icon={Plus} onClick={() => show({ is: 'edit', service: null })}>Add a service</Button></>
                                        : <Button icon={Plus} onClick={() => show({ is: 'edit', service: null })}>Add a service</Button>}
                            </div>
                        )}
                    </section>
                    {nextTax && <Card area="setup" title={`The VAT changes on ${day(nextTax.from)}`} note={`From ${vat.rate}% to ${percent(nextTax.rate)}`} className="mt-4"><p>Your prices have it inside, and stay as they are. So you keep {nextTax.rate / 100 > vat.rate ? 'less' : 'more'} of each. You can write new prices from that day now.</p></Card>}
                    {services.length > 0 && (
                        <>
                            {frame.new.includes('stay-prices') && mayChange && <div className="mb-4"><Button quiet icon={Banknote} onClick={() => router.visit('/centre/beds/prices')}>Prices of a stay</Button></div>}
                <Tiles tiles={[
                                { area: 'money', icon: Layers, value: String(offered.length), label: 'Services', note: services.length > offered.length ? `${services.length - offered.length} stopped` : 'All offered' },
                                { area: 'store', icon: Wallet, value: String(unpriced.length), label: 'Without a price', note: unpriced.length ? 'Cannot be billed yet' : 'All set' },
                                { area: 'control', icon: CalendarClock, value: String(coming), label: 'Coming changes', note: coming ? 'Start by themselves' : 'None planned' },
                                { area: 'setup', icon: Percent, value: vat.registered ? `${vat.rate}%` : 'No', label: 'VAT', note: vat.registered ? 'Included in prices' : 'Not registered' },
                            ]} />
                            {mayChange && <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet icon={TrendingUp} onClick={() => show({ is: 'raise' })}>Change all prices</Button><Button quiet icon={Percent} onClick={() => show({ is: 'vat' })}>VAT</Button></div>}
                            <Card title="Services" className="mt-4">
                                <List rows={services} id={(s) => s.id} caption="Services and prices" empty="No services yet." columns={[
                                    { title: 'Service', cell: (s) => <span className="flex items-center gap-3"><IconBox icon={kinds[s.kind].icon} area={kinds[s.kind].area} size={36} /><span className="min-w-0 whitespace-normal"><b className="block font-head text-lg">{s.name}</b><span className="text-mute">{s.minutes} minutes</span></span></span> },
                                    { title: 'Cash', right: true, cell: (s) => <Amount price={s.prices.cash} /> },
                                    { title: 'Medical aid', right: true, cell: (s) => <Amount price={s.prices.medical_aid} /> },
                                    ...(mayChange ? [{ title: '', right: true, cell: (s: Service) => (s.offered
                                        ? <span className="inline-flex flex-wrap justify-end gap-2"><Button className="!min-h-11 flex-1" onClick={() => show({ is: 'price', id: s.id })} aria-label={`Set the price of ${s.name}`}>Price</Button><Button quiet icon={Pencil} className="!min-h-11 !px-3" onClick={() => show({ is: 'edit', service: s })} aria-label={`Change ${s.name}`} /><Button quiet icon={CircleOff} className="!min-h-11 !px-3" onClick={() => router.post(`/centre/prices/services/${s.id}/offer`, { offered: false }, { preserveState: true })} aria-label={`Stop offering ${s.name}`} title="Stop offering" /></span>
                                        : <span className="inline-flex flex-wrap items-center justify-end gap-2"><Pill area="control" icon={CircleOff}>Stopped</Pill><Button quiet icon={Undo2} className="!min-h-11 flex-1" onClick={() => router.post(`/centre/prices/services/${s.id}/offer`, { offered: true }, { preserveState: true })} aria-label={`Offer ${s.name} again`}>Offer again</Button></span>) }] : []),
                                ]} />
                            </Card>
                            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                                {priced.length > 0 && <Card title="Cash prices" note="Highest first"><BarList format={(n) => money(n)} rows={priced.map((s) => ({ name: s.name, value: s.prices.cash.now ?? 0 })).sort((a, b) => b.value - a.value).slice(0, 8)} /></Card>}
                                <Card title="What you offer" note="Services per kind" area="setup"><BarList rows={perKind} /></Card>
                            </div>
                        </>
                    )}
                </>
            )}
        </CentreShell>
    );
}
