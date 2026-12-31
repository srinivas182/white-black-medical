import { router, useForm } from '@inertiajs/react';
import { CalendarDays, Check, FileText, Globe, HeartPulse, Hourglass, Pencil, Plus, ShoppingBag, Truck, Users, Video, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { InvoicePill, LateNotice, units, type PackageModule, type PackageOfCentre } from '@/kit/invoice';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

const icons: Record<string, LucideIcon> = { base: HeartPulse, diary: CalendarDays, online: Globe, queue: Users, video: Video, claims: FileText, store: Truck };

function Module({ m, mayBuy, first }: { m: PackageModule; mayBuy: boolean; first: string }) {
    const [asking, setAsking] = useState<'buy' | 'stop' | null>(null);
    const [busy, setBusy] = useState(false);
    const send = (step: 'buy' | 'stop' | 'ask') => router.post(`/centre/package/${m.key}/${step}`, {}, { onStart: () => setBusy(true), onFinish: () => { setBusy(false); setAsking(null); } });
    const has = m.state === 'inside' || m.state === 'addon' || m.state === 'ending';
    return (
        <li className={`flex flex-col gap-3 rounded-3xl border-[1.5px] p-4 ${has ? 'border-k-light bg-k-tint' : 'border-line'}`} data-area={has ? 'money' : 'control'}>
            <div className="flex items-start gap-3"><IconBox icon={icons[m.key] ?? ShoppingBag} /><div className="min-w-0 flex-1"><h3 className="text-xl">{m.title}</h3><p>{m.what}</p></div></div>
            <p className="flex flex-wrap items-center gap-2">
                {m.state === 'inside' && <Pill area="money" icon={Check}>In your package</Pill>}
                {m.state === 'addon' && <Pill area="support" icon={Check}>Add-on</Pill>}
                {m.state === 'ending' && <Pill area="day" icon={Hourglass}>Open until {day(m.until!)}</Pill>}
                {m.state === 'paused' && <Pill area="store" icon={Hourglass}>Closed until the invoice is paid</Pill>}
                {m.state === 'coming' && <Pill area="setup" icon={Hourglass}>Coming later</Pill>}
                {m.price && m.state !== 'inside' && <><b className="num text-xl">{money(m.price.cents)}</b><span>per month</span></>}
            </p>
            {m.wishedBy && !has && <p className="font-semibold">{m.wishedBy} asks for this.</p>}
            {asking && m.price && (
                <div className="rounded-2xl bg-white p-3.5">
                    <p>{asking === 'buy' ? <>It opens at once. The rest of this month is free. From {day(first)} you pay <b>{money(m.price.cents)}</b> per month, VAT inside. You can stop at the end of any month.</> : 'It stays open until the end of this month. What you wrote in it is kept.'}</p>
                    <div className="mt-3 flex flex-wrap gap-2.5 *:flex-auto"><Button quiet onClick={() => setAsking(null)}>Back</Button><Button disabled={busy} onClick={() => send(asking)}>{asking === 'buy' ? `Yes, buy ${m.title}` : 'Yes, stop it'}</Button></div>
                </div>
            )}
            {!asking && <div className="mt-auto">
                {mayBuy && (m.state === 'closed' || m.state === 'ending') && <Button icon={Plus} className="w-full" onClick={() => setAsking('buy')} aria-label={`${m.state === 'ending' ? 'Keep' : 'Add'} ${m.title}`}>{m.state === 'ending' ? 'Keep it' : 'Add'}</Button>}
                {mayBuy && m.state === 'addon' && <Button quiet className="w-full" onClick={() => setAsking('stop')} aria-label={`Stop ${m.title}`}>Stop</Button>}
                {!mayBuy && m.state === 'closed' && !m.wishedBy && <Button quiet className="w-full" disabled={busy} onClick={() => send('ask')} aria-label={`Ask the owner for ${m.title}`}>Ask the owner</Button>}
            </div>}
        </li>
    );
}

function Account({ account, centre, onDone }: { account: PackageOfCentre['account']; centre: string; onDone: () => void }) {
    const form = useForm({ name: account.name || centre, address: account.address, vat: account.vat });
    return (
        <form noValidate onSubmit={(e) => { e.preventDefault(); form.put('/centre/package/account', { onSuccess: onDone }); }} className="grid gap-4">
            <Field label="Name on the invoice" htmlFor="name" error={form.errors.name}><input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
            <Field label="Address" htmlFor="address" error={form.errors.address}><textarea id="address" rows={3} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} /></Field>
            <Field label="VAT number" unit="if you have one" htmlFor="vat" error={form.errors.vat}><input id="vat" inputMode="numeric" value={form.data.vat} onChange={(e) => form.setData('vat', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} className="flex-1" disabled={form.processing}>Save</Button></div>
        </form>
    );
}

export default function Package({ package: p, modules, next: n, account, invoices, late, mayBuy, partner = null, ...frame }: CentreFrame & PackageOfCentre & { /** Who told this centre about us. */ partner?: { name: string; since: string; shares: boolean } | null; mayBuy: boolean }) {
    const [editing, setEditing] = useState(false);
    const open = modules.filter((m) => ['inside', 'addon', 'ending'].includes(m.state)).length;
    return (
        <CentreShell at={frame.can.connect ? 'settings' : 'package'} title="Package" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{p.title}</h2><p className="mt-1 text-lg">{open} modules open. We charge for the package only, never a part of what you earn.</p></div>
                <p><span className="block">{n.billed ? `From ${day(n.from)}` : 'Would be'}</span><b className="num text-3xl">{money(n.total)}</b><span className="block text-mute">per month, VAT inside</span></p>
            </section>
            {late && <LateNotice late={late} onOpen={() => router.visit(`/centre/package/invoices/${late.id}`)} />}
            <h2 className="mt-6 mb-3 text-2xl">What you have, and can add</h2>
            <ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">{modules.map((m) => <Module key={m.key} m={m} mayBuy={mayBuy} first={n.from} />)}</ul>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="Next month" note={n.billed ? `Invoice at the start of ${day(n.from).slice(2)}` : 'You are not billed yet. HQ agrees the first month with you.'}>
                    <ul className="grid gap-2.5">{n.lines.map((l) => <li key={l.title} className="flex justify-between gap-4 border-b border-line pb-2.5"><span><b>{l.title}</b><span className="block text-mute">{units(l)} × {money(l.price)}</span></span><span className="tabular-nums">{money(l.amount)}</span></li>)}</ul>
                    <p className="mt-3 flex items-baseline justify-between"><b className="text-lg">Together</b><b className="num text-2xl">{money(n.total)}</b></p>
                    {p.per === 'doctor' && <p className="mt-3 text-mute">Doctors who have come in are counted on the first day of the month. All other staff are free.</p>}
                </Card>
                <Card title="On your invoices" action={mayBuy && !editing ? <Button quiet icon={Pencil} className="!min-h-11 !px-3 !text-base" onClick={() => setEditing(true)}>Change</Button> : undefined}>
                    {editing ? <Account account={account} centre={frame.centre.name} onDone={() => setEditing(false)} /> : <><b>{account.name || frame.centre.name}</b><p className="whitespace-pre-line">{account.address || 'No address yet'}</p>{account.vat && <p>VAT number {account.vat}</p>}</>}
                </Card>
            </div>
            {partner && <Card area="store" title={`${partner.name} told you about us`} className="mt-4"><p className="max-w-[70ch] break-words">This company gets a fee from us out of what you pay for your package. You do not pay more. It sees the name of your centre, if it is open, and its own fee. It never sees patients, bills of patients or people.</p>
                <p className="mt-2 font-semibold">{partner.shares ? 'It also sees your package and the steps of your set-up.' : 'It does not see how far your set-up is.'}</p>
                {mayBuy && <Button quiet className="mt-3 max-sm:w-full" onClick={() => router.post('/centre/package/partner', { yes: !partner.shares }, { preserveScroll: true })}>{partner.shares ? 'Close it again' : 'Let it see, so it can help'}</Button>}</Card>}
            <Card title="Invoices from us" className="mt-4">
                <List rows={invoices} id={(i) => i.id} caption="Invoices" empty="No invoice yet." columns={[
                    { title: 'Month', cell: (i) => <b className="font-head text-lg">{i.month}</b> }, { title: 'Number', cell: (i) => i.number }, { title: 'Pay until', cell: (i) => day(i.due) },
                    { title: 'Total', right: true, cell: (i) => money(i.total) }, { title: 'State', cell: (i) => <InvoicePill state={i.state} /> },
                    { title: '', right: true, cell: (i) => <Button quiet className="!min-h-11" onClick={() => router.visit(`/centre/package/invoices/${i.id}`)} aria-label={`Open invoice ${i.number}`}>Open</Button> },
                ]} />
            </Card>
        </CentreShell>
    );
}
