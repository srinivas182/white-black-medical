import { learnedWords, listStates, stayUnits, type DepositRule, type StayPriceBoard, type StayUnit } from '@bwm/domain/stay-prices';
import { money } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { FileText, ListChecks, Plus, TrendingUp, UserX } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Start({ b, onDone }: { b: StayPriceBoard; onDone: () => void }) {
    const form = useForm({ own: true, scheme: '', plan: '', from: '', copy: '', raise: '' });
    const old = b.lists.filter((l) => l.state === 'now' || l.state === 'later');
    return (
        <Card title="A new list" className="mt-4"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, copy: d.copy || null, raise: d.raise || null })); form.post('/centre/beds/prices/lists'); }}>
            <Chips label="For whom?" options={[['own', 'People who pay themselves'], ['aid', 'A medical aid']]} value={form.data.own ? 'own' : 'aid'} onPick={(v) => form.setData('own', v === 'own')} />
            <div className="grid gap-4 sm:grid-cols-2">
                {!form.data.own && <><Field label="Medical aid" unit="written as in the files of your patients" htmlFor="new-scheme" error={form.errors.scheme}><input id="new-scheme" maxLength={80} autoComplete="off" value={form.data.scheme} onChange={(e) => { form.setData('scheme', e.target.value); form.clearErrors('scheme'); }} /></Field><Field label="Plan" unit="empty for every plan" htmlFor="new-plan" error={form.errors.plan}><input id="new-plan" maxLength={80} autoComplete="off" value={form.data.plan} onChange={(e) => form.setData('plan', e.target.value)} /></Field></>}
                <Field label="First day" htmlFor="new-from" error={form.errors.from}><input id="new-from" type="date" min={b.today} value={form.data.from} onChange={(e) => { form.setData('from', e.target.value); form.clearErrors('from'); }} /></Field>
                {old.length > 0 && <Field label="Begin with" htmlFor="new-copy"><select id="new-copy" value={form.data.copy} onChange={(e) => form.setData('copy', e.target.value)}><option value="">An empty list</option>{old.map((l) => <option key={l.id} value={l.id}>{l.name}, from {day(l.from)}</option>)}</select></Field>}
                {form.data.copy && <Field label="Raise all prices by" unit="percent, 0 for none" htmlFor="new-raise" error={form.errors.raise}><input id="new-raise" inputMode="decimal" maxLength={6} value={form.data.raise} onChange={(e) => form.setData('raise', e.target.value)} /></Field>}
            </div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Make the list</Button></div>
        </form></Card>
    );
}

function Rule({ r, may }: { r: DepositRule; may: boolean }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ who: r.who, way: r.way, percent: r.percent ? String(r.percent) : '', cents: r.cents ? String(r.cents / 100) : '' });
    const who = r.who === 'own' ? 'People who pay themselves' : 'People with a medical aid';
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5"><b className="font-head text-lg">{who}</b><p>{r.way === 'none' ? 'We ask for nothing.' : r.way === 'part' ? `${r.percent}% of what the patient pays at most.` : `${money(r.cents!)} for everybody.`}</p>
            {may && (open ? <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/prices/rule', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOpen(false); } }); }}>
                <Chips label="How much?" about={who} options={[['none', 'Ask for nothing'], ['part', 'A part'], ['fixed', 'The same for everybody']]} value={form.data.way} onPick={(v) => { form.setData('way', v); form.clearErrors(); }} />
                {form.data.way === 'part' && <Field label="Percent of what the patient pays at most" htmlFor={`rule-${r.who}`} error={form.errors.percent}><input id={`rule-${r.who}`} inputMode="numeric" maxLength={3} value={form.data.percent} onChange={(e) => form.setData('percent', e.target.value)} /></Field>}
                {form.data.way === 'fixed' && <Field label="Amount" htmlFor={`rule-${r.who}`} error={form.errors.cents}><input id={`rule-${r.who}`} inputMode="decimal" maxLength={15} value={form.data.cents} onChange={(e) => form.setData('cents', e.target.value)} /></Field>}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" disabled={form.processing}>Save the rule</Button></div></form>
                : <Button quiet className={`${small} mt-2`} aria-label={`Change the rule: ${who}`} onClick={() => setOpen(true)}>Change the rule</Button>)}</li>
    );
}

function Things({ b }: { b: StayPriceBoard }) {
    const form = useForm<{ name: string; unit: StayUnit | ''; ward: string }>({ name: '', unit: '', ward: '' });
    return (
        <Card title="What a stay is made of" note="Your own words. We put none in">
            {b.items.length === 0 ? <p>Nothing yet. For example: a night in Ward A, a minute in the theatre, a package for a birth.</p> : <ul className="grid gap-2">{b.items.map((i) => <li key={i.id} className="flex flex-wrap items-center gap-x-3 rounded-xl bg-[#f4f6fb] px-3 py-1.5"><span className="min-w-36 flex-1 break-words">{i.name}<span className="block text-mute">Counted by: {stayUnits[i.unit].toLowerCase()}{i.ward && `, for ${i.ward}`}</span></span>{b.can.write && <Button quiet className={small} aria-label={`Not sold any more: ${i.name}`} onClick={() => router.post(`/centre/beds/prices/items/${i.id}/off`, {}, { preserveScroll: true })}>Take off</Button>}</li>)}</ul>}
            {b.can.write && <form noValidate className="mt-4 grid gap-3 border-t border-line pt-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, ward: d.ward || null }) as never); form.post('/centre/beds/prices/items', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.reset(); } }); }}>
                <Field label="Add something" htmlFor="item-name" error={form.errors.name}><input id="item-name" maxLength={100} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
                <Chips label="How is it counted?" options={Object.entries(stayUnits) as [StayUnit, string][]} value={form.data.unit} onPick={(v) => { form.setData('unit', v); form.clearErrors('unit'); }} error={form.errors.unit} />
                {(form.data.unit === 'night' || form.data.unit === 'day') && b.wards.length > 0 && <Chips label="For which ward?" about="For the ward" options={[['', 'Any'], ...b.wards.map((w) => [w.id, w.name] as [string, string])]} value={form.data.ward} onPick={(v) => form.setData('ward', v)} />}
                <Button type="submit" quiet icon={Plus} className="justify-self-start" disabled={form.processing}>Add it</Button></form>}
        </Card>
    );
}

