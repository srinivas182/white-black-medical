import { stepWords, weekday, type FixKind, type FixMark, type LabQualityBoard } from '@bwm/domain/lab-quality';
import { longFor } from '@bwm/domain/lab-results';
import { router } from '@inertiajs/react';
import { BookOpenCheck, CircleCheckBig, Clock, FilePenLine, Plus, Printer, Wrench } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { BarList, ChartCard, ColumnChart, LineChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { Mark, RepairForm, RepairIt, type Start } from '@/kit/labQuality';
import { when } from '@/kit/lab';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const views = [['late', 'Late now'], ['corrections', 'Corrected'], ['machines', 'Machines'], ['samples', 'Refused tubes']] as const;
type View = (typeof views)[number][0];

/** The day of who looks after the laboratory. Tubes have a code here, never the name of a patient. */
export default function LabQuality({ board: b, ...frame }: CentreFrame & { board: LabQualityBoard }) {
    const n = b.numbers;
    const [view, setView] = useState<View>(n.late ? 'late' : 'corrections');
    const [by, setBy] = useState<'hour' | 'day'>('hour');
    const [start, setStart] = useState<Start | null>(null);
    const open = b.fixes.filter((f) => f.step !== 'closed');
    const proof = open.filter((f) => f.step === 'proof');
    const slots = by === 'hour' ? b.hours : b.weekdays;
    const labels = slots.map((s) => (by === 'hour' ? `${s.at}:00` : weekday(s.at)));
    const series = [{ name: 'Minutes, the middle one', values: slots.map((s) => s.minutes) }];
    const weeks = [{ name: 'In time', values: b.weeks.percent }];
    const begin = (kind: FixKind, about: string | null, title: string, words: string) => { setStart({ kind, about, title, words }); window.scrollTo({ top: 0, behavior: 'smooth' }); };
    const line = (key: string, top: ReactNode, under: ReactNode, fix: FixMark | null, repair: () => void, name: string, more?: ReactNode) => (
        <li key={key} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="min-w-48 flex-1 break-words">{top}<span className="block text-mute">{under}</span></div><div className="flex flex-wrap gap-2">{more}{fix && <Mark fix={fix} />}{(!fix || fix.step === 'closed') && <RepairIt label={`Repair: ${name}`} onClick={repair} />}</div></li>
    );
    const rows: Record<View, ReactNode[]> = {
        late: b.late.map((w) => line(w.id, <><b className="font-head text-lg">{w.test}</b>, tube {w.code}{w.urgent && <span className="ml-2"><Pill area="support">Urgent</Pill></span>}</>, <><b className="text-bad">{longFor(w.minutes)} late.</b> {w.state === 'todo' ? 'Nobody has typed a result' : `Typed by ${w.by}, waits for a second person`}</>, null, () => begin('late', w.testId, `${w.test} has to be in time`, `${w.test} is late`), `${w.test}, tube ${w.code}`, <Button quiet className={small} aria-label={`Open ${w.test}, tube ${w.code}`} onClick={() => router.visit(`/centre/bench/${w.id}`)}>Open</Button>)),
        corrections: b.corrections.map((c) => line(c.id, <><b className="font-head text-lg">{c.test}</b>, tube {c.code}</>, <>{when(c.at)}. Why: {c.reason}.<span className={`block font-semibold ${c.last && !c.read ? 'text-bad' : 'text-ink'}`}>{!c.last ? 'Corrected again later' : c.read ? `The care team read it ${when(c.read.split(', ')[0]!)}, ${c.read.split(', ').slice(1).join(', ')}` : 'The care team has not read the new result'}</span></>, c.fix, () => begin('correction', c.id, `${c.test}: no wrong result again`, `Corrected: ${c.reason}`), `${c.test}, tube ${c.code}`)),
        machines: b.machines.map((m) => line(m.id, <b className="font-head text-lg">{m.name}</b>, <>{when(m.at)}. {m.closed ? 'Closed by a person' : m.values}. {m.words}</>, m.fix, () => begin('machine', m.id, `${m.name} has to be right`, m.closed ? m.words : m.values), `${m.name}, ${when(m.at)}`)),
        samples: b.samples.map((s) => line(s.id, <><b className="font-head text-lg">{s.why}</b>, tube {s.code}</>, <>{when(s.at)}. {s.tests}</>, s.fix, () => begin('sample', s.id, 'Fewer tubes that we cannot use', `Tube ${s.code}: ${s.why}`), `tube ${s.code}`)),
    };
    const empty: Record<View, string> = { late: 'Nothing is late. Good.', corrections: 'Nothing had to be corrected in 30 days.', machines: 'Every check was good in 30 days.', samples: 'No tube was refused in 30 days.' };
    return (
        <CentreShell at="labQuality" title="Lab quality" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.late ? `${n.late} ${n.late === 1 ? 'test is' : 'tests are'} late now` : proof.length ? `${proof.length} ${proof.length === 1 ? 'repair waits' : 'repairs wait'} for your look` : 'The laboratory is in order'}</h2>
                    <p className="mt-1 text-lg">{n.percent === null ? 'As soon as results go out, you see here how many are in time.' : `${n.percent} of 100 results were in time in 30 days${n.before === null ? '' : `, ${n.before} in the 30 days before`}. You set the time of each test yourself.`}</p></div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-1"><Button quiet icon={BookOpenCheck} onClick={() => router.visit('/centre/lab-quality/methods')}>Methods</Button><Button quiet icon={Printer} onClick={() => router.visit('/centre/lab-quality/paper')}>For an inspector</Button></div>
            </section>
            {start && <Card area="day" title="Open a repair" className="mt-4"><RepairForm key={start.about ?? 'other'} start={start} team={b.team} me={b.me} onDone={() => setStart(null)} /></Card>}
            <Tiles tiles={[{ area: 'money', icon: Clock, value: n.percent === null ? 'None yet' : `${n.percent}%`, label: 'In time', note: `${n.many} results, 30 days` }, { area: 'support', icon: FilePenLine, value: String(n.corrections), label: 'Corrected', note: '30 days' }, { area: 'day', icon: Wrench, value: String(n.fixes), label: 'Repairs open', note: proof.length ? `${proof.length} with proof to look at` : undefined }, { area: 'centres', icon: BookOpenCheck, value: String(n.unread), label: 'Methods not read', note: n.ending ? `${n.ending} ${n.ending === 1 ? 'method ends' : 'methods end'} soon` : 'People and methods' }]} />
            <Card title="Repairs" note="A cause, a person, proof. Somebody else closes it" className="mt-4" action={!start ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => begin('other', null, '', '')}>New</Button> : undefined}>
                <List rows={[...proof, ...b.fixes.filter((f) => f.step !== 'proof')]} id={(f) => f.id} caption="Repairs" empty="No repair is open. Open one from a line below." columns={[
                    { title: 'Repair', cell: (f) => <span><b className="font-head text-lg break-words">{f.title}</b><span className="block text-mute">Number {f.number}{f.cause && `. ${f.cause}`}</span></span> },
                    { title: 'Now', cell: (f) => <Pill area={stepWords[f.step].area}>{stepWords[f.step].words}</Pill> },
                    { title: 'With', cell: (f) => f.for },
                    { title: 'Until', cell: (f) => <span className={f.days < 0 && ['open', 'doing'].includes(f.step) ? 'font-semibold text-bad' : ''}>{day(f.due)}</span> },
                    { title: '', right: true, cell: (f) => <Button quiet className={small} aria-label={`Open repair ${f.number}, ${f.title}`} onClick={() => router.visit(`/centre/lab-quality/repairs/${f.id}`)}>Open</Button> },
                ]} />
            </Card>
            <Card title="What went wrong" note="Late now, and the last 30 days" className="mt-4">
                <div role="group" aria-label="What went wrong" className="mb-3 flex flex-wrap gap-2">{views.map(([k, w]) => <button key={k} type="button" aria-pressed={view === k} className={chip(view === k)} onClick={() => setView(k)}>{w}, {rows[k].length}</button>)}</div>
                {rows[view].length ? <ul className="grid max-h-[34rem] gap-2.5 overflow-y-auto lg:grid-cols-2" tabIndex={0} aria-label={views.find(([k]) => k === view)![1]}>{rows[view]}</ul> : <p className="flex items-center gap-2 rounded-2xl bg-k-tint p-4"><CircleCheckBig aria-hidden className="shrink-0" />{empty[view]}</p>}
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="In time, week by week" note="Of 100 results" first="Week from" labels={b.weeks.labels} series={weeks} format={(v) => `${v}%`}>{b.weeks.labels.length > 1 ? <LineChart label="In time, week by week" labels={b.weeks.labels} series={weeks} format={(v) => `${v}%`} axis={(v) => `${v}%`} /> : <p>The line starts with the second week.</p>}</ChartCard>
                <ChartCard title="How long it takes" note={by === 'hour' ? 'By the hour when the tube came, 30 days' : 'By the day when the tube came, 30 days'} first={by === 'hour' ? 'Hour' : 'Day'} labels={labels} series={series} format={longFor}>
                    <div role="group" aria-label="By" className="mb-2 flex gap-2">{([['hour', 'Hour'], ['day', 'Day']] as const).map(([k, w]) => <button key={k} type="button" aria-pressed={by === k} className={chip(by === k)} onClick={() => setBy(k)}>{w}</button>)}</div>
                    {slots.length ? <ColumnChart label="How long it takes" labels={labels} series={series} format={longFor} axis={String} /> : <p>No result yet.</p>}
                </ChartCard>
                <Card title="Each test" note="The one that is late most often comes first">
                    <List rows={b.tests} id={(t) => t.id} caption="Each test" empty="No result went out yet." columns={[
                        { title: 'Test', cell: (t) => <span><b className="break-words">{t.name}</b><span className="block text-mute">{t.many} results. {t.target === null ? 'No time set' : `Your time: ${longFor(t.target)}`}</span></span> },
                        { title: 'In time', right: true, cell: (t) => <b>{t.percent === null ? '' : `${t.percent}%`}</b> },
                        { title: 'Middle', right: true, cell: (t) => longFor(t.middle) },
                        { title: '9 of 10 within', right: true, cell: (t) => longFor(t.slow) },
                    ]} />
                    {b.noTarget.length > 0 && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>Without a time:</b> {b.noTarget.join(', ')}. They are not counted.</p>}
                </Card>
                <Card title="Why it happens" note="Causes of repairs, 6 months">{b.causes.length ? <BarList rows={b.causes} /> : <p>No cause was written down yet.</p>}</Card>
            </div>
        </CentreShell>
    );
}
