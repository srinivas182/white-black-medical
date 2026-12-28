import { plain, land } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Bug, Building2, FileText, Pause, Play, Rocket, ThumbsUp, TriangleAlert, Undo2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { HealthPill, UpdatePill, Waves, type UpdateLine } from '@/kit/updates';

type Pick = { id: string; name: string; asked: boolean };
interface Props extends HqFrame {
    update: UpdateLine; first: string[]; chart: { labels: string[]; with: number[]; without: number[] } | null; errors: { name: string; value: number; note: string }[];
    voices: { id: string; centre: string; good: boolean; words: string | null; at: string }[]; events: { id: number; actor: string; text: string; at: string }[]; centres: Pick[]; rules: { least: number; most: number };
}
const part = (n: number, of: number) => (of === 0 ? '0%' : `${+((100 * n) / of).toFixed(1)}%`);

function Start({ u, centres, rules }: { u: UpdateLine; centres: Pick[]; rules: Props['rules'] }) {
    const [find, setFind] = useState<string | null>(null);
    const [picked, setPicked] = useState<Pick[]>([]);
    const form = useForm({ law: false });
    const e = form.errors as Record<string, string | undefined>;
    const path = `/hq/updates/${u.key}`;
    useEffect(() => {
        if (find === null) return;
        const timer = setTimeout(() => router.get(path, find.trim() ? { find: find.trim() } : {}, { only: ['centres'], preserveState: true, preserveScroll: true, replace: true }), 300);
        return () => clearTimeout(timer);
    }, [find, path]);
    const shown = [...picked, ...centres.filter((c) => !picked.some((p) => p.id === c.id))];
    const send = () => { form.transform((d) => ({ ...d, centres: picked.map((p) => p.id) }) as never); form.post(`${path}/start`); };
    return (
        <Card title={u.state === 'back' ? 'Start again' : 'Who gets it first?'} note={`Choose up to ${rules.most} ${u.who}s. Call them before. Who asked for new things stands first.`} className="mt-4 max-w-4xl">
            <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); send(); }}>
                <Field label={`Find a ${u.who}`} htmlFor="find" error={e.centres}><input id="find" type="search" autoComplete="off" maxLength={80} value={find ?? ''} onChange={(ev) => setFind(ev.target.value)} /></Field>
                <div className="grid gap-1 sm:grid-cols-2">{shown.map((c) => { const on = picked.some((p) => p.id === c.id); return <label key={c.id} className="flex min-h-11 min-w-0 items-center gap-3 font-normal"><input type="checkbox" checked={on} disabled={!on && picked.length >= rules.most} onChange={() => { setPicked(on ? picked.filter((p) => p.id !== c.id) : [...picked, c]); form.clearErrors(); }} className="!size-5 shrink-0" /><span className="min-w-0 break-words">{c.name}{c.asked && <b className="text-good">, wants to be first</b>}</span></label>; })}</div>
                {u.care && !u.law && <label className="flex min-h-11 items-center gap-3 rounded-2xl bg-[#fff1cf] p-3.5 font-normal"><input type="checkbox" checked={form.data.law} onChange={(ev) => form.setData('law', ev.target.checked)} className="!size-6 shrink-0" /><span><b>This changes how care is given.</b> We have checked if {land().offices.medicines} has to be told, and a doctor has tried it.</span></label>}
                {u.law && <label className="flex min-h-11 items-center gap-3 rounded-2xl bg-[#fff1cf] p-3.5 font-normal"><input type="checkbox" checked={form.data.law} onChange={(ev) => form.setData('law', ev.target.checked)} className="!size-6 shrink-0" /><span className="min-w-0 break-words"><b>We have it on paper.</b> {u.law}</span></label>}
                <div><Button type="submit" icon={Rocket} className="min-h-14 max-sm:w-full" disabled={form.processing || picked.length === 0}>{picked.length === 0 ? `Choose a ${u.who} first` : `Give it to ${picked.length} ${picked.length === 1 ? u.who : `${u.who}s`}`}</Button></div>
            </form>
        </Card>
    );
}

function Why({ path, title, note, button, icon, onBack }: { path: string; title: string; note: string; button: string; icon: typeof Undo2; onBack: () => void }) {
    const form = useForm({ why: '' });
    return <Card area="store" title={title} note={note} className="mt-4 max-w-4xl"><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(path, { onSuccess: onBack }); }}><Field label="Why?" htmlFor="why" error={form.errors.why}><input id="why" autoFocus autoComplete="off" maxLength={300} value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors(); }} /></Field><div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={icon} disabled={form.processing}>{button}</Button><Button quiet onClick={onBack}>Leave it</Button></div></form></Card>;
}

