import { permissionStates } from '@bwm/domain/admissions';
import { estimateSum, firstCounts, stayUnits, type EstimatePage } from '@bwm/domain/stay-prices';
import { money } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const typed = (cents: number) => String(cents / 100);

function Make({ p }: { p: EstimatePage }) {
    const own = p.aid === null || p.aid.said === 'no';
    const form = useForm<{ list: string; counts: Record<string, string>; least: string; most: string; words: string; key: string }>({ list: p.fits ?? '', counts: firstCounts(p), least: '', most: '', words: p.told?.words ?? 'Doctors who send their own bill.', key: crypto.randomUUID() });
    const [mine, setMine] = useState(false);
    const list = p.lists.find((l) => l.id === form.data.list);
    const sum = estimateSum(form.data.counts, list?.prices ?? {});
    const errors = form.errors as Record<string, string>;
    // Whoever pays alone pays the whole sum. For a medical aid the program does not guess.
    const least = !mine && own && sum.total !== null ? typed(sum.total) : form.data.least;
    const most = !mine && own && sum.total !== null ? typed(sum.total) : form.data.most;
    const put = (k: 'least' | 'most', v: string) => { form.setData((d) => ({ ...d, least, most, [k]: v })); setMine(true); form.clearErrors(k); };
    const items = p.items.filter((i) => list?.prices[i.id] !== undefined || Number(form.data.counts[i.id]) > 0);
    const hidden = p.items.filter((i) => !items.includes(i)).map((i) => i.name);
    return (
        <form noValidate className="mt-4 grid items-start gap-4 lg:grid-cols-[3fr_2fr]" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, least, most, counts: Object.fromEntries(Object.entries(d.counts).filter(([, n]) => n.trim() !== '' && n.trim() !== '0')) })); form.post(`/centre/coming/${p.id}/estimate`, { onSuccess: () => form.setData('key', crypto.randomUUID()) }); }}>
            <Card title="1. What will this stay have?" note={list ? `Prices: ${list.name}, from ${day(list.from)}` : undefined}>
                {p.fits === null && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>There is no price list for {p.aid ? p.aid.scheme || 'this medical aid' : 'people who pay themselves'} on this day.</b> {p.lists.length ? 'You can count with another list. Say so in the words for the patient.' : 'Write one first.'}</p>}
                {p.lists.length > 0 && (p.fits === null || p.lists.length > 1) && <div className="mb-4"><Field label="Price list" htmlFor="est-list" error={errors.list}><select id="est-list" value={form.data.list} onChange={(e) => { form.setData('list', e.target.value); form.clearErrors(); }}><option value="">Choose</option>{p.lists.map((l) => <option key={l.id} value={l.id}>{l.name}{l.id === p.fits ? ' (fits this patient)' : ''}</option>)}</select></Field></div>}
                {list && <ul className="grid gap-2.5">{items.map((i) => { const price = list.prices[i.id]; const n = Number(form.data.counts[i.id]) || 0; return <li key={i.id} className={`grid grid-cols-[1fr_6.5rem] items-center gap-x-3 rounded-2xl border-[1.5px] p-3 ${n > 0 ? 'border-k bg-k-tint' : 'border-line'}`}><label htmlFor={`n-${i.id}`} className="min-w-0 break-words"><b>{i.name}</b><span className="block text-mute">{price === undefined ? 'No price in this list' : `${money(price)} for each ${i.unit === 'once' ? 'time' : stayUnits[i.unit].toLowerCase()}`}</span>{n > 0 && price !== undefined && <span className="num block font-bold">{money(n * price)}</span>}</label><input id={`n-${i.id}`} inputMode="numeric" maxLength={5} autoComplete="off" placeholder="0" className="text-right" value={form.data.counts[i.id] ?? ''} onChange={(e) => { form.setData('counts', { ...form.data.counts, [i.id]: e.target.value.replace(/\D/g, '') }); form.clearErrors(); }} /></li>; })}</ul>}
                {list && hidden.length > 0 && <p className="mt-3 break-words text-mute">No price in this list for: {hidden.join(', ')}.</p>}
                {wrong(errors.counts)}
            </Card>
            <div className="grid gap-4">
                <Card area="money" title="2. What the patient pays">
                    <div className="rounded-2xl bg-k-tint p-4"><p>The whole stay</p><p className="num text-3xl font-bold" aria-live="polite">{sum.none ? money(0) : sum.total === null ? 'A price is missing' : money(sum.total)}</p>{p.nights === null && <p>Nobody has said how many nights.</p>}</div>
                    {p.aid && <p className="mt-3 break-words"><b>{p.aid.scheme || 'Medical aid'}:</b> {p.aid.said === null ? 'nobody has written yet what they say.' : `${permissionStates[p.aid.said].toLowerCase()}${p.aid.days ? `, for ${p.aid.days} days` : ''}. ${p.aid.words ?? ''}`} {!own && 'The program does not guess what they pay. Write what you know from them.'}</p>}
                    <div className="mt-3 grid gap-3 sm:grid-cols-2">{([['least', 'Patient pays at least'], ['most', 'Patient pays at most']] as const).map(([k, label]) => <Field key={k} label={label} htmlFor={`est-${k}`} error={errors[k]}><input id={`est-${k}`} inputMode="decimal" maxLength={15} autoComplete="off" value={k === 'least' ? least : most} onChange={(e) => put(k, e.target.value)} /></Field>)}</div>
                    <div className="mt-3"><Field label="What is not in it?" unit="the patient reads it" htmlFor="est-words" error={errors.words}><textarea id="est-words" rows={2} maxLength={300} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field></div>
                    <Button type="submit" className="mt-4 min-h-14 w-full" disabled={form.processing || sum.none || sum.total === null}>Send it to the patient</Button>
                    <p className="mt-2 text-mute">It is called an estimate, never a promise.</p>
                </Card>
            </div>
        </form>
    );
}

