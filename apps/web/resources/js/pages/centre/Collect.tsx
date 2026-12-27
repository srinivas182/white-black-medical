import { collectHead, hoursWords, isOpen, limitWords, type CollectBoard, type LabLimits, type LabSide, type OutsideRow } from '@bwm/domain/collect';
import { keeps, type Keep } from '@bwm/domain/lab';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, CalendarClock, CircleAlert, Clock, FileText, House, PackageCheck, Phone, ThermometerSun } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, LineChart } from '@/kit/charts';
import { WarmPill } from '@/kit/collect';
import { NothingYet, when } from '@/kit/lab';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { Visit } from '@/kit/pickup';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

/** One line for each result that another laboratory still has. */
function Wait({ r, type }: { r: OutsideRow; type: boolean }) {
    const [paper, setPaper] = useState(false);
    return (
        <li aria-label={`${r.test} of ${r.patient}`} className={`rounded-2xl border-[1.5px] p-3.5 ${r.late ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
            <p className="flex flex-wrap items-center gap-2"><b className="font-head text-lg break-words">{r.test}</b>{r.urgent && <Pill area="support">Urgent</Pill>}<Pill area={r.state === 'typed' ? 'centres' : r.late ? 'support' : 'day'} icon={r.late ? Clock : undefined}>{r.state === 'typed' ? 'Needs a second person' : r.late ? 'Late' : 'The laboratory works on it'}</Pill></p>
            <p className="break-words">{r.patient}</p><p className="text-mute break-words">{r.lab}, there since {when(r.since)}.{r.state === 'typed' ? ` Typed by ${r.typedBy}` : r.due ? ` Promised for ${when(r.due)}` : ' No time was promised'}</p>
            {paper ? <WordsForm path={`/centre/collect/results/${r.id}/paper`} name="words" label="Where is the paper, and what happens now?" button="I have read it" onDone={() => setPaper(false)} /> : <div className="mt-2 flex flex-wrap items-center gap-2">{type && <Button className={small} aria-label={`${r.state === 'typed' ? 'Compare' : 'Type the result'}: ${r.test} of ${r.patient}`} onClick={() => router.visit(`/centre/bench/${r.id}`)}>{r.state === 'typed' ? 'Compare it' : 'Type the result'}</Button>}{r.state === 'todo' && type && <Button quiet icon={FileText} className={small} aria-label={`Only on paper: ${r.test} of ${r.patient}`} onClick={() => setPaper(true)}>Only on paper</Button>}{r.late && r.phone && <a href={`tel:${r.phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center gap-1.5 font-semibold underline underline-offset-4"><Phone size={17} aria-hidden />{r.phone}</a>}</div>}
        </li>
    );
}

function Limits({ labs }: { labs: LabLimits[] }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ lab: labs.length === 1 ? labs[0]!.id : '', keep: '' as Keep | '', low: '', high: '', copied: false });
    const errors = form.errors as Record<string, string | undefined>;
    const known = labs.flatMap((l) => l.keeps.map((k) => ({ lab: l.name, ...k })));
    return (
        <Card title="How warm may a bag be?" note="Copied by you from the handbook of the laboratory. We deliver no number">
            {known.length ? <ul className="grid gap-2">{known.map((k) => <li key={k.lab + k.keep} className="flex flex-wrap justify-between gap-x-4 border-b border-line pb-2 last:border-0"><span className="min-w-0 break-words">{k.lab}, {keeps[k.keep].toLowerCase()}<span className="block text-mute">Compared {k.copied}</span></span><b className="shrink-0">{limitWords(k.low, k.high)}</b></li>)}</ul> : <p>Nothing yet. Without it, nobody can see that a bag is too warm.</p>}
            {!open ? <Button quiet className="mt-3" onClick={() => setOpen(true)}>Write down a limit</Button> : <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, low: d.low.replace(',', '.'), high: d.high.replace(',', '.') }) as never); form.post('/centre/collect/limits', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setOpen(false); form.reset(); } } }); }}>
                <Chips label="Laboratory" options={labs.map((l): [string, string] => [l.id, l.name])} value={form.data.lab} onPick={(k) => { form.setData('lab', k); form.clearErrors('lab'); }} error={errors.lab} /><Chips label="Kept how?" options={Object.entries(keeps) as [Keep, string][]} value={form.data.keep} onPick={(k) => { form.setData('keep', k); form.clearErrors('keep'); }} error={errors.keep} />
                <div className="grid grid-cols-2 gap-3"><Field label="From" unit="°C" htmlFor="low" error={errors.low}><input id="low" maxLength={6} autoComplete="off" value={form.data.low} onChange={(e) => { form.setData('low', e.target.value); form.clearErrors('low'); }} /></Field><Field label="To" unit="°C" htmlFor="high" error={errors.high}><input id="high" maxLength={6} autoComplete="off" value={form.data.high} onChange={(e) => { form.setData('high', e.target.value); form.clearErrors('high'); }} /></Field></div>
                <div><label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-0.5 !size-6 !min-h-0 shrink-0" checked={form.data.copied} onChange={(e) => { form.setData('copied', e.target.checked); form.clearErrors('copied'); }} /><span>I have compared both numbers with the handbook</span></label>{wrong(errors.copied)}</div>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" disabled={form.processing}>Save</Button></div></form>}
        </Card>
    );
}

const of = (n: number, all: number) => (all ? `${n} of ${all}` : '0');

