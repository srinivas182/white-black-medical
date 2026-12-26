import { shownSample } from '@bwm/domain/lab';
import { longFor, rangeWords, signAlone, signGroups, whyCounts, type Phrase, type SignGroup, type SignPage, type SignRow } from '@bwm/domain/lab-results';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Clock, ListChecks, PenLine, PhoneCall, Plus, ScanEye, X } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { Cap } from '@/kit/lab';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const open = (id: string) => router.visit(`/centre/bench/${id}`);

/** Every value stands on the page with its range and the one before: nobody signs a list of names. */
function Numbers({ r }: { r: SignRow }) {
    return <ul className="grid gap-1">{r.values.map((v) => <li key={v.key} className="flex flex-wrap items-baseline gap-x-2"><span>{v.name}</span><b className="font-head text-xl">{v.value}</b>{v.unit && <span>{v.unit}</span>}<span className="text-mute">{rangeWords(v) && `range ${rangeWords(v)}`}{r.before?.[v.key] !== undefined && `, before ${r.before[v.key]}`}</span></li>)}</ul>;
}

function Group({ g }: { g: SignGroup }) {
    const [on, setOn] = useState<string[]>([]);
    const form = useForm({ compared: false as boolean });
    const errors = form.errors as Record<string, string | undefined>;
    const flip = (id: string) => { setOn((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id])); form.clearErrors(); };
    const picked = g.rows.filter((r) => on.includes(r.id));
    const send = () => {
        form.transform((d) => ({ ...d, rows: picked.map((r) => ({ id: r.id, seen: r.seen })) }) as never);
        form.post('/centre/bench/sign', { preserveScroll: 'errors', onSuccess: () => { setOn([]); form.setData('compared', false); } });
    };
    return (
        <Card area="money" title={g.test} note={`${g.rows.length} as usual. Look at each line and tap it`}>
            <ul className="grid gap-2.5" aria-label={`${g.test}, as usual`}>{g.rows.map((r) => { const yes = on.includes(r.id); return (
                <li key={r.id}><label className={`grid cursor-pointer grid-cols-[auto_1fr] items-start gap-x-3 gap-y-1 rounded-2xl border-[1.5px] p-3.5 font-normal ${yes ? 'border-good bg-[#e2f5ec]' : 'border-line'}`}>
                    <input type="checkbox" checked={yes} onChange={() => flip(r.id)} aria-label={`${r.test} of ${r.patient}`} className="!size-6 !min-h-0 mt-0.5" />
                    <span className="grid min-w-0 gap-1 sm:grid-cols-[1fr_1.3fr] sm:gap-4"><span className="min-w-0"><b className="block font-head text-lg break-words">{r.patient}{r.urgent && <> <Pill area="support">Urgent</Pill></>}</b><span className="text-mute">Born {day(r.born)}, {shownSample(r.code, r.sticker)}. {r.typedBy}</span></span><Numbers r={r} /></span>
                </label></li>); })}</ul>
            {wrong(errors.rows)}
            <div className="mt-4 grid gap-3">
                <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.compared} onChange={(e) => { form.setData('compared', e.target.checked); form.clearErrors('compared'); }} className="!size-6 !min-h-0 shrink-0" />I have compared each one with the list of the machine</label>{wrong(errors.compared)}</div>
                <Button icon={PenLine} className="min-h-14 sm:justify-self-start" disabled={form.processing || picked.length === 0} onClick={send}>{picked.length === 0 ? 'Tap the lines you looked at' : picked.length === 1 ? 'Sign 1 result' : `Sign ${picked.length} results`}</Button>
            </div>
        </Card>
    );
}

function Sentences({ rows }: { rows: Phrase[] }) {
    const [adding, setAdding] = useState(false);
    const form = useForm({ title: '', words: '' });
    return (
        <Card area="setup" title="Ready sentences" note="Your own words. We have none for you">
            {rows.length === 0 ? <p>None yet. Write down what you type every day.</p> : <ul className="grid gap-2.5">{rows.map((p) => <li key={p.id} className="flex items-start gap-3 border-b border-line pb-2.5 last:border-0 last:pb-0"><span className="min-w-0 flex-1 break-words"><b className="block">{p.title}</b>{p.words}</span><Button quiet icon={X} className={small} aria-label={`Take away ${p.title}`} onClick={() => router.post(`/centre/bench/phrases/${p.id}/gone`, {}, { preserveScroll: true })}>Out</Button></li>)}</ul>}
            {adding ? <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/bench/phrases', { preserveScroll: true, onSuccess: (r) => { if (taken(r)) { form.reset(); setAdding(false); } } }); }}>
                <Field label="Short name" htmlFor="ph-t" error={form.errors.title}><input id="ph-t" maxLength={60} autoComplete="off" value={form.data.title} onChange={(e) => { form.setData('title', e.target.value); form.clearErrors('title'); }} /></Field>
                <Field label="The sentence" unit="no names of patients" htmlFor="ph-w" error={form.errors.words}><textarea id="ph-w" rows={3} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setAdding(false)}>Back</Button><Button type="submit" disabled={form.processing}>Save the sentence</Button></div>
            </form> : <Button quiet icon={Plus} className="mt-3" onClick={() => setAdding(true)}>Add a sentence</Button>}
        </Card>
    );
}

