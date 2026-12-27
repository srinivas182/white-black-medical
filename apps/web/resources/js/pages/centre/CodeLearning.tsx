import type { Code } from '@bwm/domain/claims';
import { changeWords, refusalTodo, refusalWords, share, type LearningPage } from '@bwm/domain/code-hints';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, GraduationCap, PencilLine, Plus, Undo2, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { ask } from '@/kit/ask';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

/** A short lesson for colleagues. Made up, never the note of a patient. */
function Teach({ onBack }: { onBack: () => void }) {
    const form = useForm<{ words: string; codes: string[]; why: string; made_up: boolean }>({ words: '', codes: [], why: '', made_up: false });
    const [chosen, setChosen] = useState<Code[]>([]);
    const [typed, setTyped] = useState('');
    const [found, setFound] = useState<Code[]>([]);
    const e = form.errors as Record<string, string | undefined>;
    const put = (next: Code[]) => { setChosen(next); form.setData('codes', next.map((c) => c.code)); form.clearErrors(); };
    useEffect(() => { const q = typed.trim(); if (q.length < 2) { setFound([]); return; } const t = setTimeout(async () => { const got = await ask<{ codes: Code[] }>('GET', `/centre/claims/codes?q=${encodeURIComponent(q)}`); if (got.ok) setFound(got.data.codes.slice(0, 8)); }, 250); return () => clearTimeout(t); }, [typed]);
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post('/centre/claims/learning/examples', { onSuccess: (p) => { if (taken(p)) onBack(); } }); }}>
            <Field label="When a note says" unit="made up" htmlFor="t-words" error={e.words}><input id="t-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors('words'); }} /></Field>
            <div><Field label="Then take" unit="find it in your list" htmlFor="t-code"><input id="t-code" type="search" autoComplete="off" value={typed} onChange={(ev) => setTyped(ev.target.value)} /></Field>
                {found.length > 0 && <ul aria-label="Found" className="mt-2 grid gap-1.5">{found.filter((c) => !chosen.some((x) => x.code === c.code)).map((c) => <li key={c.code}><button type="button" className="min-h-12 w-full rounded-2xl border-[1.5px] border-line bg-white px-3.5 py-2 text-left break-words" onClick={() => { put([...chosen, c]); setTyped(''); setFound([]); }}><b>{c.code}</b> {c.words}</button></li>)}</ul>}
                {chosen.length > 0 && <ul aria-label="Codes of the example" className="mt-2 grid gap-1.5">{chosen.map((c) => <li key={c.code} className="flex items-center justify-between gap-2 rounded-2xl border-2 border-k bg-k-tint p-2 pl-3.5"><span className="min-w-0 break-words"><b>{c.code}</b> {c.words}</span><Button quiet icon={X} className={small} aria-label={`Take ${c.code} out`} onClick={() => put(chosen.filter((x) => x.code !== c.code))}>{''}</Button></li>)}</ul>}{wrong(e.codes ?? e['codes.0'])}</div>
            <Field label="Why this one?" unit="so that a colleague learns" htmlFor="t-why" error={e.why}><textarea id="t-why" rows={2} maxLength={300} value={form.data.why} onChange={(ev) => { form.setData('why', ev.target.value); form.clearErrors('why'); }} /></Field>
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-0.5 !size-6 !min-h-0 shrink-0" checked={form.data.made_up} onChange={(ev) => { form.setData('made_up', ev.target.checked); form.clearErrors('made_up'); }} /><span>These words are made up. They are not from the note of a patient</span></label>{wrong(e.made_up)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button type="submit" className="min-h-14 max-sm:flex-1" disabled={form.processing}>Sign the example</Button></div>
        </form>
    );
}

