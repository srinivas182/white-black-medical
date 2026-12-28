import { land } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { Check, DoorOpen, Pause, X } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { Photo } from '@/kit/store';
import { Button, Card, Field } from '@/kit/ui';
import { VendorLines, type VendorEvent } from '@/kit/VendorLines';
import { leftWords, LicencePill, ProductState, type LicenceLine, type ProductLine } from '@/kit/VendorShell';
import { VendorPill, type VendorRow } from './Store';

interface Full extends VendorRow { company: string; company_number: string; vat_number: string; phone: string; about: string; done: string[]; reason: string | null; person: { name: string; phone: string } | null; people: number; licences: (LicenceLine & { check: string })[]; products: ProductLine[]; sameName: boolean; log: VendorEvent[] }
const checks: Record<string, [string, string]> = {
    company: ['The company exists', `Look up the number at the ${land().offices.companies}. Name and directors must fit.`],
    person: ['It is really this person', 'Call a number you found yourself, not the one they typed.'],
    agreement: ['Agreement is signed', 'Package, returns, recalls and data protection.'],
};

/** A no, with words that the vendor reads. */
export function SayNo({ path, data = {}, onBack, label = 'Send this no' }: { path: string; data?: Record<string, string | boolean>; onBack: () => void; label?: string }) {
    const form = useForm({ reason: '' });
    form.transform((d) => ({ ...data, ...d }));
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(path, { onSuccess: onBack }); }}>
            <Field label="Why? The vendor reads this" htmlFor="reason" error={form.errors.reason}><textarea id="reason" rows={3} maxLength={300} value={form.data.reason} onChange={(e) => { form.setData('reason', e.target.value); form.clearErrors(); }} placeholder="Say what to correct" /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button type="submit" className="flex-1" disabled={form.processing}>{label}</Button></div>
        </form>
    );
}