function After({ p }: { p: EstimatePage }) {
    const [on, setOn] = useState(() => p.bills.filter((b) => b.on).map((b) => b.id));
    const billed = p.bills.filter((b) => on.includes(b.id)).reduce((n, b) => n + b.total, 0);
    const told = p.told?.total ?? 0;
    return (
        <Card title="How close was it?" note="Choose the bills of this stay" className="mt-4">
            {p.bills.length === 0 ? <p>There is no bill since this day yet.</p> : <><ul className="grid gap-1">{p.bills.map((b) => <li key={b.id}><label className="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl px-2 hover:bg-k-tint"><input type="checkbox" className="!size-6 !min-h-0 shrink-0" checked={on.includes(b.id)} onChange={() => setOn(on.includes(b.id) ? on.filter((x) => x !== b.id) : [...on, b.id])} /><span className="flex-1">Bill {b.number}, {day(b.day)}</span><span className="num">{money(b.total)}</span></label></li>)}</ul>
                <dl className="mt-3 grid grid-cols-3 gap-3 rounded-2xl bg-k-tint p-4"><div><dt>Told</dt><dd className="num text-xl font-bold">{money(told)}</dd></div><div><dt>Billed</dt><dd className="num text-xl font-bold">{money(billed)}</dd></div><div><dt>Difference</dt><dd className="num text-xl font-bold">{on.length ? money(billed - told) : 'Not yet'}</dd></div></dl>
                <Button className="mt-3" onClick={() => router.post(`/centre/coming/${p.id}/estimate/bills`, { bills: on }, { preserveScroll: true })}>These are the bills</Button></>}
        </Card>
    );
}

/** An estimate from the own prices of the hospital, in a minute. */
export default function Estimate({ page: p, ...frame }: CentreFrame & { page: EstimatePage }) {
    return (
        <CentreShell at="beds" title="Estimate" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5">{p.can.beds && <Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/coming/${p.id}`)}>The planned stay</Button>}<Button quiet onClick={() => router.visit('/centre/beds/prices')}>Our prices</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.patient.name}</h2><p className="mt-1 text-lg">{day(p.day)}{p.nights !== null && `, about ${p.nights} ${p.nights === 1 ? 'night' : 'nights'}`}{p.ward && `, ${p.ward.name}`}</p><p>{p.aid ? [p.aid.scheme, p.aid.plan].filter(Boolean).join(', ') : 'Pays without a medical aid'}</p></section>
            {p.told && <Card title="What the patient was told" note={p.last ? `Counted by ${p.last.by}, ${day(p.last.at.slice(0, 10))}` : 'Written by hand'} className="mt-4"><p>The whole stay <b className="num">{money(p.told.total)}</b>, the patient pays <b className="num">{p.told.least === p.told.most ? money(p.told.most) : `${money(p.told.least)} to ${money(p.told.most)}`}</b>.</p>{p.last && <details><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">How it was counted</summary><ul className="grid gap-1.5">{p.last.lines.map((l) => <li key={l.name} className="flex justify-between gap-4 border-b border-line pb-1.5"><span className="min-w-0 break-words">{l.name}, {l.count} × {money(l.cents)}</span><span className="num">{money(l.count * l.cents)}</span></li>)}</ul></details>}</Card>}
            {p.state === 'planned' && <Make p={p} />}
            {p.state === 'here' && p.told && <After p={p} />}
            {p.state === 'off' && <p className="mt-4"><Pill area="control">Called off</Pill></p>}
            {p.state === 'here' && !p.told && <Button quiet className={`${small} mt-4`} onClick={() => router.visit('/centre/beds/prices')}>There was no estimate</Button>}
        </CentreShell>
    );
}
