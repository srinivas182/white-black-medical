import { batchLine, usedCount, type UsedRow } from '@bwm/domain/theatre-stock';
import { useForm } from '@inertiajs/react';
import { Building2, Clock, PackageCheck, Truck } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

function Answer({ r, onDone }: { r: UsedRow; onDone: () => void }) {
    const form = useForm({ answer: '' });
    return <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/vendor/used/${r.id}/seen`, { preserveScroll: true, onSuccess: onDone }); }}><Field label="Answer" unit="number of the new order or the bill, can stay empty" htmlFor="used-answer" error={form.errors.answer}><input id="used-answer" maxLength={200} autoComplete="off" value={form.data.answer} onChange={(e) => { form.setData('answer', e.target.value); form.clearErrors(); }} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>We have seen it</Button></div></form>;
}

/** Goods of this vendor that a hospital has used. What and when, never for whom. */
export default function Used({ rows, weeks, ...frame }: VendorFrame & { rows: UsedRow[]; weeks: { labels: string[]; values: number[] } }) {
    const [at, setAt] = useState<string | null>(null);
    const open = rows.filter((r) => !r.seen && !r.back);
    const series = [{ name: 'Pieces', values: weeks.values }];
    return (
        <VendorShell at="used" title="Used in an operation" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{open.length === 0 ? 'Everything is answered' : open.length === 1 ? 'One thing waits for you' : `${open.length} things wait for you`}</h2><p className="mt-1 text-lg">The hospital has used these goods. Send new ones, and your bill, directly as before. You never see for whom.</p></section>
            <Tiles tiles={[{ area: 'day', icon: Clock, value: String(open.length), label: 'Not answered' }, { area: 'centres', icon: PackageCheck, value: String(rows.filter((r) => !r.back).reduce((n, r) => n + r.amount, 0)), label: 'Pieces, 90 days' }, { area: 'store', icon: Truck, value: String(rows.filter((r) => r.brought && !r.back).length), label: 'You had brought' }, { area: 'support', icon: Building2, value: String(new Set(rows.map((r) => r.centre)).size), label: 'Hospitals' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[3fr_2fr]">
                <Card title="Goods" note="What waits stands first">{rows.length === 0 ? <p>Nothing yet. As soon as a hospital uses goods of yours in an operation, they stand here.</p> : <ul className="grid gap-3">{rows.map((r) => <li key={r.id} className="border-b border-line pb-3 last:border-0"><div className="flex flex-wrap items-start gap-3"><div className={`min-w-0 flex-1 basis-60 break-words ${r.back ? 'opacity-60' : ''}`}><p className="flex flex-wrap items-center gap-2"><b className="font-head text-lg">{r.name}</b>{r.back ? <Pill area="setup">Written by mistake</Pill> : r.seen ? <Pill area="money">Answered</Pill> : <Pill area="day">New</Pill>}{r.brought && <Pill area="store">You brought it</Pill>}</p><p>{usedCount({ amount: r.amount, unit: 'pieces' })}, {batchLine(r)}</p><p className="text-mute">{r.centre}, {day(r.day)}</p>{r.seen && <p>{r.seen.by}{r.seen.answer && `: ${r.seen.answer}`}</p>}</div>{!r.seen && !r.back && at !== r.id && <Button className={small} aria-label={`Answer: ${r.name}, ${batchLine(r)}`} onClick={() => setAt(r.id)}>Answer</Button>}</div>{at === r.id && <Answer r={r} onDone={() => setAt(null)} />}</li>)}</ul>}</Card>
                <ChartCard title="Pieces for each week" note="By the day when we heard it" first="Week" labels={weeks.labels} series={series}><ColumnChart label="Pieces for each week" labels={weeks.labels} series={series} /></ChartCard>
            </div>
        </VendorShell>
    );
}