/** What helps, what does not, and what doctors teach each other. */
export default function Learning({ page: p, ...frame }: CentreFrame & { page: LearningPage }) {
    const [add, setAdd] = useState(false);
    const n = p.numbers;
    const series = [{ name: 'Took one that we showed', values: p.weeks.taken }, { name: 'Found another one', values: p.weeks.other }, { name: 'We had nothing to show', values: p.weeks.none }];
    return (
        <CentreShell at="claims" title="Help with codes" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/claims')}>All claims</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{n.helped ? `${share(n.taken, n.helped)} of the time a proposal was taken` : 'Nothing to count yet'}</h2><p className="mt-1 text-lg">{p.all ? 'All doctors here, 90 days.' : 'Your own claims, 90 days. Only you and the owner see them.'} Taken does not mean right: look at what came back.</p></div>{p.may.teach && p.hasList && !add && <Button icon={Plus} className="max-sm:w-full" onClick={() => setAdd(true)}>Write an example</Button>}</section>
            {!p.hasList && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>No list of codes is loaded.</b> Somebody who works with claims loads it in the settings of claims.</p>}
            {add && <Card area="setup" title="An example for colleagues" note="Your name stands beside it" className="mt-4"><Teach onBack={() => setAdd(false)} /></Card>}
            <Tiles tiles={[{ area: 'money', icon: BadgeCheck, value: share(n.taken, n.helped), label: 'Taken', note: `${n.confirmed} claims with a code` }, { area: 'day', icon: PencilLine, value: String(n.changed), label: 'Changed later' }, { area: 'support', icon: Undo2, value: String(n.back), label: 'Sent back for the code', note: `${n.asked} asked by our claims desk` }, { area: 'centres', icon: GraduationCap, value: String(p.examples.length), label: 'Examples' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Week by week" note="Claims with a first code" first="Week from" labels={p.weeks.labels} series={series}><ColumnChart label="Week by week" labels={p.weeks.labels} series={series} /></ChartCard>
                <Card title="Why a proposal was refused" note="90 days">{p.refused.length ? <><BarList rows={p.refused.map((r) => ({ name: refusalWords[r.key], value: r.many }))} /><p className="mt-3 rounded-2xl bg-k-tint p-3.5">{refusalTodo[p.refused[0]!.key]}</p></> : <p>Nobody has refused one.</p>}</Card>
                <Card title="Why codes were changed" note="After a question, or when it came back">{p.changed.length ? <BarList rows={p.changed.map((r) => ({ name: changeWords[r.key], value: r.many }))} /> : <p>No reason was given yet.</p>}</Card>
                {p.people && <Card title="Each doctor" note="Only you see this. It is for help, not for blame"><List rows={p.people} id={(d) => d.id} caption="Each doctor" empty="Nobody has confirmed a code yet." columns={[{ title: 'Doctor', cell: (d) => <b className="break-words">{d.name}</b> }, { title: 'Codes', right: true, cell: (d) => d.confirmed }, { title: 'Taken', right: true, cell: (d) => share(d.taken, d.helped) }, { title: 'Changed', right: true, cell: (d) => d.changed }, { title: 'Sent back', right: true, cell: (d) => d.back }]} /></Card>}
            </div>
            <Card title="Examples" note="A doctor signed each one. They show up beside a note with the same words" className="mt-4">{p.examples.length ? <ul className="grid gap-2.5 lg:grid-cols-2">{p.examples.map((x) => <li key={x.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="break-words"><b className="font-head text-lg">{x.words}</b></p>{x.codes.map((c) => <p key={c.code} className="break-words"><b>{c.code}</b> {c.words}</p>)}<p className="mt-1 break-words">Why: {x.why}</p><p className="mt-1 text-mute">{x.by}, {when(x.at)}</p>{p.may.teach && <Button quiet className={`mt-2 ${small}`} aria-label={`Take the example out: ${x.words}`} onClick={() => router.post(`/centre/claims/learning/examples/${x.id}/stop`, {}, { preserveScroll: true })}>Take it out</Button>}</li>)}</ul> : <p>None yet. One good example helps every colleague.</p>}</Card>
        </CentreShell>
    );
}
