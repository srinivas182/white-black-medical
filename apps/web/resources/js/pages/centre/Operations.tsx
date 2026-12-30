import { operationHead, operationLook, operationOrder, type OperationBoard } from '@bwm/domain/before-operation';
import { router, useForm } from '@inertiajs/react';
import { CalendarDays, FileText, Plus, UserRoundCheck, UserRoundSearch, UtensilsCrossed } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Add({ b, onDone }: { b: OperationBoard; onDone: () => void }) {
    const form = useForm({ plan: '', sheet: '', day: '', time: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const plan = b.free.find((p) => p.id === form.data.plan);
    return (
        <Card area="control" title="Add an operation" note="For somebody with a planned stay, also for one day" className="mb-4">
            {b.free.length === 0 ? <><p>Nobody with a planned stay is left. Plan the stay first.</p><Button quiet className="mt-3" onClick={onDone}>Back</Button></> : <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ plan: d.plan, sheet: d.sheet, at: d.day && d.time ? `${d.day} ${d.time}` : null }) as never); form.post('/centre/operations'); }}>
                <Field label="Who?" htmlFor="op-plan" error={errors.plan}><select id="op-plan" value={form.data.plan} onChange={(e) => { const p = b.free.find((x) => x.id === e.target.value); form.setData((d) => ({ ...d, plan: e.target.value, day: p?.day ?? '' })); form.clearErrors(); }}><option value="">Choose a person</option>{b.free.map((p) => <option key={p.id} value={p.id}>{p.name}, file {p.number}, {day(p.day)}</option>)}</select></Field>
                <Field label="Which operation?" unit="only signed ones" htmlFor="op-sheet" error={errors.sheet}><select id="op-sheet" value={form.data.sheet} onChange={(e) => { form.setData('sheet', e.target.value); form.clearErrors(); }}><option value="">Choose one</option>{b.sheets.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
                <div className="grid gap-3 sm:grid-cols-2"><Field label="Day it begins" htmlFor="op-day" error={errors.at}><input id="op-day" type="date" min={plan?.day ?? b.today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field><Field label="Time it begins" unit="empty: nobody knows yet" htmlFor="op-time"><input id="op-time" type="time" value={form.data.time} onChange={(e) => form.setData('time', e.target.value)} /></Field></div>
                <p>The hours without food are counted back from this time. Without it the patient sees none.</p>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Ask to prepare</Button></div>
            </form>}
        </Card>
    );
}

type Show = 'all' | 'wants' | 'open';

/** Who comes for an operation, who is ready, and who needs a person. */
export default function Operations({ board: b, ...frame }: CentreFrame & { board: OperationBoard }) {
    const [adds, setAdds] = useState(false);
    const [show, setShow] = useState<Show>('all');
    const head = operationHead(b);
    const rows = operationOrder(b.rows).filter((r) => (show === 'all' ? true : show === 'wants' ? r.wants : !r.ready || r.wants));
    const series = [{ name: 'Ready', values: b.chart.ready }, { name: 'Something is open', values: b.chart.open }];
    return (
        <CentreShell at="operations" title="Before the operation" frame={frame}>
            {adds ? <Add b={b} onDone={() => setAdds(false)} /> : <section data-area={head.state === 'bad' ? 'store' : head.state === 'look' ? 'day' : 'money'} className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></div><Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdds(true)}>Add an operation</Button></section>}
            {b.sheets.length === 0 && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>No words are signed yet.</b> Your hospital writes first what patients read, which questions they answer, and the hours without food. Nothing comes from us.</p>}
            <Tiles tiles={[{ area: 'centres', icon: CalendarDays, value: String(b.rows.filter((r) => r.days < 7).length), label: 'In 7 days' }, { area: 'support', icon: UserRoundSearch, value: String(b.rows.filter((r) => r.wants).length), label: 'Need a person' }, { area: 'store', icon: UtensilsCrossed, value: String(b.rows.filter((r) => !r.times).length), label: 'Do not know the hours yet' }, { area: 'money', icon: UserRoundCheck, value: `${b.rows.filter((r) => r.ready && !r.wants).length} of ${b.rows.length}`, label: 'Are ready' }]} />
            <div className="mt-4"><Chips label="Show" options={[['all', 'All'], ['wants', 'Need a person'], ['open', 'Not ready']] as [Show, string][]} value={show} onPick={setShow} /></div>
            <Card title="Who comes" note="Who needs a person first, then who comes first" className="mt-4"><List rows={rows} id={(r) => r.id} caption="Who comes for an operation" empty="Nobody here." columns={[
                { title: 'Patient', cell: (r) => <span className="break-words"><b className="font-head text-lg">{r.name}</b><span className="block text-mute">File {r.number}, {r.what}</span></span> },
                { title: 'Begins', cell: (r) => <span><b>{r.at ? `${day(r.at.slice(0, 10))}, ${r.at.slice(11)}` : day(r.day)}</b>{!r.at && <span className="block text-mute">No time yet</span>}</span> },
                { title: 'At home', cell: (r) => { const s = operationLook(r); return <span className="grid justify-items-start gap-1"><Pill area={s.area}>{s.words}</Pill>{!r.inApp && <span className="text-mute">Not in the app, call</span>}{r.read && <span className="text-mute">Read in {r.read}</span>}</span>; } },
                { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open: ${r.name}`} onClick={() => router.visit(`/centre/operations/${r.id}`)}>Open</Button> }]} /></Card>
            {b.rows.length > 0 && <ChartCard title="The next 14 days" note="People for each day" className="mt-4" first="Day" labels={b.chart.labels} series={series}><ColumnChart label="People for each day" labels={b.chart.labels} series={series} /></ChartCard>}
            <Button quiet icon={FileText} className="mt-4 max-sm:w-full" onClick={() => router.visit('/centre/operations/sheets')}>What patients read, and the languages</Button>
        </CentreShell>
    );
}
