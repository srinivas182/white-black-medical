import { router, useForm } from '@inertiajs/react';
import { Building2, Check, FlaskConical, Hospital, Layers, Pencil, Stethoscope, Tag, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Example } from '@/kit/invoice';
import { day, money } from '@/kit/money';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

interface Price { cents: number; example: boolean; next: { cents: number; from: string } | null; item: string }
interface Props extends HqFrame {
    maySell: boolean; earliest: { first: string; later: string };
    packages: { key: string; title: string; per: string; price: Price; modules: string[]; centres: number }[];
    modules: { key: string; title: string; what: string; built: boolean; always: boolean; price: Price | null; centres: number }[];
}
const icons: Record<string, LucideIcon> = { 'solo-gp': Stethoscope, centre: Building2, diagnostics: FlaskConical, hospital: Hospital };
const areas = ['support', 'centres', 'setup', 'control'] as const;

function PriceForm({ price, earliest, onDone }: { price: Price; earliest: Props['earliest']; onDone: () => void }) {
    const least = price.example ? earliest.first : earliest.later;
    const form = useForm({ item: price.item, price: price.example ? '' : String(price.cents / 100).replace('.', ','), from: least });
    return (
        <form noValidate onSubmit={(e) => { e.preventDefault(); form.post('/hq/packages/prices', { preserveScroll: true, onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') onDone(); } }); }} className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5">
            <Field label="Price per month" unit="rand, VAT inside" htmlFor={`p-${price.item}`} error={form.errors.price}><input id={`p-${price.item}`} inputMode="decimal" autoComplete="off" value={form.data.price} onChange={(e) => form.setData('price', e.target.value)} /></Field>
            <Field label="From" htmlFor={`f-${price.item}`} error={form.errors.from}><input id={`f-${price.item}`} type="date" min={least} value={form.data.from} onChange={(e) => form.setData('from', e.target.value)} /></Field>
            {!price.example && <p className="text-mute">Centres hear of a new price 30 days before.</p>}
            <div className="flex flex-wrap gap-2.5 *:flex-auto"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save the price</Button></div>
        </form>
    );
}

export default function Packages({ packages, modules, maySell, earliest, ...frame }: Props) {
    const [editing, setEditing] = useState<string | null>(null);
    const examples = [...packages.map((p) => p.price), ...modules.flatMap((m) => (m.price ? [m.price] : []))].filter((p) => p.example).length;
    const show = (price: Price, unit: string, name: string) => (
        <>
            <p className="flex flex-wrap items-baseline gap-2"><b className="num text-3xl">{money(price.cents)}</b><span>per {unit} and month</span>{price.example && <Example />}</p>
            {price.next && <p className="mt-1 text-mute">{money(price.next.cents)} from {day(price.next.from)}</p>}
            {editing === price.item ? <PriceForm price={price} earliest={earliest} onDone={() => setEditing(null)} /> : maySell && <Button quiet icon={Pencil} className="mt-3 w-full" onClick={() => setEditing(price.item)} aria-label={`Set the price of ${name}`}>Set the price</Button>}
        </>
    );
    const toggle = (p: Props['packages'][number], key: string) => router.put(`/hq/packages/${p.key}/modules`, { modules: p.modules.includes(key) ? p.modules.filter((m) => m !== key) : [...p.modules, key] }, { preserveScroll: true });
    return (
        <HqShell at="packages" title="Packages" frame={frame}>
            <section className="hero flex items-center gap-4 rounded-3xl p-5 lg:p-7">
                <IconBox icon={Tag} />
                <div><h2 className="text-3xl">{examples === 0 ? 'All prices are set' : `${examples} prices are still examples`}</h2><p className="mt-1 text-lg">{examples === 0 ? 'We sell packages and add-ons. Nothing else.' : 'Nobody gets a real invoice before you set the real prices.'}</p></div>
            </section>
            <h2 className="mt-6 mb-3 text-2xl">Packages</h2>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                {packages.map((p, i) => (
                    <Card key={p.key} area={areas[i % 4]}>
                        <div className="mb-3 flex items-center gap-3"><IconBox icon={icons[p.key] ?? Layers} /><h3 className="flex-1 text-2xl">{p.title}</h3><Pill area="centres">{p.centres} {p.centres === 1 ? 'centre' : 'centres'}</Pill></div>
                        {show(p.price, p.per, p.title)}
                        <div className="mt-4 grid gap-2" role="group" aria-label={`Modules of ${p.title}`}>
                            {modules.filter((m) => m.built).map((m) => {
                                const on = m.always || p.modules.includes(m.key);
                                return <button key={m.key} type="button" role="switch" aria-checked={on} disabled={m.always || !maySell} onClick={() => toggle(p, m.key)} aria-label={`${m.title} in ${p.title}`} className="flex min-h-12 items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line px-3.5 py-2 text-left"><span>{m.title}{m.always && <span className="block text-mute">In every package</span>}</span><span className={`flex h-7 w-12 shrink-0 items-center rounded-full p-1 ${on ? 'justify-end bg-k' : 'bg-[#8b94a8]'}`}><span className="size-5 rounded-full bg-white" /></span></button>;
                            })}
                        </div>
                    </Card>
                ))}
            </div>
            <h2 className="mt-6 mb-3 text-2xl">Add-ons</h2>
            <div className="grid items-start gap-4 sm:grid-cols-2 xl:grid-cols-3">
                {modules.filter((m) => m.price).map((m) => <Card key={m.key} title={m.title} note={m.what}>{show(m.price!, 'centre', m.title)}</Card>)}
                <Card title="Add-ons in use" note="Centres that bought it"><BarList rows={modules.filter((m) => m.price).map((m) => ({ name: m.title, value: m.centres }))} /></Card>
                <Card title="Coming later" note="Not built yet, so it cannot be sold"><ul className="grid gap-2">{modules.filter((m) => !m.built).map((m) => <li key={m.key}><b>{m.title}</b><span className="block text-mute">{m.what}</span></li>)}</ul></Card>
            </div>
        </HqShell>
    );
}