export default function BenchSign({ page: p, ...frame }: CentreFrame & { page: SignPage }) {
    const groups = signGroups(p.rows, p.most);
    const together = groups.reduce((n, g) => n + g.rows.length, 0);
    const alone = signAlone(p.rows);
    const mine = alone.filter((r) => r.may && !r.why.includes('mine'));
    const first = p.calls[0] ?? p.later[0] ?? mine[0];
    const why = whyCounts(alone, p.reasons);
    const series = [{ name: 'One by one', values: p.days.alone }, { name: 'Together', values: p.days.together }];
    const says = (r: SignRow) => (!r.may ? 'Waits for a pathologist' : r.why.map((k) => p.reasons[k]).join('. '));
    return (
        <CentreShell at="bench" title="Sign results" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/bench')}>Laboratory</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{p.calls.length ? `${p.calls.length} ${p.calls.length === 1 ? 'result is' : 'results are'} not confirmed` : p.rows.length + p.later.length ? `${p.rows.length + p.later.length} wait for a signature` : 'Everything is signed'}</h2>
                    <p className="mt-1 text-lg">{p.calls.length ? 'Nobody has said it back yet. This comes before every signature.' : alone.length ? `${alone.length} need a look one by one, ${together} are as usual.` : together ? 'All of them are as usual.' : 'Good.'}</p></div>
                {first && <Button icon={p.calls.length ? PhoneCall : ScanEye} className="min-h-14 max-sm:w-full" onClick={() => open(first.id)}>{p.calls.length ? 'Call now' : 'Start with the first'}</Button>}
            </section>
            <Tiles tiles={[
                { area: p.calls.length ? 'support' : 'money', icon: PhoneCall, value: String(p.calls.length), label: 'Not confirmed', note: p.numbers.calls === 0 ? 'None in 30 days' : `${p.numbers.inTime} of ${p.numbers.calls} within ${p.callMinutes} min` }, { area: 'day', icon: ScanEye, value: String(alone.length + p.later.length), label: 'One by one', note: 'Each has a reason' },
                { area: 'centres', icon: ListChecks, value: String(together), label: 'As usual', note: `Up to ${p.most} together` }, { area: 'money', icon: Clock, value: p.numbers.minutes === null ? 'None yet' : longFor(p.numbers.minutes), label: 'From typed to signed', note: 'The middle one, 30 days' },
            ]} />
            {p.calls.length > 0 && <Card area="support" title="Cannot wait, and nobody has confirmed" className="mt-4"><ul className="grid gap-2.5">{p.calls.map((r) => <li key={r.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-bad bg-[#fff5f6] p-3.5"><span className="min-w-52 flex-1 break-words"><b className="block font-head text-lg">{r.test}, {r.patient}</b>Out for {longFor(r.out ?? 0)}. Asked by {r.orderedBy}{r.raised && '. All doctors got a message'}</span><Button icon={PhoneCall} className={small} aria-label={`Call about ${r.test} of ${r.patient}`} onClick={() => open(r.id)}>Call</Button></li>)}</ul></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.7fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {(alone.length > 0 || p.later.length > 0) && <Card area="day" title="One by one" note="The reason stands beside each"><ul className="grid gap-2.5" aria-label="One by one">
                        {p.later.map((r) => <li key={r.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><Cap tube={r.tube} /><span className="min-w-52 flex-1 break-words"><b className="block font-head text-lg">{r.test}, {r.patient}</b><span className="font-semibold">It could not wait and is out. The signature is missing</span></span><Button quiet className={small} aria-label={`Sign ${r.test} of ${r.patient}`} onClick={() => open(r.id)}>Open</Button></li>)}
                        {alone.map((r) => <li key={r.id} className={`flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] p-3.5 ${r.values.some((v) => v.flag === 'call') ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}><Cap tube={r.tube} /><span className="grid min-w-52 flex-1 gap-1 break-words"><b className="font-head text-lg">{r.test}, {r.patient}{r.urgent && <> <Pill area="support">Urgent</Pill></>}</b>{r.values.length > 0 && <Numbers r={r} />}<span className="font-semibold">{says(r)}</span><span className="text-mute">Waits {longFor(r.waits)}, typed by {r.typedBy}</span></span><Button quiet className={small} aria-label={`Open ${r.test} of ${r.patient}`} onClick={() => open(r.id)}>Open</Button></li>)}
                    </ul></Card>}
                    {groups.map((g) => <Group key={`${g.testId}-${g.rows.map((r) => r.id).join()}`} g={g} />)}
                    {p.rows.length + p.later.length + p.calls.length === 0 && <Card title="Nothing waits"><p>A result comes here when somebody has typed it.</p></Card>}
                </div>
                <div className="grid min-w-0 gap-4">
                    <ChartCard title="Signed per day" note="Last 14 days" labels={p.days.labels} series={series}><ColumnChart label="Results signed per day" labels={p.days.labels} series={series} /></ChartCard>
                    {why.length > 0 && <Card title="Why one by one"><BarList rows={why} /></Card>}
                    <Sentences rows={p.phrases} />
                </div>
            </div>
        </CentreShell>
    );
}
