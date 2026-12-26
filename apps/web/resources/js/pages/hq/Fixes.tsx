import type { Area } from '@bwm/design';
import { ago, fixHarms, fixKinds, fixStates, type Fix, type FixesPage, type FixHarm } from '@bwm/domain/training';
import { useForm } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock, Hammer, Lightbulb, OctagonAlert, Pencil, Plus, RotateCcw, Timer, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, LineChart } from '@/kit/charts';
import { FixFields, type FixAbout } from '@/kit/fixes';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const colours: Record<FixHarm, Area> = { stops: 'support', slows: 'day', small: 'setup' };

function Write({ fix, onDone }: { fix?: Fix; onDone: () => void }) {
    const form = useForm<FixAbout & { doing: boolean; key: string }>({ title: fix?.title ?? '', kind: fix?.kind ?? '', harm: fix?.harm ?? '', doing: fix?.state === 'doing', key: crypto.randomUUID() });
    const options = { preserveScroll: true, onSuccess: (p: { props: Record<string, unknown> }) => { if (taken(p)) onDone(); } };
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); if (fix) form.put(`/hq/fixes/${fix.id}`, options); else form.post('/hq/fixes', options); }}>
            <FixFields data={form.data} errors={form.errors} set={(about) => { form.setData((d) => ({ ...d, ...about })); form.clearErrors(); }} />
            {fix && <Chips label="Where is it?" options={[['new', 'Waits'], ['doing', 'We work on it']]} value={form.data.doing ? 'doing' : 'new'} onPick={(k) => form.setData('doing', k === 'doing')} />}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>{fix ? 'Save it' : 'Put it on the list'}</Button></div>
        </form>
    );
}

function End({ fix, onDone }: { fix: Fix; onDone: () => void }) {
    const form = useForm<{ done: boolean | null; words: string }>({ done: null, words: '' });
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/fixes/${fix.id}/end`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="What came out of it?" options={[['yes', 'It is repaired'], ['no', 'We will not do it']]} value={form.data.done === null ? '' : form.data.done ? 'yes' : 'no'} onPick={(k) => { form.setData('done', k === 'yes'); form.clearErrors('done'); }} error={form.errors.done} />
            <Field label="What people read" unit={fix.asked === 0 ? 'nobody asked for it' : `${fix.asked} ${fix.asked === 1 ? 'person gets' : 'people get'} this`} htmlFor="e-words" error={form.errors.words}><textarea id="e-words" rows={3} maxLength={600} value={form.data.words} placeholder="What works now, or why not" onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Finish and tell them</Button></div>
        </form>
    );
}

function Row({ f }: { f: Fix }) {
    const [act, setAct] = useState<'edit' | 'end' | null>(null);
    const form = useForm({});
    const open = f.state === 'new' || f.state === 'doing';
    return (
        <li data-area={colours[f.harm]} className={`rounded-2xl border-[1.5px] p-3.5 ${f.late !== null ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-center gap-2"><b className="min-w-48 flex-1 font-head text-lg break-words">{f.title}</b>{open ? <Pill area={colours[f.harm]} icon={f.harm === 'stops' ? OctagonAlert : undefined}>{fixHarms[f.harm].title}</Pill> : <Pill area={f.state === 'done' ? 'money' : 'setup'} icon={f.state === 'done' ? CircleCheck : CircleX}>{fixStates[f.state]}</Pill>}</div>
            <p className="text-mute">Number {f.number}. {fixKinds[f.kind]}. {open ? `${fixStates[f.state]}, since ${ago(f.hours ?? 0)}` : `After ${ago(f.hours ?? 0)}`}</p>
            <p className="mt-1 flex flex-wrap items-center gap-x-4 gap-y-1"><span className="inline-flex items-center gap-1.5"><UsersRound size={18} aria-hidden />{f.asked === 0 ? 'Nobody asked yet' : `${f.asked} ${f.asked === 1 ? 'person' : 'people'}, ${f.centres} ${f.centres === 1 ? 'centre' : 'centres'}`}</span>{f.late !== null && <b className="inline-flex items-center gap-1.5"><Clock size={18} aria-hidden />{f.late === 0 ? 'Due now' : `Late by ${ago(f.late)}`}</b>}</p>
            {f.words && <p className="mt-1 break-words">{f.words}</p>}
            {act && <div className="mt-3 rounded-2xl bg-k-tint p-3.5">{act === 'edit' ? <Write fix={f} onDone={() => setAct(null)} /> : <End fix={f} onDone={() => setAct(null)} />}</div>}
            {!act && <div className="mt-2.5 flex flex-wrap gap-2.5">{open ? <><Button className={small} icon={CircleCheck} aria-label={`Finish: ${f.title}`} onClick={() => setAct('end')}>Finish</Button><Button quiet className={small} icon={Pencil} aria-label={`Change: ${f.title}`} onClick={() => setAct('edit')}>Change</Button></> : <Button quiet className={small} icon={RotateCcw} aria-label={`It came back: ${f.title}`} disabled={form.processing} onClick={() => form.post(`/hq/fixes/${f.id}/again`, { preserveScroll: true })}>It came back</Button>}</div>}
        </li>
    );
}