/** The price lists of a hospital, its rule for deposits, and how close its estimates were. */
export default function StayPrices({ board: b, ...frame }: CentreFrame & { board: StayPriceBoard }) {
    const [makes, setMakes] = useState(false);
    const [old, setOld] = useState(false);
    const now = b.lists.filter((l) => l.state === 'now');
    const waiting = b.lists.filter((l) => l.state === 'waiting');
    const w = learnedWords(b.learned.rows);
    const last = b.learned.rows.slice(0, 8).reverse();
    const series = [{ name: 'Told', values: last.map((r) => r.told) }, { name: 'Billed', values: last.map((r) => r.billed) }];
    const nobody = b.missing.reduce((n, m) => n + m.many, 0);
    const go = (id: string) => router.visit(`/centre/stay-lists/${id}`);
    return (
        <CentreShell at="beds" title="Prices of a stay" frame={frame}>
            <BedTabs at="prices" can={{ ask: false, setup: false }} ahead={b.can.beds && frame.new.includes('stay-ahead')} admits={b.can.beds && frame.new.includes('admissions')} board={b.can.beds} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{waiting.length ? `${waiting.length} ${waiting.length === 1 ? 'list waits' : 'lists wait'} for a yes` : now.length === 0 ? 'No list counts yet' : nobody ? `${nobody} ${nobody === 1 ? 'person comes' : 'people come'} without a price list` : 'Every person who comes has a price list'}</h2><p className="mt-1 text-lg">Your own prices, for each medical aid. A second person says yes before a list counts.</p></div>{b.can.write && !makes && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setMakes(true)}>A new list</Button>}</section>
            {makes && <Start b={b} onDone={() => setMakes(false)} />}
            <Tiles tiles={[
                { area: 'money', icon: ListChecks, value: String(now.length), label: 'Lists count now' }, { area: 'support', icon: FileText, value: String(waiting.length), label: 'Wait for a yes' },
                { area: 'day', icon: UserX, value: String(nobody), label: 'Come in 30 days without a list' }, { area: 'centres', icon: TrendingUp, value: w.all ? `${w.higher} of ${w.all}` : 'None yet', label: 'Bills higher than the estimate' },
            ]} />
            {b.missing.length > 0 && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4 break-words"><b>No list counts for:</b> {b.missing.map((m) => `${m.name} (${m.many})`).join(', ')}.</p>}
            <Card title="Lists" className="mt-4" action={b.lists.some((l) => l.state === 'old') ? <Button quiet className={small} onClick={() => setOld(!old)}>{old ? 'Hide old lists' : 'Show old lists'}</Button> : undefined}>
                <List rows={b.lists.filter((l) => old || l.state !== 'old')} id={(l) => l.id} caption="Lists" empty="No list yet." columns={[
                    { title: 'For', cell: (l) => <b className="font-head text-lg break-words">{l.name}</b> }, { title: 'From', cell: (l) => day(l.from) }, { title: 'Prices', right: true, cell: (l) => <span className="num">{l.many}</span> },
                    { title: 'State', cell: (l) => <Pill area={listStates[l.state].area}>{listStates[l.state].words}</Pill> }, { title: '', right: true, cell: (l) => <Button quiet className={small} aria-label={`Open: ${l.name}, ${listStates[l.state].words}`} onClick={() => go(l.id)}>Open</Button> },
                ]} />
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Things b={b} />
                <div className="grid gap-4">
                    <Card title="How much do we ask before?" note="The program only proposes it. A person asks, and an emergency never waits"><ul className="grid gap-3">{b.rules.map((r) => <Rule key={`${r.who}${r.way}${r.percent}${r.cents}`} r={r} may={b.can.agree} />)}</ul></Card>
                    {b.learned.rows.length > 0 ? <ChartCard title="Told, and billed" note={w.average === null ? 'The last stays' : `On average the bill was ${Math.abs(w.average)}% ${w.average >= 0 ? 'higher' : 'lower'}`} first="Stay" labels={last.map((r) => r.name)} series={series} format={money}><ColumnChart side label="Told and billed for each stay" labels={last.map((r) => r.name.replace('Stay ', ''))} series={series} format={money} /></ChartCard>
                        : <Card title="Told, and billed"><p>Nothing to compare yet. After a stay, open its estimate and choose its bills.</p></Card>}
                    {b.learned.waits > 0 && <p className="text-mute">{b.learned.waits} {b.learned.waits === 1 ? 'stay has' : 'stays have'} an estimate, but nobody has chosen the bills yet.</p>}
                </div>
            </div>
        </CentreShell>
    );
}
