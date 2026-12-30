import { newKey } from '@bwm/domain/bill';
import { hardArea, hards, hardSubjects, sayHard, sayHead, sayLetters, sayLook, sayOrder, saysShown, saySubjects, type Hard, type SayAbout, type SayBoard, type SayFilter, type SayRow } from '@bwm/domain/family-says';
import { router, useForm } from '@inertiajs/react';
import { CircleHelp, Eye, Frown, Hourglass, MessageCircleHeart, PenLine, Reply, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { when } from '@/kit/lab';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { Few } from '@/kit/review';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

/** Somebody without a phone says it, and a person here writes it down. */
function Wrote({ onDone }: { onDone: () => void }) {
    const form = useForm({ about: '' as SayAbout | '', hard: null as Hard | null, words: '', name: '', key: newKey() });
    const [d, e] = [form.data, form.errors];
    const set = (v: Partial<typeof d>) => { form.setData((o) => ({ ...o, ...v })); form.clearErrors(); };
    return (
        <Card area="support" title="Somebody tells you how it was" note="Write their words, not yours. Do not defend anything" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/centre/family-says', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <Chips label="What is it about?" options={Object.entries(saySubjects) as [SayAbout, string][]} value={d.about} onPick={(about) => set({ about })} error={e.about} />
                <Chips label="How was it for this person?" options={hards.map((h) => [String(h), sayHard[`${h}`]] as [string, string])} value={d.hard === null ? '' : String(d.hard)} onPick={(h) => set({ hard: Number(h) as Hard })} error={e.hard} />
                <Field label="In their own words" htmlFor="w-words" error={e.words}><textarea id="w-words" rows={4} maxLength={sayLetters} value={d.words} onChange={(x) => set({ words: x.target.value })} /></Field>
                <Field label="Name" unit="only if this person wants it" htmlFor="w-name" error={e.name}><input id="w-name" maxLength={100} autoComplete="off" value={d.name} onChange={(x) => set({ name: x.target.value })} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={PenLine} disabled={form.processing}>Write it down</Button></div></form></Card>
    );
}

function Words({ r, step, onDone }: { r: SayRow; step: 'answer' | 'hq'; onDone: () => void }) {
    const form = useForm({ words: '', key: newKey() });
    const hq = step === 'hq';
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/family-says/${r.id}/${step}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label={hq ? 'What does not work in the program?' : 'Your answer'} unit={hq ? 'your own words, no name and nothing about health' : 'simple words, no excuse'} htmlFor="a-words" error={form.errors.words}><textarea id="a-words" rows={3} maxLength={1000} value={form.data.words} onChange={(x) => { form.setData('words', x.target.value); form.clearErrors(); }} /></Field>
            {hq && <p>HQ does not get the message of the family, only what you write here.</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>{hq ? 'Ask HQ' : 'Send the answer'}</Button></div></form>
    );
}

function One({ r }: { r: SayRow }) {
    const [does, setDoes] = useState<'' | 'answer' | 'hq'>('');
    const look = sayLook[r.state];
    const title = saySubjects[r.about];
    return (
        <li aria-label={title} data-area={hardArea[r.hard]} className="rounded-3xl border-[1.5px] border-line bg-white p-4 sm:p-5">
            <div className="flex flex-wrap items-start justify-between gap-2.5"><h3 className="min-w-52 flex-1 text-xl break-words">{title}</h3><span className="flex flex-wrap gap-2"><Pill area={hardArea[r.hard]}>{sayHard[`${r.hard}`]}</Pill><Pill area={look.area}>{look.words}</Pill></span></div>
            <p className="text-mute">{r.name ?? 'Without a name'}, {when(r.at)}{r.wrote && `. Written down by ${r.wrote}`}</p><p className="mt-2 text-lg break-words whitespace-pre-line">{r.words}</p>
            {r.lines.length > 0 && <ol className="mt-3 grid gap-2">{r.lines.map((l) => <li key={l.id} className="rounded-2xl bg-k-tint p-3.5 break-words"><b>{l.kind === 'look' ? 'Read' : l.kind === 'answer' ? 'Answer' : `Asked HQ${l.help ? `, question ${l.help.number}` : ''}`}</b> <span className="text-mute">{l.by}, {when(l.at)}</span>{l.words && <p className="whitespace-pre-line">{l.words}</p>}{l.help && <Button quiet className={`mt-2 ${small}`} aria-label={`${l.help.answered ? 'Read what HQ says' : 'Open the question'}: ${l.help.number}`} onClick={() => router.visit(`/centre/help/${l.help!.id}`)}>{l.help.answered ? 'Read what HQ says' : 'Open the question'}</Button>}</li>)}</ol>}
            {does ? <Words r={r} step={does} onDone={() => setDoes('')} /> : r.state !== 'done' && <div className="mt-3 flex flex-wrap gap-2.5"><Button icon={Reply} className={small} aria-label={`Answer: ${title}`} onClick={() => setDoes('answer')}>Answer</Button>{r.state === 'new' && <Button quiet icon={Eye} className={small} aria-label={`I look at it: ${title}`} onClick={() => router.post(`/centre/family-says/${r.id}/look`, { key: newKey() }, { preserveScroll: true })}>I look at it</Button>}{r.state !== 'hq' && <Button quiet icon={CircleHelp} className={small} aria-label={`The program has to change: ${title}`} onClick={() => setDoes('hq')}>The program has to change</Button>}</div>}
        </li>
    );
}

/** What families say in their own words. No marks for anybody who works here. */
export default function FamilySays({ board: b, ...frame }: CentreFrame & { board: SayBoard }) {
    const [only, setOnly] = useState<SayFilter>('open');
    const [writes, setWrites] = useState(false);
    const head = sayHead(b.rows);
    const open = b.rows.filter((r) => r.state !== 'done');
    const rows = sayOrder(saysShown(b.rows, only));
    const filters: [SayFilter, string][] = [['open', 'Waits'], ['hard', 'Very hard'], ['done', 'Answered'], ['all', 'All']];
    const series = [{ name: 'Easy', values: b.chart.easy }, { name: 'A little hard', values: b.chart.little }, { name: 'Very hard', values: b.chart.very }];
    const hard = hardSubjects(b.rows);
    return (
        <CentreShell at="says" title="What families say" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></div>{!writes && <Button icon={PenLine} className="min-h-14 max-sm:w-full" onClick={() => setWrites(true)}>Somebody tells me</Button>}</section>
            {writes && <Wrote onDone={() => setWrites(false)} />}
            <Tiles tiles={[{ area: 'support', icon: MessageCircleHeart, value: String(open.filter((r) => r.state === 'new').length), label: 'Not read yet' }, { area: 'day', icon: Hourglass, value: open.length ? `${Math.floor(Math.max(...open.map((r) => r.hours)) / 24)} days` : 'None', label: 'Waits longest' }, { area: 'store', icon: Frown, value: String(b.rows.filter((r) => r.hard === 3).length), label: 'Were very hard', note: 'In 90 days' }, { area: 'money', icon: Reply, value: `${b.rows.length - open.length} of ${b.rows.length}`, label: 'Have an answer' }]} />
            <p className="mt-4 flex flex-wrap items-center gap-3 rounded-2xl bg-[#fff1cf] p-3.5"><TriangleAlert size={22} aria-hidden className="shrink-0" /><span className="min-w-52 flex-1">Has somebody been hurt, or could it happen? Then an answer is not enough.</span><Button quiet className={small} onClick={() => router.visit('/centre/safety')}>Report it under Safety</Button></p>
            <div role="group" aria-label="Which ones" className="mt-4 mb-3 flex flex-wrap gap-2">{filters.map(([k, w]) => <button key={k} type="button" aria-pressed={only === k} className={chip(only === k)} onClick={() => setOnly(k)}>{w} ({saysShown(b.rows, k).length})</button>)}</div>
            {rows.length === 0 ? <Card title="Nothing here"><p>{b.rows.length === 0 ? 'Patients who use the app find "Tell us how it was" on their first page.' : 'Choose another button.'}</p></Card> : <Few key={only} all={rows} most={6} what="messages">{(r) => <One key={`${r.id}${r.lines.length}`} r={r} />}</Few>}
            <div className="mt-6 grid items-start gap-4 lg:grid-cols-2"><ChartCard title="How it was, by week" note="Only people who said something. The others may think differently" first="Week" labels={b.chart.labels} series={series}><ColumnChart label="How it was, by week" labels={b.chart.labels} series={series} side /></ChartCard>
                <Card area="store" title="What was hard" note="In 90 days">{hard.length ? <BarList rows={hard} /> : <p>Nothing yet.</p>}</Card></div>
        </CentreShell>
    );
}
