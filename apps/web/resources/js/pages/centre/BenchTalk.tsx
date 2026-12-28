import { canReadAgain, linkSays, pickSays, sayStep, sayWords, type ControlRow, type SayFilter, type SayRow, type TalkPage } from '@bwm/domain/lab-machines';
import { longFor, rangeWords } from '@bwm/domain/lab-results';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Clock, Gauge, Inbox, Keyboard, RefreshCw, Unplug } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { Cap, NothingYet, when } from '@/kit/lab';
import { Reasons, SayValues } from '@/kit/says';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const Tick = ({ on, set, error, children }: { on: boolean; set: (v: boolean) => void; error?: string; children: string }) => <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={on} onChange={(e) => set(e.target.checked)} className="!size-6 !min-h-0 shrink-0" />{children}</label>{wrong(error)}</div>;

/** The control of a machine. It is a check only when a person says so. */
function Control({ c, may }: { c: ControlRow; may: boolean }) {
    const [away, setAway] = useState(false);
    const form = useForm({ words: '', looked: false as boolean });
    const ready = c.hard === null && c.missing.length === 0;
    return (
        <Card area={c.outside ? 'support' : 'setup'} title={`${c.name}: its control`} note={`Came ${when(c.came)}`}>
            <ul className="grid gap-1.5">{c.values.map((v) => { const out = v.value !== '' && (Number(v.value.replace(/[<>]/, '')) < Number(v.low) || Number(v.value.replace(/[<>]/, '')) > Number(v.high)); return <li key={v.key} className="flex flex-wrap items-baseline justify-between gap-x-4 border-b border-line py-1.5 last:border-0"><span>{v.name}<span className="block text-mute">Limits {rangeWords(v)}{v.unit && ` ${v.unit}`}</span></span><span className="text-right"><b className="num font-head text-xl">{v.value || 'Not here yet'}</b>{out && <span className="block font-semibold text-bad">Outside</span>}</span></li>; })}</ul>
            {c.outside && <p className="mt-3 rounded-2xl bg-[#fff0f2] p-3"><b>Outside the limits.</b> Until somebody has looked at it, no result of this machine can be confirmed or typed.</p>}
            {c.hard && <p className="mt-3 rounded-2xl bg-[#fff0f2] p-3 break-words"><b>{c.hard.words}.</b> {c.hard.next}</p>}
            {may && !away && <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/bench/machines/${c.machine}/link/control`, { preserveScroll: true }); }}>
                {ready && c.outside && <Field label="What do you do about it?" htmlFor={`co-${c.machine}`} error={form.errors.words}><input id={`co-${c.machine}`} maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>}
                {ready && c.soft && <Tick on={form.data.looked} set={(v) => { form.setData('looked', v); form.clearErrors('looked'); }} error={form.errors.looked}>I looked at the sign on the machine</Tick>}
                <div className="flex flex-wrap gap-2.5">{ready ? <Button type="submit" icon={Gauge} disabled={form.processing}>{c.outside ? 'Close the machine' : 'Make the check'}</Button> : <Button quiet icon={Gauge} onClick={() => router.visit('/centre/bench/machines')}>Type the check by hand</Button>}<Button quiet aria-label={`Put the control of ${c.name} away`} onClick={() => setAway(true)}>Put away</Button></div>
            </form>}
            {away && <WordsForm path={`/centre/bench/talk/${c.say}/away`} label="Why does this control not count?" button="Put it away" onDone={() => setAway(false)} />}
        </Card>
    );
}

function One({ r, may }: { r: SayRow; may: boolean }) {
    const [away, setAway] = useState(false);
    const form = useForm({ looked: false as boolean });
    const step = sayStep(r);
    const [area, words] = sayWords[step];
    const who = r.patient ? `${r.test} of ${r.patient}` : `tube ${r.sample || 'without a number'}`;
    return (
        <li data-area={area} className="min-w-0 rounded-3xl border-2 border-line bg-white p-4">
            <div className="mb-2 flex flex-wrap items-start gap-3">{r.tube && <Cap tube={r.tube} />}<div className="min-w-40 flex-1"><h3 className="text-xl break-words">{r.test || `Tube ${r.sample || 'without a number'}`}</h3><p className="break-words">{r.patient && `${r.patient}. `}{r.test && `Tube ${r.sample}`}</p><p className="text-mute">{r.machine}, {when(r.came)}</p></div><span className="flex flex-wrap gap-1.5"><Pill area={area}>{words}</Pill>{r.urgent && <Pill area="support">Urgent</Pill>}</span></div>
            {r.rows.length > 0 && <SayValues r={r} />}
            <div className="mt-2"><Reasons r={r} /></div>
            {step === 'wait' && <p className="mt-2 rounded-2xl bg-[#fff1cf] p-3"><b>{r.machine} has no good check now.</b> Check it first, then confirm.</p>}
            {may && !away && <form noValidate className="mt-3 grid gap-2" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/bench/talk/${r.id}/take`, { preserveScroll: true }); }}>
                {step === 'look' && !r.open && <Tick on={form.data.looked} set={(v) => { form.setData('looked', v); form.clearErrors('looked'); }} error={form.errors.looked}>I looked at the machine and the tube</Tick>}
                <div className="flex flex-wrap gap-2.5">
                    {(step === 'confirm' || step === 'look') && !r.open && <Button type="submit" icon={Check} aria-label={`Confirm ${who}`} disabled={form.processing}>Confirm</Button>}
                    {r.work && (r.open || r.hard || step === 'look') && <Button quiet={!r.open} icon={Keyboard} aria-label={`Open ${who}`} onClick={() => router.visit(`/centre/bench/${r.work}`)}>{r.open ? 'Type what is missing' : 'Open the test'}</Button>}
                    {canReadAgain(r) && <Button quiet icon={RefreshCw} aria-label={`Read ${who} again`} onClick={() => router.post(`/centre/bench/talk/${r.id}/again`, {}, { preserveScroll: true })}>Read again</Button>}
                    <Button quiet aria-label={`Put ${who} away`} onClick={() => setAway(true)}>Put away</Button>
                </div>
            </form>}
            {away && <WordsForm path={`/centre/bench/talk/${r.id}/away`} label="Why is it not used?" button="Put it away" onDone={() => setAway(false)} />}
        </li>
    );
}