export default function Fixes({ page: p, ...frame }: HqFrame & { page: FixesPage }) {
    const [add, setAdd] = useState(false);
    const [only, setOnly] = useState<'all' | FixHarm>('all');
    const rows = p.fixes.filter((f) => only === 'all' || f.harm === only);
    const n = p.numbers;
    const series = [{ name: 'New', values: p.days.fresh }, { name: 'Repaired', values: p.days.done }];
    return (
        <HqShell at="fixes" title="Fixes" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.stops > 0 ? `${n.stops} ${n.stops === 1 ? 'thing stops' : 'things stop'} the work somewhere` : n.open > 0 ? `${n.open} ${n.open === 1 ? 'thing' : 'things'} to repair` : 'Everything is repaired'}</h2><p className="mt-1 text-lg">One line for each thing, however many people asked. Who asked hears the end by message.</p></div>
                {!add && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdd(true)}>Add one</Button>}
            </section>
            {add && <Card title="A new one" note="Better: open the question under Help and put it on the list from there" className="mt-4"><Write onDone={() => setAdd(false)} /></Card>}
            <Tiles tiles={[
                { area: 'support', icon: OctagonAlert, value: String(n.stops), label: 'Stop the work', note: 'Repair them today' }, { area: 'day', icon: Clock, value: String(n.late), label: 'Late', note: 'Over our own time' },
                { area: 'money', icon: Hammer, value: String(n.done), label: 'Repaired', note: 'Last 7 days' }, { area: 'centres', icon: Timer, value: n.middle === null ? 'None yet' : ago(n.middle), label: 'Until it is repaired', note: 'The middle of 30 days' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title="To repair" note="What stops the work stands first">
                    <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['all', 'All'], ...Object.entries(fixHarms).map(([k, h]) => [k, h.title])] as ['all' | FixHarm, string][]).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={`min-h-11 rounded-xl border-2 px-3.5 font-semibold ${only === k ? 'border-k bg-k-tint' : 'border-line'}`}>{t}</button>)}</div>
                    {rows.length ? <ul className="grid gap-3">{rows.map((f) => <Row key={`${f.id}${f.state}`} f={f} />)}</ul> : <p>Nothing here.</p>}
                </Card>
                <div className="grid gap-4">
                    <ChartCard title="New and repaired" note="Last 14 days" first="Day" labels={p.days.labels} series={series}><LineChart label="New and repaired per day" labels={p.days.labels} series={series} /></ChartCard>
                    <Card title="Finished" note="The last 20">{p.ended.length ? <ul className="grid gap-3">{p.ended.map((f) => <Row key={`${f.id}${f.state}`} f={f} />)}</ul> : <p className="flex items-center gap-2"><Lightbulb size={20} aria-hidden />Nothing yet.</p>}</Card>
                </div>
            </div>
        </HqShell>
    );
}