export default function Vendor({ vendor: v, ...frame }: HqFrame & { vendor: Full }) {
    const [no, setNo] = useState('');
    const [busy, setBusy] = useState(false);
    const base = `/hq/store/vendors/${v.id}`;
    const wait = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
    const tick = (key: string) => router.put(`${base}/checks`, { checks: v.done.includes(key) ? v.done.filter((k) => k !== key) : [...v.done, key] }, wait);
    const missing = Object.keys(checks).filter((k) => !v.done.includes(k)).length;
    const isNew = v.stage === 'new';
    const rows: [string, string][] = [['Company', v.company], ['Company number', v.company_number], ['VAT number', v.vat_number || 'None'], ['Town', v.town], ['Phone', v.phone], ...(v.person ? [['Admin', `${v.person.name}, ${v.person.phone}`] as [string, string]] : []), ['People with access', String(v.people)], ['Asked', v.asked]];
    return (
        <HqShell at="store" title={`Vendor ${v.number}`} frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{v.name}</h2><p className="mt-2"><VendorPill stage={v.stage} /></p>{v.reason && <p className="mt-2">{v.reason}</p>}</div>
                {frame.maySeeInvoices && (v.stage === 'active' || v.stage === 'paused') && <Button quiet className="max-sm:w-full" onClick={() => router.visit(`/hq/invoices/vendors/${v.id}`)}>Package and invoices</Button>}
                <Button quiet className="max-sm:w-full" onClick={() => router.visit('/hq/store')}>Whole store</Button>
            </section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">
                    {isNew && (
                        <Card title="Three checks" note="Tick each one when you have done it">
                            <ul className="grid gap-2.5">{Object.entries(checks).map(([key, [title, how]]) => { const on = v.done.includes(key); return (
                                <li key={key}><button type="button" role="checkbox" aria-checked={on} disabled={busy} onClick={() => tick(key)} className={`flex w-full items-center gap-3.5 rounded-2xl border-2 p-3.5 text-left ${on ? 'border-k bg-k-tint' : 'border-line'}`}><span className={`grid size-8 shrink-0 place-items-center rounded-xl border-2 ${on ? 'border-k bg-k text-white' : 'border-[#8b94a8]'}`}>{on && <Check size={20} aria-hidden />}</span><span><b className="font-head text-lg">{title}</b><span className="block text-mute">{how}</span></span></button></li>
                            ); })}</ul>
                            {v.sameName && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5">Another vendor has this name. Ask if it is the same company.</p>}
                            <div className="mt-4">{no === 'vendor' ? <SayNo path={`${base}/answer`} data={{ answer: 'refuse' }} onBack={() => setNo('')} /> : <div className="flex flex-wrap gap-2.5"><Button quiet icon={X} onClick={() => setNo('vendor')}>Say no</Button><Button icon={DoorOpen} className="flex-1" disabled={busy || missing > 0} onClick={() => router.post(`${base}/answer`, { answer: 'approve' }, wait)}>{missing > 0 ? `${missing} ${missing === 1 ? 'check' : 'checks'} to do` : 'Yes, open the shop'}</Button></div>}</div>
                        </Card>
                    )}
                    <Card title="Licences">
                        {v.licences.length === 0 && <p>None yet. This vendor can only sell what needs no licence.</p>}
                        <ul className="grid gap-3">{v.licences.map((l) => (
                            <li key={l.id} className="rounded-2xl border-[1.5px] border-line p-3.5">
                                <div className="flex flex-wrap items-start justify-between gap-2"><span className="min-w-0"><b className="font-head text-lg">{l.title}</b><span className="block">Number {l.number}</span><span className="block text-mute">Until {day(l.ends)}, {leftWords(l.left).toLowerCase()}</span></span><LicencePill state={l.state} /></div>
                                {l.reason && <p className="mt-1.5">{l.reason}</p>}
                                {l.state === 'waiting' && <p className="mt-2.5 rounded-2xl bg-k-tint p-3">{l.check}</p>}
                                <div className="mt-2.5">{no === l.id ? <SayNo path={`/hq/store/licences/${l.id}/answer`} data={{ yes: false }} onBack={() => setNo('')} /> : <div className="flex flex-wrap gap-2.5"><a href={`/hq/store/licences/${l.id}/picture`} target="_blank" rel="noreferrer" aria-label={`Photo of licence ${l.number}`} className="inline-flex min-h-12 items-center rounded-2xl border-[1.5px] border-line px-4 font-head font-bold">Photo</a>{l.state === 'waiting' && <><Button quiet icon={X} aria-label={`Say no to licence ${l.number}`} onClick={() => setNo(l.id)}>No</Button><Button icon={Check} className="flex-1" aria-label={`Licence ${l.number} is good`} disabled={busy} onClick={() => router.post(`/hq/store/licences/${l.id}/answer`, { yes: true }, wait)}>I looked it up, it is good</Button></>}</div>}</div>
                            </li>
                        ))}</ul>
                    </Card>
                    {(v.stage === 'active' || v.stage === 'paused') && (
                        <Card title={v.stage === 'active' ? 'Close the shop for now' : 'Open the shop again'} note={v.stage === 'active' ? 'All its products are gone at once. Use it for unsafe goods or no answers to complaints.' : 'Its products come back.'}>
                            {v.stage === 'paused' ? <Button icon={DoorOpen} disabled={busy} onClick={() => router.post(`${base}/answer`, { answer: 'open' }, wait)}>Open it again</Button> : no === 'pause' ? <SayNo path={`${base}/answer`} data={{ answer: 'pause' }} label="Close the shop" onBack={() => setNo('')} /> : <Button quiet icon={Pause} onClick={() => setNo('pause')}>Close for now</Button>}
                        </Card>
                    )}
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card title="Who they are"><dl className="grid gap-2.5">{rows.map(([k, val]) => <div key={k} className="flex flex-wrap justify-between gap-x-4 border-b border-line pb-2.5 last:border-0 last:pb-0"><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{val}</dd></div>)}</dl></Card>
                    <Card title="Products">
                        <List rows={v.products} id={(p) => p.id} caption="Products" empty="No products yet." columns={[
                            { title: 'Product', cell: (p) => <span className="flex min-w-0 items-center gap-3"><Photo src={p.photo} alt="" group={p.group} className="size-12 shrink-0 rounded-xl !object-cover" /><b className="min-w-0 break-words">{p.name}</b></span> }, { title: 'Price', right: true, cell: (p) => money(p.price) }, { title: 'State', cell: (p) => <ProductState p={p} /> },
                            { title: '', right: true, cell: (p) => <Button quiet className="!min-h-11" aria-label={`Read ${p.name}`} onClick={() => router.visit(`/hq/store/products/${p.id}`)}>Read</Button> },
                        ]} />
                    </Card>
                    <Card title="What happened"><VendorLines log={v.log} /></Card>
                </div>
            </div>
        </HqShell>
    );
}