export default function BenchTalk({ page: p, ...frame }: CentreFrame & { page: TalkPage }) {
    const [only, setOnly] = useState<SayFilter>('all');
    const n = p.numbers;
    const count = (f: SayFilter) => pickSays(p.rows, f).length;
    const rows = pickSays(p.rows, only);
    const silent = p.machines.filter((m) => m.state === 'silent' || m.state === 'trouble');
    const bad = p.controls.filter((c) => c.outside).length;
    const series = [{ name: 'From the machine', values: p.days.machine }, { name: 'Typed by hand', values: p.days.hand }];
    const wait = p.rows.length + p.controls.length;
    return (
        <CentreShell at="bench" title="Sent by machines" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/bench')}>Laboratory</Button><Button quiet icon={Gauge} onClick={() => router.visit('/centre/bench/machines')}>Machines and checks</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{bad ? `${bad} ${bad === 1 ? 'control is' : 'controls are'} outside the limits` : wait ? `${wait} ${wait === 1 ? 'waits' : 'wait'} for your look` : 'Nothing waits'}</h2><p className="mt-1 text-lg">{bad ? 'Look at the control first. Results of that machine wait.' : 'A machine only proposes. You confirm, and a second person releases.'}</p></section>
            {silent.length > 0 && <section aria-label="Silent machines" className="mt-4 grid gap-1.5 rounded-3xl bg-[#fff0f2] p-4">{silent.map((m) => <p key={m.id} className="flex items-start gap-3 text-lg"><Unplug aria-hidden className="mt-1 shrink-0" /><span className="min-w-0 break-words"><b>{m.name}.</b> {linkSays(m, when).words}.</span></p>)}</section>}
            <Tiles tiles={[
                { area: 'money', icon: Keyboard, value: n.share === null ? 'None yet' : `${n.share} %`, label: 'Without typing', note: `${p.days30} days` }, { area: 'day', icon: Inbox, value: String(n.waits), label: 'Wait for a look', note: `${n.away} put away in ${p.days30} days` },
                { area: 'support', icon: Unplug, value: String(n.silent), label: n.silent === 1 ? 'Silent machine' : 'Silent machines' }, { area: 'centres', icon: Clock, value: n.minutes === null ? 'None yet' : longFor(n.minutes), label: 'From machine to confirmed', note: 'The middle one' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.6fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {p.controls.map((c) => <Control key={c.machine + c.say} c={c} may={p.may.take} />)}
                    <Card title="Results" note="Compare name and tube, then confirm">
                        <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['all', `All, ${p.rows.length}`], ...(['confirm', 'look', 'wait', 'hand'] as const).map((k) => [k, `${sayWords[k][1]}, ${count(k)}`])] as [SayFilter, string][]).filter(([k]) => k === 'all' || k === only || count(k) > 0).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{t}</button>)}</div>
                        {rows.length ? <ul className="grid gap-3">{rows.map((r) => <One key={r.id} r={r} may={p.may.take} />)}</ul> : <NothingYet>Nothing here. What a machine sends comes here by itself.</NothingYet>}
                    </Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card area="setup" title="Machines" note="A silent machine stops nobody: type by hand">{p.machines.length ? <ul className="grid gap-3">{p.machines.map((m) => { const s = linkSays(m, when); return <li key={m.id} className="border-b border-line pb-3 last:border-0 last:pb-0"><div className="flex flex-wrap items-center justify-between gap-2"><b className="min-w-0 font-head text-lg break-words">{m.name}</b><Pill area={s.area}>{s.pill}</Pill></div><p className="text-mute break-words">{s.words}</p>{p.may.setUp && <Button quiet className={`${small} mt-2`} aria-label={`How ${m.name} sends`} onClick={() => router.visit(`/centre/bench/machines/${m.id}/link`)}>How it sends</Button>}</li>; })}</ul> : <NothingYet>No machine is written down yet.</NothingYet>}</Card>
                    <ChartCard title="Results per day" note="Last 14 days, of machines that are connected" labels={p.days.labels} series={series}><LineChart label="Results from the machine and typed by hand" labels={p.days.labels} series={series} /></ChartCard>
                    {p.why.length > 0 && <Card title="Why somebody had to look" note={`${p.days30} days`}><BarList rows={p.why} /></Card>}
                </div>
            </div>
        </CentreShell>
    );
}
