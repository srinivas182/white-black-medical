import { land } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { Gauge, Building2, Check, FlaskConical, Hospital, Layers, Pencil, Stethoscope, Tag, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day, money } from '@/kit/money';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

interface Price { cents: number; standard: boolean; next: { cents: number; from: string } | null; item: string; earliest: string }
interface Words { for: string; gets: string[]; standard: boolean }
interface Props extends HqFrame {
    maySell: boolean;
    /** What customers read about each package. */
    words: Record<string, Words>;
    packages: { key: string; title: string; per: string; price: Price; modules: string[]; centres: number }[];
    vendors: { key: string; title: string; what: string; per: string; price: Price }[]; shops: number;
    modules: { key: string; title: string; what: string; built: boolean; always: boolean; price: Price | null; centres: number }[];
}
const icons: Record<string, LucideIcon> = { 'solo-gp': Stethoscope, centre: Building2, diagnostics: FlaskConical, hospital: Hospital };
const areas = ['support', 'centres', 'setup', 'control'] as const;

function PriceForm({ price, onDone }: { price: Price; onDone: () => void }) {
    const least = price.earliest;
    const form = useForm({ item: price.item, price: String(price.cents / 100).replace('.', ','), from: least });
    return (
        <form noValidate onSubmit={(e) => { e.preventDefault(); form.post('/hq/packages/prices', { preserveScroll: true, onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') onDone(); } }); }} className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5">
            <Field label="Price per month" unit={`${land().moneyName}, VAT inside`} htmlFor={`p-${price.item}`} error={form.errors.price}><input id={`p-${price.item}`} inputMode="decimal" autoComplete="off" value={form.data.price} onChange={(e) => form.setData('price', e.target.value)} /></Field>
            <Field label="From" htmlFor={`f-${price.item}`} error={form.errors.from}><input id={`f-${price.item}`} type="date" min={least} value={form.data.from} onChange={(e) => form.setData('from', e.target.value)} /></Field>
            <p className="text-mute">Who pays already hears of a new price 30 days before.</p>
            <div className="flex flex-wrap gap-2.5 *:flex-auto"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save the price</Button></div>
        </form>
    );
}

/** What a customer reads on the website and when they join. */
function WordsCard({ pack, title, words, may }: { pack: string; title: string; words: Words; may: boolean }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ for: words.for, gets: words.gets.join('\n') });
    const url = `/hq/packages/${pack}/words`;
    const done = { preserveScroll: true, onSuccess: () => setOpen(false) };
    return (
        <div className="mt-4 rounded-2xl border-[1.5px] border-line p-3.5">
            <p className="flex flex-wrap items-center gap-2"><b className="flex-1 font-head text-lg">What customers read</b>{words.standard ? <Pill area="day">Standard list</Pill> : <Pill area="money">Your own list</Pill>}</p>
            {open ? (
                <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.put(url, done); }}>
                    <Field label="For whom" htmlFor={`w-${pack}`} error={form.errors.for}><input id={`w-${pack}`} maxLength={120} value={form.data.for} onChange={(e) => form.setData('for', e.target.value)} /></Field>
                    <Field label="What they get" unit="one on each line, up to 8" htmlFor={`g-${pack}`} error={form.errors.gets}><textarea id={`g-${pack}`} rows={6} maxLength={900} value={form.data.gets} onChange={(e) => form.setData('gets', e.target.value)} /></Field>
                    <div className="flex flex-wrap gap-2.5 *:flex-auto"><Button quiet onClick={() => setOpen(false)}>Back</Button>{!words.standard && <Button quiet onClick={() => router.delete(url, done)}>Use the standard list</Button>}<Button type="submit" icon={Check} disabled={form.processing}>Save the list</Button></div>
                </form>
            ) : (
                <><p className="mt-1 text-mute">{words.for}</p><ul className="mt-2 grid gap-1">{words.gets.map((g) => <li key={g} className="flex gap-2"><Check size={18} aria-hidden className="mt-1 shrink-0 text-k" />{g}</li>)}</ul>
                    {may && <Button quiet icon={Pencil} className="mt-3 w-full" aria-label={`Change what customers read about ${title}`} onClick={() => { form.setData({ for: words.for, gets: words.gets.join('\n') }); setOpen(true); }}>Change the list</Button>}</>
            )}
        </div>
    );
}

export default function Packages({ words, packages, modules, vendors, shops, maySell, ...frame }: Props) {
    const [editing, setEditing] = useState<string | null>(null);
    const examples = [...packages.map((p) => p.price), ...vendors.map((v) => v.price), ...modules.flatMap((m) => (m.price ? [m.price] : []))].filter((p) => p.standard).length;
    const show = (price: Price, unit: string, name: string) => (
        <>
            <p className="flex flex-wrap items-baseline gap-2"><b className="num text-3xl">{money(price.cents)}</b><span>per {unit} and month</span>{price.standard && <Pill area="day">Standard price</Pill>}</p>
            {price.next && <p className="mt-1 text-mute">{money(price.next.cents)} from {day(price.next.from)}</p>}
            {editing === price.item ? <PriceForm price={price} onDone={() => setEditing(null)} /> : maySell && <Button quiet icon={Pencil} className="mt-3 w-full" onClick={() => setEditing(price.item)} aria-label={`Change the price of ${name}`}>Change the price</Button>}
        </>
    );
    const toggle = (p: Props['packages'][number], key: string) => router.put(`/hq/packages/${p.key}/modules`, { modules: p.modules.includes(key) ? p.modules.filter((m) => m !== key) : [...p.modules, key] }, { preserveScroll: true });
    return (
        <HqShell at="packages" title="Packages" frame={frame}>
            <section className="hero flex items-center gap-4 rounded-3xl p-5 lg:p-7">
                <IconBox icon={Tag} />
                <div><h2 className="text-3xl">What we sell</h2><p className="mt-1 text-lg">{examples === 0 ? 'All prices are your own.' : `${examples} prices are still the standard ones. They count on invoices. Change them at any time.`}</p></div>
            </section>
            <Button quiet icon={Gauge} className="mt-4 max-sm:w-full" onClick={() => router.visit('/hq/room')}>What a centre costs us</Button>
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
                        {words[p.key] && <WordsCard pack={p.key} title={p.title} words={words[p.key]!} may={maySell} />}
                    </Card>
                ))}
            </div>
            <h2 className="mt-6 mb-1 text-2xl">For vendors</h2>
            <p className="mb-3 text-mute">{shops} {shops === 1 ? 'shop is' : 'shops are'} open. We take nothing from what they sell.</p>
            <div className="grid items-start gap-4 sm:grid-cols-2">{vendors.map((v) => <Card key={v.key} area="store" title={v.title} note={v.what}>{show(v.price, v.per, v.title)}</Card>)}</div>
            <h2 className="mt-6 mb-3 text-2xl">Add-ons</h2>
            <div className="grid items-start gap-4 sm:grid-cols-2 xl:grid-cols-3">
                {modules.filter((m) => m.price).map((m) => <Card key={m.key} title={m.title} note={m.what}>{show(m.price!, 'centre', m.title)}</Card>)}
                <Card title="Add-ons in use" note="Centres that bought it"><BarList rows={modules.filter((m) => m.price).map((m) => ({ name: m.title, value: m.centres }))} /></Card>
                <Card title="Coming later" note="Not built yet, so it cannot be sold"><ul className="grid gap-2">{modules.filter((m) => !m.built).map((m) => <li key={m.key}><b>{m.title}</b><span className="block text-mute">{m.what}</span></li>)}</ul></Card>
            </div>
        </HqShell>
    );
}
