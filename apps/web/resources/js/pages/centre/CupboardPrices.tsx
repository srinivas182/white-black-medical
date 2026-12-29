import { newKey } from '@bwm/domain/bill';
import { money } from '@bwm/domain/place';
import { amountWords, type ChargeItem, type ChargePage } from '@bwm/domain/ward-stock';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Banknote, CircleHelp, CircleOff, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList } from '@/kit/charts';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { when } from '@/kit/shelf';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

function One({ i, prices }: { i: ChargeItem; prices: ChargePage['prices'] }) {
    const open = i.state === 'open' || i.state === 'gone';
    const [edit, setEdit] = useState(false);
    const form = useForm({ key: newKey(), item: i.id, price: i.state === 'price' ? (i.price ?? '') : '' });
    const post = (more: Record<string, unknown>) => { form.transform((d) => ({ ...d, key: newKey(), ...more }) as never); form.post('/centre/beds/cupboards/prices', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setEdit(false); } }); };
    const said = i.state === 'free' ? 'Nothing is charged' : i.state === 'price' ? prices.find((p) => p.id === i.price)?.name : i.state === 'gone' ? 'The price is not sold any more' : 'Nobody has said it yet';
    return (
        <li className={`grid content-start gap-3 rounded-2xl border-2 p-3.5 ${open && i.used > 0 ? 'border-k' : 'border-line'}`}>
            <h3 className="text-lg break-words">{i.name}<span className="block font-body text-base font-normal text-mute">{i.used === 0 ? 'Not used yet' : `${amountWords(i.used, i.unit)} used for ${i.people} ${i.people === 1 ? 'patient' : 'patients'}`}</span></h3>
            {open || edit ? <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); post({}); }}>
                <Field label="Which price is it?" unit={`for ${amountWords(1, i.unit)}`} htmlFor={`p-${i.id}`} error={form.errors.price}><select id={`p-${i.id}`} aria-label={`Which price is it? ${i.name}`} value={form.data.price} onChange={(e) => { form.setData('price', e.target.value); form.clearErrors(); }}><option value="">Choose</option>{prices.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>
                <div className="flex flex-wrap gap-2.5"><Button type="submit" className={small} disabled={form.processing} aria-label={`Save the price of ${i.name}`}>Save</Button><Button quiet className={small} disabled={form.processing} aria-label={`Charge nothing for ${i.name}`} onClick={() => post({ free: true, price: null })}>Charge nothing</Button>{edit && <Button quiet className={small} onClick={() => setEdit(false)}>Back</Button>}</div>
            </form> : <><p><b>{said}</b>{i.by && <span className="block text-mute">{i.by.name}, {when(i.by.at)}</span>}</p><Button quiet className={`${small} justify-self-start`} aria-label={`Change ${i.name}`} onClick={() => setEdit(true)}>Change</Button></>}
        </li>
    );
}

/** The office says once which price belongs to a thing. From then on each stay has its sum. */
export default function CupboardPrices({ list: l, ...frame }: CentreFrame & { list: ChargePage }) {
    const waits = (i: ChargeItem) => i.state === 'open' || i.state === 'gone';
    const open = l.items.filter((i) => waits(i) && i.used > 0).length;
    const [only, setOnly] = useState<'open' | 'all'>(l.items.some(waits) ? 'open' : 'all');
    const rows = l.items.filter((i) => only === 'all' || waits(i)).sort((a, b) => Number(waits(b)) - Number(waits(a)) || b.used - a.used);
    const top = [...l.items].filter((i) => i.used > 0).sort((a, b) => b.people - a.people).slice(0, 6).map((i) => ({ name: i.name, value: i.people }));
    return (
        <CentreShell at="beds" title="What is charged" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/cupboards')}>Cupboards</Button><Button quiet onClick={() => router.visit('/centre/beds/prices')}>Prices of a stay</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{open === 0 ? 'Everything that was used has an answer' : `${open} ${open === 1 ? 'thing waits' : 'things wait'} for a price`}</h2><p className="mt-1 text-lg">Say it once. The sum comes from the price list that your hospital has agreed on. Nothing is billed by itself.</p></section>
            <Tiles tiles={[
                { area: 'day', icon: CircleHelp, value: String(open), label: 'Used, without an answer' }, { area: 'money', icon: Banknote, value: money(l.stays.reduce((n, s) => n + s.today, 0)), label: 'Today, with a price' },
                { area: 'centres', icon: UsersRound, value: String(l.stays.length), label: 'Patients now' }, { area: 'control', icon: CircleOff, value: String(l.items.filter((i) => i.state === 'free').length), label: 'Not charged' },
            ]} />
            <Card area="money" title="Things" className="mt-4">
                {l.prices.length === 0 && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>There is nothing yet that is counted by the piece.</b> Write it first, under "Prices of a stay".</p>}
                <div className="mb-3"><Chips label="Which ones?" options={[['open', `Without an answer (${l.items.filter(waits).length})`], ['all', `All (${l.items.length})`]]} value={only} onPick={setOnly} /></div>
                {rows.length === 0 ? <p>Nothing here. Good.</p> : <ul className="grid gap-3 lg:grid-cols-2 xl:grid-cols-3">{rows.map((i) => <One key={`${i.id}${i.state}${i.price}`} i={i} prices={l.prices} />)}</ul>}
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="centres" title="Patients who are here now"><List rows={l.stays} id={(s) => s.id} caption="Patients who are here now" empty="Nothing was used for anybody yet." columns={[
                    { title: 'Patient', cell: (s) => <span className="break-words"><b>{s.name}</b><span className="block text-base text-mute">{s.list ?? 'No price list fits'}</span></span> },
                    { title: 'Today', right: true, cell: (s) => <span className="num">{money(s.today)}</span> }, { title: 'Until now', right: true, cell: (s) => <b className="num">{money(s.cents)}</b> },
                    { title: 'No price', right: true, cell: (s) => (s.without === 0 ? 'None' : <b className="text-[#8a5200]">{s.without}</b>) }, { title: '', right: true, cell: (s) => <Button quiet className={small} aria-label={`Open ${s.name}`} onClick={() => router.visit(`/centre/stays/${s.id}/items`)}>Open</Button> },
                ]} /></Card>
                <Card area="support" title="Used for most patients">{top.length === 0 ? <p>Nothing yet.</p> : <BarList rows={top} />}</Card>
            </div>
        </CentreShell>
    );
}
