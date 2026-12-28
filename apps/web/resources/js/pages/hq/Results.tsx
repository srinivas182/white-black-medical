import { functionState, needs, part, toImprove, verdicts, waitLabels, watchHead, type FunctionRow, type LookRow, type WatchPage } from '@bwm/domain/result-watch';
import { rate } from '@bwm/domain/test-words';
import { router, useForm } from '@inertiajs/react';
import { CircleHelp, Eye, MessageCircleQuestion, Pencil, Send } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Limit({ l, onDone }: { l: LookRow; onDone: () => void }) {
    const form = useForm({ key: l.key, value: l.limit === null ? '' : String(l.limit), source: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/hq/results', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="More than this is too much" unit="of 100" htmlFor="l-value" error={form.errors.value}><input id="l-value" inputMode="numeric" maxLength={3} autoComplete="off" className="sm:!w-40" value={form.data.value} onChange={(e) => { form.setData('value', e.target.value); form.clearErrors('value'); }} /></Field>
            <Field label="Who decided it, and when?" htmlFor="l-source" error={form.errors.source}><input id="l-source" maxLength={200} autoComplete="off" value={form.data.source} onChange={(e) => { form.setData('source', e.target.value); form.clearErrors('source'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function One({ f, open }: { f: FunctionRow; open: boolean }) {
    const s = functionState(f);
    return (
        <li className="min-w-0 rounded-2xl border-[1.5px] border-line p-3.5" data-testid="function">
            <div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-0 font-head text-lg break-words">{f.title}</b><Pill area={s.area}>{s.words}</Pill></div>
            <div className="mt-2 flex h-3 overflow-hidden rounded-full bg-line" role="img" aria-label={`${f.has} of ${f.of} centres have it, ${f.ready} can use it`}><span className="bg-k" style={{ width: `${part(f.ready, f.of)}%` }} /><span className="bg-k opacity-40" style={{ width: `${part(f.has - f.ready, f.of)}%` }} /></div>
            <p className="mt-1.5"><b>{f.has} of {f.of}</b> centres have it, <b>{f.ready}</b> can use it today.</p>
            {f.why.length > 0 && <ul className="mt-1.5 grid gap-1 text-mute">{f.why.map((w) => <li key={w.key} className="flex justify-between gap-3"><span className="min-w-0 break-words">{needs[w.key].title}</span><b className="tabular-nums text-ink">{w.many}</b></li>)}</ul>}
            {f.stops && <p className="mt-2 rounded-xl bg-[#fff1cf] p-2.5 break-words"><b>The next step waits.</b> {f.stops}</p>}
            {f.state === 'ready' && f.law && <p className="mt-2 rounded-xl bg-k-tint p-2.5 break-words"><b>Before the first centre:</b> {f.law}</p>}
            {open && <Button quiet={f.state !== 'running' || f.stops !== null} className={`${small} mt-3`} aria-label={`Open ${f.title}`} onClick={() => router.visit(`/hq/updates/${f.key}`)}>{f.state === 'running' && f.stops === null ? 'Give it to more' : 'Open'}</Button>}
        </li>
    );
}

/** Results for all centres: who has what, what holds a centre back, what patients ask, and which words fail. */
export default function Results({ page: p, ...frame }: HqFrame & { page: WatchPage }) {
    const [change, setChange] = useState('');
    const [most, setMost] = useState(8);
    const head = watchHead(p);
    const w = p.weeks;
    const sum = (n: number[]) => n.reduce((a, b) => a + b, 0);
    const [shown, opened, asked, stuck] = [sum(w.shown), sum(w.opened), sum(w.asked), sum(w.stuck)];
    const fast = w.waits.slice(0, 2).reduce((a, b) => a + b, 0);
    const fail = toImprove(p.texts, p.enough);
    const lines = [{ name: 'Shown', values: w.shown }, { name: 'Opened', values: w.opened }];
    const doubts = [{ name: 'Asked', values: w.asked }, { name: 'Not understood', values: w.stuck }];
    return (
        <HqShell at="results" title="Results" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 max-w-[62ch] text-lg">{head.text}</p>{p.counted && <p className="mt-2 text-mute">Counted {when(p.counted)}. No name of a patient and no value comes to HQ.</p>}</section>
            <Tiles tiles={[
                { area: 'centres', icon: Send, value: String(shown), label: 'Shown to patients', note: '8 weeks' }, { area: 'money', icon: Eye, value: shown ? `${part(opened, shown)}%` : 'None yet', label: 'Opened', note: `${opened} results` },
                { area: 'day', icon: MessageCircleQuestion, value: String(asked), label: 'With a question', note: sum(w.waits) ? `${part(fast, sum(w.waits))}% answered in a day` : undefined }, { area: 'store', icon: CircleHelp, value: String(stuck), label: 'Not understood', note: 'Taps on our words' },
            ]} />
            {w.hidden > 0 && <p className="mt-3 rounded-2xl bg-k-tint p-3.5">{w.hidden} {w.hidden === 1 ? 'week is' : 'weeks are'} left out, because fewer than {p.leastCentres} centres made {w.hidden === 1 ? 'it' : 'them'}.</p>}
            <Card title="May the next centres get it?" note={`The last ${p.days} days. When one is too high, it pauses by itself`} className="mt-4">
                <ul className="grid items-start gap-2.5 lg:grid-cols-2">{p.looks.map((l) => <li key={l.key} data-testid="look" className={`min-w-0 rounded-2xl border-[1.5px] p-3.5 ${l.verdict === 'bad' ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
                    <div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{l.title}</b><Pill area={verdicts[l.verdict].area}>{verdicts[l.verdict].words}</Pill></div>
                    <p className="text-mute">{l.about}.</p>
                    <p className="mt-1.5">{l.value === null ? `The number stays hidden: fewer than ${p.leastCentres} centres, or too few cases.` : <><b className="num font-head text-2xl">{l.value}</b> of 100, from {l.of} cases</>}</p>
                    <p className="break-words">{l.limit === null ? 'Nobody has decided what is too much.' : <>Too much: more than <b>{l.limit}</b>. <span className="text-mute">{l.source}, {l.by}, {day(l.on!.slice(0, 10))}</span></>}</p>
                    {p.maySet && (change === l.key ? <Limit l={l} onDone={() => setChange('')} /> : <Button quiet icon={Pencil} className={`${small} mt-2`} aria-label={`Decide: ${l.title}`} onClick={() => setChange(l.key)}>{l.limit === null ? 'Decide' : 'Change'}</Button>)}
                </li>)}</ul>
            </Card>
            <Card title="Who has what" note="Dark: can use it today. Light: has it, and something is missing" className="mt-4"><ul className="grid items-start gap-2.5 lg:grid-cols-2">{p.functions.map((f) => <One key={f.key} f={f} open={p.mayUpdate} />)}</ul></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="day" title="Centres to call" note="They have it, and cannot use it yet">{p.held.length ? <><ul className="grid gap-2.5">{p.held.slice(0, most).map((c) => <li key={c.id} className="rounded-2xl border-[1.5px] border-line p-3.5 break-words"><b className="font-head text-lg">{c.name}</b><ul className="mt-1 grid gap-1">{c.needs.map((n) => <li key={n}>{needs[n].title}. <span className="text-mute">{needs[n].next}.</span></li>)}</ul></li>)}</ul>
                    {p.held.length > most && <Button quiet className="mt-3 w-full" onClick={() => setMost(most + 12)}>Show {Math.min(12, p.held.length - most)} more</Button>}{p.heldMore > 0 && <p className="mt-2 text-mute">And {p.heldMore} more centres.</p>}</> : <p>Nobody. Every centre can use what it has.</p>}</Card>
                <Card area="store" title="Words to make better" note={`Not understood, of 100 people who opened it. From ${p.enough} people on`}>{fail.length ? <BarList rows={fail.slice(0, 8).map((t) => ({ name: t.title, value: rate(t), note: `${t.opened} opened` }))} /> : <p>{p.texts.length ? 'No text stands out, or too few people have read one.' : 'Nobody has opened a result with our words yet.'}</p>}
                    {frame.mayWords && <Button quiet className={`${small} mt-3`} onClick={() => router.visit(`/hq/test-words${fail[0] ? `?find=${encodeURIComponent(fail[0].title)}` : ''}`)}>{fail[0] ? `Write ${fail[0].title} better` : 'Open the words'}</Button>}</Card>
                <ChartCard title="Results shown and opened" note="By the week when they were shown" first="Week from" labels={w.labels} series={lines}><LineChart label="Results shown and opened by week" labels={w.labels} series={lines} /></ChartCard>
                <ChartCard title="Where patients had doubts" note="Questions to a doctor, and taps on our words" first="Week from" labels={w.labels} series={doubts}><LineChart label="Questions and taps by week" labels={w.labels} series={doubts} /></ChartCard>
                <Card title="How long patients waited for an answer" note="8 weeks. Who still waits counts too">{sum(w.waits) ? <BarList rows={w.waits.map((n, i) => ({ name: waitLabels[i]!, value: n }))} /> : <p>No question yet.</p>}</Card>
                <Card title="Which tests raise questions" note="Results where the patient asked, of 100 opened">{p.texts.filter((t) => t.asked > 0).length ? <BarList rows={[...p.texts].filter((t) => t.asked > 0).sort((a, b) => b.asked / b.opened - a.asked / a.opened).slice(0, 8).map((t) => ({ name: t.title, value: part(t.asked, t.opened), note: `${t.opened} opened` }))} format={(v) => `${v}%`} /> : <p>No question yet.</p>}</Card>
            </div>
        </HqShell>
    );
}
