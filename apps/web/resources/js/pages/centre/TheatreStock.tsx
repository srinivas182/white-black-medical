import { newKey } from '@bwm/domain/bill';
import { batchLine, minuteWords, timeKeys, usedCount, type TheatreStockBoard, type TimeKey } from '@bwm/domain/theatre-stock';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Bone, PackageOpen, Pencil, Phone, Printer, ScanLine, ScanSearch, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { ScanField } from '@/kit/scan';
import { Chips, small, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { UseLine } from './TheatreUsed';

const names = Object.entries(timeKeys) as [TimeKey, string][];

function Rule({ b, onDone }: { b: TheatreStockBoard; onDone: () => void }) {
    const r = b.rule;
    const form = useForm({ free: r !== null && r.item === null, item: r?.item ?? '', since: r?.since ?? ('room' as TimeKey), till: r?.till ?? ('out' as TimeKey), step: String(r?.step ?? ''), least: String(r?.least ?? ''), key: newKey() });
    const d = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.transform((x) => ({ ...x, item: x.item || null, step: x.step || null, least: x.least || null }) as never); form.post('/centre/theatre/things/rule', { preserveScroll: true, onSuccess: onDone }); }}>
            <Chips label="Is time charged?" about="Time is charged" options={[['yes', 'Yes, by the minute'], ['no', 'No']]} value={d.free ? 'no' : 'yes'} onPick={(v) => set({ free: v === 'no' })} />
            {!d.free && <><Field label="Which price?" unit="something that you sell by the minute" htmlFor="r-item" error={e.item}><select id="r-item" value={d.item} onChange={(ev) => set({ item: ev.target.value })}><option value="">Choose a price</option>{b.minutes.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
                <Field label="It begins with" htmlFor="r-since" error={e.since}><select id="r-since" value={d.since} onChange={(ev) => set({ since: ev.target.value as TimeKey })}>{names.map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></Field>
                <Field label="It ends with" htmlFor="r-till" error={e.till}><select id="r-till" value={d.till} onChange={(ev) => set({ till: ev.target.value as TimeKey })}>{names.map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></Field>
                <div className="grid gap-3 sm:grid-cols-2"><Field label="Rounded up to" unit="minutes" htmlFor="r-step" error={e.step}><input id="r-step" inputMode="numeric" maxLength={2} autoComplete="off" value={d.step} onChange={(ev) => set({ step: ev.target.value })} /></Field><Field label="At least" unit="minutes, can stay empty" htmlFor="r-least" error={e.least}><input id="r-least" inputMode="numeric" maxLength={3} autoComplete="off" value={d.least} onChange={(ev) => set({ least: ev.target.value })} /></Field></div></>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save</Button></div>
        </form>
    );
}

/** Who carries which batch, what stands open with vendors, and what was opened for nothing. */
export default function TheatreStock({ board: b, ...frame }: CentreFrame & { board: TheatreStockBoard }) {
    const [does, setDoes] = useState<string | null>(null);
    const f = b.found;
    const n = b.numbers;
    const series = [{ name: 'Used', values: b.chart.used }, { name: 'Opened, not used', values: b.chart.opened }];
    return (
        <CentreShell at="theatre" title="Implants and things" frame={frame}>
            <div className="mb-4 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/theatre')}>Theatre</Button></div>
            <section data-area="support" className="hero rounded-3xl p-5 lg:p-7 print:hidden"><h2 className="mb-3 text-3xl">Who carries it?</h2><ScanField id="who-find" label="Batch, serial number or name" hint="or scan the label" busy={false} button="Find" onCode={(find) => router.get('/centre/theatre/things', { find }, { preserveScroll: true })} /></section>
            {f && <Card area={f.rows.some((r) => r.pulled) ? 'store' : 'support'} title={f.people === 0 ? 'Nobody' : f.people === 1 ? 'One person' : `${f.people} people`} note={`Looked for: ${b.find}`} className="mt-4" action={f.people > 0 ? <Button quiet icon={Printer} className={`${small} print:hidden`} onClick={() => window.print()}>Print</Button> : undefined}>
                {f.more && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>There are more.</b> Type the whole batch number.</p>}
                <List rows={f.rows} id={(r) => r.id} caption="Who carries it" empty="Nothing that stays in a body fits to this. Operations from before this page are only on paper." columns={[
                    { title: 'Patient', cell: (r) => <span className="break-words"><b className="font-head text-lg">{r.patient}</b><span className="block text-mute">{r.number === null ? 'No file yet' : `File ${r.number}`}</span></span> }, { title: 'What', cell: (r) => <span className="break-words">{r.name}, {usedCount(r)}<span className="block">{batchLine(r)}</span>{r.out && <Pill area="control">Taken out</Pill>}{r.pulled && <Pill area="store" icon={TriangleAlert}>Called back</Pill>}</span> }, { title: 'Operated', cell: (r) => day(r.day) },
                    { title: '', right: true, cell: (r) => <span className="flex justify-end gap-2 max-sm:w-full print:hidden">{r.phone && <a href={`tel:${r.phone}`} aria-label={`Call: ${r.patient}`} className="grid size-11 place-items-center rounded-2xl border-[1.5px] border-line"><Phone size={20} aria-hidden /></a>}<Button quiet className={small} aria-label={`Open: ${r.patient}, ${r.name}`} onClick={() => router.visit(`/centre/theatre/${r.case}`)}>Open</Button></span> }]} />
                {f.people > 0 && <p className="mt-3 text-mute print:hidden">To call a batch back and tell everybody, use the page of the shelf. It finds the same people.</p>}</Card>}
            <div className="print:hidden">
                <Tiles tiles={[{ area: 'support', icon: Bone, value: String(n.stays), label: 'Stay in a body', note: '6 months' }, { area: 'money', icon: ScanLine, value: n.scanned === null ? '–' : `${n.scanned} %`, label: 'Scanned, not typed' }, { area: 'day', icon: PackageOpen, value: String(n.opened), label: 'Opened, not used' }, { area: 'store', icon: TriangleAlert, value: String(n.stopped), label: 'Used after a stop' }]} />
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <Card area="store" title="Brought by vendors" note="Until somebody writes the number of the order or the bill">{b.open.length === 0 ? <p>Nothing is open.</p> : <ul className="grid gap-3">{b.open.map((u) => { const a = b.answers[u.id]; return <li key={u.id} className="border-b border-line pb-3 last:border-0"><div className="flex flex-wrap items-start gap-3"><UseLine u={u} />{b.can.settle && does !== u.id && <Button quiet className={small} aria-label={`Ordered or paid: ${u.name}, ${batchLine(u)}`} onClick={() => setDoes(u.id)}>Ordered or paid</Button>}</div>{a && <p className="mt-1">{a.seen ? `The vendor has seen it${a.answer ? `: ${a.answer}` : ''}` : 'The vendor sees it in the own shop, and has not answered yet'}</p>}{does === u.id && <WordsForm path={`/centre/theatre/things/${u.id}/settle`} name="words" label="Number of the order or the bill" button="Take it off the list" onDone={() => setDoes(null)} />}</li>; })}</ul>}
                        {b.done.length > 0 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Done lately ({b.done.length})</summary><ul className="grid gap-2">{b.done.map((u) => <li key={u.id} className="break-words">{u.name}, {batchLine(u)}: <b>{u.settled!.words}</b><span className="block text-mute">{u.settled!.by}, {day(u.settled!.at.slice(0, 10))}</span></li>)}</ul></details>}</Card>
                    <div className="grid min-w-0 gap-4"><ChartCard title="Used, and opened for nothing" note="Pieces for each month" first="Month" labels={b.chart.labels} series={series}><ColumnChart label="Used, and opened for nothing" labels={b.chart.labels} series={series} /></ChartCard>
                        <Card area="money" title="Time in the theatre" note="How your hospital counts it. The price stands in your price lists">{does === 'rule' ? <Rule b={b} onDone={() => setDoes(null)} /> : <>{b.rule === null ? <p>Nobody has written it yet. Until then no time is offered for the costs.</p> : b.rule.item === null ? <p>Time is not charged.</p> : <p>From <b>{timeKeys[b.rule.since!].toLowerCase()}</b> until <b>{timeKeys[b.rule.till!].toLowerCase()}</b>, rounded up to {minuteWords(b.rule.step!)}{b.rule.least ? `, at least ${minuteWords(b.rule.least)}` : ''}.</p>}{b.rule && <p className="text-mute">{b.rule.by}, {day(b.rule.at.slice(0, 10))}</p>}{b.can.prices && <Button quiet icon={Pencil} className="mt-3" onClick={() => setDoes('rule')}>Change how it counts</Button>}</>}</Card></div>
                </div>
                <p className="mt-4 flex items-start gap-2 text-mute"><ScanSearch size={20} aria-hidden className="mt-0.5 shrink-0" />Each search is written down with your name.</p>
            </div>
        </CentreShell>
    );
}
