import { shortTime, type CleanPage, type CleanRow } from '@bwm/domain/bed-board';
import { router, useForm } from '@inertiajs/react';
import { BedDouble, Check, Hourglass, Sparkles, Star, Timer, TriangleAlert, Wrench } from 'lucide-react';
import { useState } from 'react';
import { BedTabs, FreshLine } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import type { CentreFrame } from '@/kit/page';
import { small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

function First({ r, onDone }: { r: CleanRow; onDone: () => void }) {
    const form = useForm({ first: true, words: r.words });
    return <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/beds/${r.id}/first`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}><Field label="What has to be known?" unit="nothing about a patient, can stay empty" htmlFor={`first-${r.id}`} error={form.errors.words}><input id={`first-${r.id}`} autoComplete="off" maxLength={120} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Clean this one first</Button></div></form>;
}

function One({ r, first }: { r: CleanRow; first: boolean }) {
    const [does, setDoes] = useState<'' | 'broken' | 'first'>('');
    const back = () => setDoes('');
    const name = `${r.ward}, bed ${r.name}`;
    return (
        <li data-area={r.first ? 'support' : r.mine ? 'money' : 'day'} className={`rounded-3xl border-2 p-4 ${r.mine ? 'border-k bg-k-tint' : 'border-line'}`}>
            {(r.first || r.today || r.late) && <div className="mb-2 flex flex-wrap gap-1.5">{r.first && <Pill area="support" icon={Star}>First</Pill>}{r.today && <Pill area="centres">Somebody comes today</Pill>}{r.late && <Pill area="store" icon={TriangleAlert}>Waits too long</Pill>}</div>}
            <h3 className="text-2xl break-words">{name}</h3>
            <p className="text-lg">{r.mine ? `You clean it, ${shortTime(r.began ?? 0)}` : r.by ? `${r.by} cleans it, ${shortTime(r.began ?? 0)}` : `Waits ${shortTime(r.minutes)}`}</p>
            {r.words && <p className="mt-2 rounded-2xl bg-[#fff1cf] p-3 text-lg font-semibold break-words">{r.words}</p>}
            {does === 'broken' ? <WordsForm path={`/centre/beds/${r.id}/state`} label="What is broken?" button="Save" more={{ state: 'repair' }} onDone={back} /> : does === 'first' ? <First r={r} onDone={back} /> : (
                <div className="mt-3 grid gap-2.5">
                    {r.mine || r.by ? <Button icon={Check} className="min-h-16 w-full text-xl" quiet={!r.mine} aria-label={`It is clean: ${name}`} onClick={() => router.post(`/centre/beds/${r.id}/state`, { state: 'open' }, { preserveScroll: true })}>It is clean</Button> : <Button icon={Sparkles} className="min-h-16 w-full text-xl" aria-label={`I clean it now: ${name}`} onClick={() => router.post(`/centre/beds/${r.id}/begin`, {}, { preserveScroll: true })}>I clean it now</Button>}
                    <div className="flex flex-wrap gap-2.5">{r.by && !r.mine && <Button quiet className={small} aria-label={`I take over: ${name}`} onClick={() => router.post(`/centre/beds/${r.id}/begin`, {}, { preserveScroll: true })}>I take over</Button>}<Button quiet icon={Wrench} className={small} aria-label={`Something is broken: ${name}`} onClick={() => setDoes('broken')}>Something is broken</Button>
                        {first && <Button quiet icon={Star} className={small} aria-label={`${r.first ? 'Not first any more' : 'This one first'}: ${name}`} onClick={() => (r.first ? router.post(`/centre/beds/${r.id}/first`, { first: false, words: '' }, { preserveScroll: true }) : setDoes('first'))}>{r.first ? 'Not first any more' : 'This one first'}</Button>}</div>
                </div>)}
        </li>
    );
}

/** For people who clean. A place, a time, and one large button. Never a name of a patient. */
export default function BedClean({ clean: c, ...frame }: CentreFrame & { clean: CleanPage }) {
    const { stale } = useLive('clean', c, 15);
    const rows = [...c.rows].sort((a, b) => Number(b.mine) - Number(a.mine));
    const free = c.rows.filter((r) => !r.by).length;
    const series = [{ name: 'Minutes', values: c.chart }];
    return (
        <CentreShell at="beds" title="Cleaning" frame={frame}>
            <BedTabs at="clean" can={{ ask: false, setup: c.can.setup }} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{c.rows.length === 0 ? 'Every bed is clean' : free === 0 ? 'Every bed has somebody' : `${free} ${free === 1 ? 'bed waits' : 'beds wait'} for you`}</h2><p className="mt-1 text-lg">{c.waits > 0 ? `${c.waits} ${c.waits === 1 ? 'person waits' : 'people wait'} for a bed.` : 'Nobody waits for a bed now.'}</p><FreshLine at={c.at} stale={stale} /></div></section>
            {rows.length > 0 && <ul className="mt-4 grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">{rows.map((r) => <One key={r.id} r={r} first={c.can.first} />)}</ul>}
            <Tiles tiles={[
                { area: 'day', icon: Hourglass, value: String(c.rows.length), label: 'To clean' }, { area: 'money', icon: Check, value: String(c.done.all), label: 'Clean today', note: c.done.mine ? `${c.done.mine} by you` : undefined },
                { area: 'centres', icon: Timer, value: c.done.middle === null ? 'None' : shortTime(c.done.middle), label: 'From empty to clean', note: 'The middle of today' }, { area: 'support', icon: BedDouble, value: c.aim === null ? 'None' : shortTime(c.aim), label: 'Your own aim' },
            ]} />
            <ChartCard title="From empty to clean" note={`The middle of each day, in minutes. No column: none on that day${c.aim === null ? '' : `. Your aim is ${c.aim}`}`} className="mt-4" first="Day" labels={c.labels} series={series}><ColumnChart label="Minutes until a bed is clean" labels={c.labels} series={series} /></ChartCard>
            <Card className="mt-4"><p>How a bed is cleaned stands in the rules of your hospital. This page only knows where and since when.</p></Card>
        </CentreShell>
    );
}
