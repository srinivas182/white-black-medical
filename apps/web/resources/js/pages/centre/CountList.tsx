import type { CountListPage, CountTime } from '@bwm/domain/theatre-count';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, CircleAlert, CircleOff, ListChecks, Pencil, Plus, Printer, Signature, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { clock } from '@/kit/count';
import type { CentreFrame } from '@/kit/page';
import { small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type One = CountListPage['lists'][number];

function Write({ p, old, onDone }: { p: CountListPage; old?: One; onDone: () => void }) {
    const form = useForm({ items: old?.items ?? [''], times: old?.times ?? [{ words: '', last: true }] as CountTime[] });
    const [e, d] = [form.errors as Record<string, string | undefined>, form.data];
    const items = (v: string[]) => { form.setData('items', v); form.clearErrors(); };
    const times = (v: CountTime[]) => { form.setData('times', v); form.clearErrors(); };
    return (
        <Card area="setup" title="What your hospital counts" note="Nothing comes from us. Somebody else signs it" className="mb-4">
            <form noValidate className="grid gap-5" onSubmit={(ev) => { ev.preventDefault(); form.post('/centre/theatre/counts', { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
                <fieldset className="grid gap-3"><legend className="mb-1.5 font-head text-xl font-bold">Things</legend>{d.items.map((w, i) => <div key={i} className="flex items-end gap-2"><div className="min-w-0 flex-1"><Field label={`Thing ${i + 1}`} htmlFor={`cl-i-${i}`} error={e[`items.${i}`]}><input id={`cl-i-${i}`} maxLength={80} autoComplete="off" value={w} onChange={(ev) => items(d.items.map((x, j) => (j === i ? ev.target.value : x)))} /></Field></div>{d.items.length > 1 && <Button quiet icon={X} aria-label={`Take away thing ${i + 1}`} onClick={() => items(d.items.filter((_, j) => j !== i))} />}</div>)}{wrong(e.items)}{d.items.length < p.most.items && <Button quiet icon={Plus} className="justify-self-start" onClick={() => items([...d.items, ''])}>One more thing</Button>}</fieldset>
                <fieldset className="grid gap-3"><legend className="mb-1.5 font-head text-xl font-bold">When</legend>{d.times.map((t, i) => <div key={i} className="grid gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><Field label={`Moment ${i + 1}`} htmlFor={`cl-t-${i}`} error={e[`times.${i}.words`]}><input id={`cl-t-${i}`} maxLength={120} autoComplete="off" value={t.words} onChange={(ev) => times(d.times.map((x, j) => (j === i ? { ...x, words: ev.target.value } : x)))} /></Field><Tick on={t.last} onFlip={() => times(d.times.map((x, j) => ({ ...x, last: j === i ? !x.last : x.last })))}>This can be the last count</Tick>{d.times.length > 1 && <Button quiet icon={X} className={`${small} justify-self-start`} aria-label={`Take away moment ${i + 1}`} onClick={() => times(d.times.filter((_, j) => j !== i))}>Take away</Button>}</div>)}{wrong(e.times)}{d.times.length < p.most.times && <Button quiet icon={Plus} className="justify-self-start" onClick={() => times([...d.times, { words: '', last: false }])}>One more moment</Button>}</fieldset>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
            </form>
        </Card>
    );
}

function Shown({ p, l }: { p: CountListPage; l: One }) {
    const form = useForm({ read: false as boolean });
    return (
        <Card area={l.signed ? 'money' : 'day'} title={l.signed ? 'This is counted' : 'New list'} note={`Written by ${l.by}, ${clock(l.at)}.${l.signed ? ` Signed by ${l.signed.by}, ${clock(l.signed.at)}` : ' Nobody can use it yet'}`} action={<Pill area={l.signed ? 'money' : 'day'}>{l.signed ? 'Counts now' : 'Not signed'}</Pill>}>
            <h3 className="text-lg">Things</h3><ul className="mb-3 grid list-disc gap-1 pl-6">{l.items.map((i) => <li key={i} className="break-words">{i}</li>)}</ul><h3 className="text-lg">When</h3><ol className="grid list-decimal gap-1 pl-6">{l.times.map((t) => <li key={t.words} className="break-words">{t.words}{t.last && <b> (last count)</b>}</li>)}</ol>
            {!l.signed && p.can.sign && (l.byId === p.me ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Somebody else has to read and sign it.</p> : <form noValidate className="mt-3 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/theatre/counts/${l.id}/sign`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every line, and I agree</Tick>{wrong(form.errors.read)}<Button type="submit" icon={Signature} disabled={form.processing}>Sign it</Button></form>)}
        </Card>
    );
}

/** What is counted in an operation, and when. The hospital writes it, and somebody else signs. */
export default function CountList({ page: p, ...frame }: CentreFrame & { page: CountListPage }) {
    const [write, setWrite] = useState(false);
    const now = p.lists.find((l) => l.signed);
    const [right, bad, none] = [p.chart.right, p.chart.wrong, p.chart.without].map((v) => v.reduce((n, x) => n + x, 0)) as [number, number, number];
    const series = [{ name: 'Right at once', values: p.chart.right }, { name: 'Wrong at first', values: p.chart.wrong }, { name: 'Not counted', values: p.chart.without }];
    return (
        <CentreShell at="theatre" title="What is counted" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/theatre')}>Theatre</Button><Button quiet icon={Printer} onClick={() => window.print()}>Print for the wall</Button></div>
            {write ? <Write p={p} old={p.lists[0]} onDone={() => setWrite(false)} /> : <section data-area={now ? 'money' : 'day'} className="hero rounded-3xl p-5 lg:p-7 print:hidden"><h2 className="text-3xl">{now ? 'Your list counts' : 'Your list is missing'}</h2><p className="mt-1 text-lg">{now ? 'Without a last count, or a reason, no note is signed.' : 'Until somebody has written and signed it, count on your paper.'}</p>{p.can.write && <Button quiet={!!now} icon={now ? Pencil : ListChecks} className="mt-4 max-sm:w-full" onClick={() => setWrite(true)}>{p.lists.length ? 'Change the list' : 'Write the list'}</Button>}</section>}
            <div className="print:hidden"><Tiles tiles={[{ area: 'money', icon: Check, value: String(right), label: 'Right at once', note: '14 days' }, { area: 'store', icon: CircleAlert, value: String(bad), label: 'Wrong at first' }, { area: 'day', icon: CircleOff, value: String(none), label: 'Not counted' }, { area: 'centres', icon: ListChecks, value: String(now?.items.length ?? 0), label: 'Things on your list' }]} /></div>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2"><div className="grid min-w-0 gap-4">{p.lists.map((l) => <Shown key={l.id} p={p} l={l} />)}</div><ChartCard title="Counts of finished operations" note="A wrong count that was found is good work. None at all for weeks is a question" labels={p.chart.labels} series={series} className="print:hidden"><ColumnChart label="Counts of finished operations" labels={p.chart.labels} series={series} /></ChartCard></div>
        </CentreShell>
    );
}