export default function Update({ update: u, first, chart, errors, voices, events, centres, rules, ...frame }: Props) {
    const [open, setOpen] = useState<'' | 'pause' | 'go-on' | 'back'>('');
    const [busy, setBusy] = useState(false);
    const path = `/hq/updates/${u.key}`;
    const h = u.health;
    const nextWords = u.next === null ? 'Finish it' : u.next === 100 ? 'Give it to all' : `Give it to ${u.next}%`;
    const head = { ready: 'Nobody has it yet', back: `No ${u.who} has it now`, done: `All ${u.who}s have it for good`, paused: 'Nobody new gets it', running: u.percent === 0 ? `${u.has} ${u.has === 1 ? `${u.who} tries` : `${u.who}s try`} it` : `${u.has} of ${u.of} ${u.who}s have it` }[u.state];
    return (
        <HqShell at="updates" title={u.title} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/updates')}>All updates</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7">
                <div className="mb-3 flex flex-wrap gap-1.5"><UpdatePill u={u} /><HealthPill u={u} /></div>
                <h2 className="text-3xl">{head}</h2><p className="mt-1 text-lg break-words">{u.state === 'running' ? (u.stops ?? 'The numbers are good. The next wave can go.') : u.why ?? u.words}</p>
                {!['ready', 'back'].includes(u.state) && <div className="mt-4 max-w-xl"><Waves u={u} /></div>}
                <div className="mt-4 flex flex-wrap gap-2.5 max-sm:*:w-full">
                    {u.state === 'running' && !u.stops && <Button icon={Rocket} className="min-h-14" disabled={busy} onClick={() => router.post(`${path}/next`, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{nextWords}</Button>}
                    {u.state === 'paused' && <Button icon={Play} className="min-h-14" onClick={() => setOpen('go-on')}>Let it go on</Button>}
                    {u.state === 'running' && <Button quiet icon={Pause} className="min-h-14" onClick={() => setOpen('pause')}>Pause</Button>}
                    {['running', 'paused', 'done'].includes(u.state) && <Button quiet icon={Undo2} className="min-h-14" onClick={() => setOpen('back')}>Take it back</Button>}
                </div>
            </section>
            {open === 'back' && <Why key="back" path={`${path}/back`} title={`Take it back from every ${u.who}?`} note={u.back} button="Yes, take it back now" icon={Undo2} onBack={() => setOpen('')} />}
            {open === 'pause' && <Why key="pause" path={`${path}/pause`} title="Pause it?" note="Who has it keeps it. Nobody new gets it." button="Yes, pause it" icon={Pause} onBack={() => setOpen('')} />}
            {open === 'go-on' && <Why key="go-on" path={`${path}/go-on`} title="Let it go on?" note="Only after you have looked. The numbers begin again." button="Yes, go on" icon={Play} onBack={() => setOpen('')} />}
            {['ready', 'back'].includes(u.state) && <Start u={u} centres={centres} rules={rules} />}
            {h && <Tiles tiles={[
                { area: 'centres', icon: Building2, value: `${u.has} of ${u.of}`, label: u.who === 'vendor' ? 'Vendors have it' : 'Centres have it' }, { area: 'control', icon: FileText, value: plain(h.with.pages), label: 'Pages opened with it', note: `At least ${h.enough} for each step` },
                { area: 'store', icon: Bug, value: part(h.with.errors, h.with.pages), label: 'Pages with an error', note: `Without it ${part(h.without.errors, h.without.pages)}` }, { area: 'money', icon: ThumbsUp, value: `${h.good} yes, ${h.wrong} no`, label: 'Centres say it works' },
            ]} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {chart && chart.labels.length > 0 && <ChartCard title="Pages with an error" note="Of 100 pages, per day" labels={chart.labels} series={[{ name: 'With it', values: chart.with }, { name: 'Without it', values: chart.without }]}><LineChart label="Errors per 100 pages" labels={chart.labels} series={[{ name: 'With it', values: chart.with }, { name: 'Without it', values: chart.without }]} /></ChartCard>}
                {h && <Card title="Where it broke" note="Names of pages, never of patients">{errors.length === 0 ? <p>No page has broken.</p> : <BarList rows={errors} />}</Card>}
                {h && <Card title="What centres say">{voices.length === 0 ? <p>Nobody has said something yet. Call the first centres.</p> : <ul className="grid gap-2.5">{voices.map((v) => <li key={v.id} className="rounded-2xl bg-k-tint p-3.5"><div className="flex flex-wrap items-center justify-between gap-2"><b className="break-words">{v.centre}</b><Pill area={v.good ? 'money' : 'store'} icon={v.good ? ThumbsUp : TriangleAlert}>{v.good ? 'It works' : 'Something is wrong'}</Pill></div>{v.words && <p className="mt-1 break-words">{v.words}</p>}<span className="text-mute">{v.at}</span></li>)}</ul>}</Card>}
                <Card title="About it" note={`Since version ${u.since}`}><p className="break-words">{u.words}</p><p className="mt-2 break-words"><b>When it goes back:</b> {u.back}</p>{first.length > 0 && <p className="mt-2 break-words"><b>First {u.who}s:</b> {first.join(', ')}</p>}</Card>
                {events.length > 0 && <Card title="What happened"><ul className="grid gap-2.5">{events.map((v) => <li key={v.id} className="border-b border-line pb-2.5 break-words last:border-0"><b>{v.actor}</b> {v.text}<span className="block text-mute">{v.at}</span></li>)}</ul></Card>}
            </div>
        </HqShell>
    );
}