export default function Collect({ board: b, ...frame }: CentreFrame & { board: CollectBoard }) {
    const head = collectHead(b);
    const n = b.numbers;
    const visits = [...b.visits.filter(isOpen), ...b.visits.filter((v) => !isOpen(v))];
    const series = [{ name: 'In the promised time', values: b.months.a }, { name: 'Too early or too late', values: b.months.b }];
    return (
        <CentreShell at={frame.collect != null ? 'collect' : 'tests'} title="Samples from outside" frame={frame}>
            {frame.lab != null && <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/tests')}>Tests</Button></div>}
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.note}</p></section>
            <Tiles tiles={[{ area: 'day', icon: House, value: String(n.today), label: 'Visits today' }, { area: 'money', icon: BadgeCheck, value: of(n.inTime, n.visits), label: 'In the promised time', note: 'Last 30 days' }, ...(b.may.see ? [{ area: 'support', icon: ThermometerSun, value: String(n.watch), label: 'Too warm or too cold' } as const, { area: 'store', icon: CircleAlert, value: String(n.late), label: 'Results that are late' } as const] : [{ area: 'setup', icon: CalendarClock, value: String(b.toPlan.length), label: 'Patients without a visit' } as const])]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="day" title="Visits" note="The next one first">{visits.length ? <ul className="grid gap-3">{visits.map((v) => <Visit key={`${v.id}${v.state}${v.day}`} v={v} me={b.me} plan={b.may.plan} go={b.may.go} team={b.team} today={b.today} />)}</ul> : <NothingYet>No visit is planned.</NothingYet>}
                    {b.may.plan && b.toPlan.length > 0 && <div className="mt-5"><h3 className="font-head text-lg font-bold">Nobody goes there yet</h3><p className="text-mute">Most of them come to you. Plan a visit for who cannot.</p><ul className="mt-2 grid gap-2">{b.toPlan.slice(0, 30).map((t) => <li key={t.id} className="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-2 last:border-0"><span className="min-w-0 break-words"><b>{t.name}</b><span className="block text-mute">File {t.file}, {t.tubes} {t.tubes === 1 ? 'tube' : 'tubes'}</span></span><Button quiet className={small} aria-label={`Plan a visit to ${t.name}`} onClick={() => router.visit(`/centre/collect/new/${t.id}`)}>Plan a visit</Button></li>)}</ul></div>}</Card>
                {b.may.see && <div className="grid min-w-0 gap-4">
                    <Card area="setup" title="Bags on the way" note="Who has it now, and how warm it was">{b.bags.length ? <ul className="grid gap-3">{b.bags.map((g) => <li key={g.id} className={`rounded-2xl border-[1.5px] p-3.5 ${g.watch === 'open' ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}><p className="flex flex-wrap items-center gap-2"><b className="font-head text-lg break-words">{g.lab}</b><WarmPill warmth={g.warmth} degrees={g.degrees} />{g.late && <Pill area="support" icon={Clock}>Late</Pill>}</p><p className="break-words">{g.holder} has it since {when(g.since)}</p><p className="text-mute">{g.tubes} {g.tubes === 1 ? 'tube' : 'tubes'}, {keeps[g.keep].toLowerCase()}. {g.there ? 'It has arrived' : `There before ${when(g.expected)}`}</p><Button quiet={g.watch !== 'open'} icon={PackageCheck} className={`mt-2 ${small}`} aria-label={`Open the bag for ${g.lab}, ${g.holder}`} onClick={() => router.visit(`/centre/tests/bags/${g.id}`)}>{g.watch === 'open' ? 'Decide' : 'Open'}</Button></li>)}</ul> : <NothingYet>No bag is on the way.</NothingYet>}</Card>
                    {b.results && <Card area="store" title="Results of other laboratories" note="They come on paper or by e-mail. One person types, another compares">{b.results.length ? <ul className="grid gap-3">{b.results.map((r) => <Wait key={r.id + r.state} r={r} type={b.may.type} />)}</ul> : <NothingYet>No result is missing.</NothingYet>}</Card>}
                </div>}
            </div>
            {b.may.see && b.labs.length > 0 && <Card title="Laboratories side by side" note="Last 6 months" className="mt-4"><List rows={b.labs} id={(l) => l.id} caption="Laboratories" empty="" columns={[
                { title: 'Laboratory', cell: (l: LabSide) => <b className="font-head text-lg break-words">{l.name}</b> }, { title: 'Tubes', right: true, cell: (l) => String(l.tubes) }, { title: 'Refused', right: true, cell: (l) => String(l.refused) }, { title: 'Lost', right: true, cell: (l) => String(l.lost) },
                { title: 'Bags too warm or cold', right: true, cell: (l) => (l.measured ? of(l.warm, l.measured) : 'Not measured') }, { title: 'Until the result', right: true, cell: (l) => (l.hours === null ? 'Not known' : <span>{hoursWords(l.hours)}<span className="block text-mute">middle of {l.results}</span></span>) }]} /></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2"><ChartCard title="Visits" note="By month" first="Month" labels={b.months.labels} series={series}><LineChart label="Visits" labels={b.months.labels} series={series} /></ChartCard>
                <div className="grid gap-4">{b.people.length > 0 && <Card title="Who went how often" note="Last 30 days, to share the work. Why tubes come back stands under Tests, without names"><ul className="grid gap-2">{b.people.map((p) => <li key={p.name} className="flex justify-between gap-3 border-b border-line pb-2 last:border-0"><span className="min-w-0 break-words">{p.name}</span><b className="shrink-0">{p.visits} {p.visits === 1 ? 'visit' : 'visits'}, {p.inTime} in time</b></li>)}</ul></Card>}{b.limits && <Limits labs={b.limits} />}</div></div>
        </CentreShell>
    );
}
