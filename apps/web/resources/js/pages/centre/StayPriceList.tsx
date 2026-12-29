import { stayUnits, wentUp, type PriceSheet } from '@bwm/domain/stay-prices';
import { money } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Send } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, WordsForm } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Write({ s, onDirty }: { s: PriceSheet; onDirty: (yes: boolean) => void }) {
    const form = useForm<{ from: string; prices: Record<string, string> }>({ from: s.from, prices: Object.fromEntries(s.rows.map((r) => [r.id, r.cents === null ? '' : String(r.cents / 100)])) });
    const errors = form.errors as Record<string, string>;
    return (
        <Card title="Prices" note="With VAT. Leave it empty when there is no price: then nobody can estimate with it">
            {s.rows.length === 0 ? <p>Nothing is sold yet. Add it on the page before, or paste a list below.</p> : <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stay-lists/${s.id}/prices`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDirty(false); } }); }}>
                <Field label="First day" htmlFor="list-from" error={errors.from}><input id="list-from" type="date" min={s.today} value={form.data.from} onChange={(e) => { form.setData('from', e.target.value); onDirty(true); }} /></Field>
                <ul className="grid gap-3">{s.rows.map((r) => <li key={r.id} className="border-b border-line pb-3"><Field label={r.name} unit={`${stayUnits[r.unit].toLowerCase()}${r.before === null ? '' : `, before ${money(r.before)}`}`} htmlFor={`p-${r.id}`} error={errors[`prices.${r.id}`]}><input id={`p-${r.id}`} inputMode="decimal" maxLength={15} autoComplete="off" value={form.data.prices[r.id] ?? ''} onChange={(e) => { form.setData('prices', { ...form.data.prices, [r.id]: e.target.value }); onDirty(true); }} /></Field></li>)}</ul>
                <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing}>Save the prices</Button>
            </form>}
        </Card>
    );
}

function Paste({ s }: { s: PriceSheet }) {
    const form = useForm({ text: '' });
    const read = async (file?: File) => { if (file) { form.setData('text', await file.text()); form.clearErrors(); } };
    return (
        <Card title="From a spreadsheet" note="Copy the columns and paste them here">
            <p>Three columns: <b>name</b>, <b>price</b>, and for something new <b>how it is counted</b> ({Object.values(stayUnits).join(', ').toLowerCase()}). All lines are taken, or none.</p>
            <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stay-lists/${s.id}/paste`, { onSuccess: (p) => { if (taken(p)) form.reset(); } }); }}>
                <Field label="Lines" htmlFor="paste-text" error={form.errors.text}><textarea id="paste-text" rows={5} value={form.data.text} onChange={(e) => { form.setData('text', e.target.value); form.clearErrors(); }} /></Field>
                <Field label="Or a file" unit=".csv" htmlFor="paste-file"><input id="paste-file" type="file" accept=".csv,.txt,text/csv,text/plain" onChange={(e) => void read(e.target.files?.[0])} /></Field>
                <Button type="submit" quiet className="justify-self-start" disabled={form.processing}>Take these prices</Button>
            </form>
        </Card>
    );
}

/** One list. A draft is written, a second person says yes, and then it stays as it is. */
export default function StayPriceList({ sheet: s, ...frame }: CentreFrame & { sheet: PriceSheet }) {
    const [back, setBack] = useState(false);
    const [dirty, setDirty] = useState(false);
    const [sure, setSure] = useState(false);
    const step = (what: string) => router.post(`/centre/stay-lists/${s.id}/step`, { step: what }, { preserveScroll: false });
    const pill = { draft: ['day', 'Being written'], waiting: ['support', 'Waits for a yes'], agreed: ['money', 'Agreed'], dropped: ['control', 'Thrown away'] }[s.state] as ['day', string];
    const changed = s.rows.filter((r) => r.before !== null && r.before !== r.cents).length;
    return (
        <CentreShell at="beds" title="Price list" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/prices')}>All prices</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><Pill area={pill[0]}>{pill[1]}</Pill><h2 className="mt-2 text-3xl break-words">{s.name}</h2><p className="mt-1 text-lg">Counts from {day(s.from)}. Written by {s.madeBy}{s.agreedBy && `, agreed by ${s.agreedBy} on ${day(s.agreedAt!.slice(0, 10))}`}.</p>
                {s.state === 'draft' && s.can.write && <div className="mt-4 flex flex-wrap gap-2.5"><Button icon={Send} className="min-h-14 max-sm:w-full" disabled={dirty} onClick={() => step('send')}>Ask for a yes</Button>{sure ? <><Button quiet className="min-h-14 max-sm:w-full" onClick={() => setSure(false)}>Keep it</Button><Button quiet className="min-h-14 max-sm:w-full" onClick={() => step('drop')}>Yes, throw it away</Button><p className="w-full">These prices are gone then.</p></> : <Button quiet className="min-h-14 max-sm:w-full" onClick={() => setSure(true)}>Throw this list away</Button>}{dirty && <p className="w-full">Save the prices first.</p>}</div>}
                {s.state === 'waiting' && !back && <div className="mt-4 flex flex-wrap gap-2.5">{s.mayAgree ? <Button icon={Check} className="min-h-14 max-sm:w-full" onClick={() => step('agree')}>Yes, these prices are right</Button> : <p className="w-full"><b>Somebody else has to say yes.</b> Whoever wrote the list cannot.</p>}{(s.can.agree || s.can.write) && <Button quiet className="min-h-14 max-sm:w-full" onClick={() => setBack(true)}>{s.mayAgree ? 'Something is wrong' : 'Take it back'}</Button>}</div>}
                {back && <WordsForm path={`/centre/stay-lists/${s.id}/step`} label="What has to change?" button="Send it back" more={{ step: 'back' }} onDone={() => setBack(false)} />}
            </section>
            {s.back && s.state === 'draft' && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4 break-words"><b>It came back:</b> {s.back}</p>}
            {s.state === 'draft' && s.can.write ? <div className="mt-4 grid items-start gap-4 lg:grid-cols-[3fr_2fr]"><Write key={s.rows.map((r) => `${r.id}${r.cents}`).join()} s={s} onDirty={setDirty} /><Paste s={s} /></div>
                : <Card title="Prices" note={changed ? `${changed} changed` : 'With VAT'} className="mt-4"><List rows={s.rows} id={(r) => r.id} caption="Prices" empty="No price." columns={[
                    { title: 'What', cell: (r) => <b className="break-words">{r.name}</b> }, { title: 'Counted by', cell: (r) => stayUnits[r.unit] }, { title: 'Before', right: true, cell: (r) => <span className="num text-mute">{r.before === null ? 'None' : money(r.before)}</span> }, { title: 'Price', right: true, cell: (r) => <b className="num">{r.cents === null ? 'None' : money(r.cents)}</b> }, { title: 'Change', right: true, cell: (r) => <span className="num">{wentUp(r.cents, r.before) || 'New'}</span> },
                ]} /></Card>}
            {s.state === 'agreed' && <p className="mt-4 text-mute">Nobody can change this list. For new prices, make a new list from it.</p>}
            {s.state === 'draft' && !s.can.write && <Button quiet className={`${small} mt-4`} onClick={() => router.visit('/centre/beds/prices')}>Back</Button>}
        </CentreShell>
    );
}
