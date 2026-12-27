import { inspectionHead, pageWords, subjectTitle, type InspectionBoard } from '@bwm/domain/inspect';
import { router } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, ClipboardCheck, Clock, Eye, Plus } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, LineChart } from '@/kit/charts';
import { FindingCard } from '@/kit/inspect';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** Everything that inspectors found, and who comes next. Somebody without the lists sees only the own repairs. */
export default function Inspections({ page: b, ...frame }: CentreFrame & { page: InspectionBoard }) {
    const [done, setDone] = useState('');
    const n = b.numbers;
    const head = inspectionHead(b);
    const series = [{ name: 'Found', values: b.months.found }, { name: 'Repaired', values: b.months.repaired }];
    const most = Math.max(1, ...b.subjects.map((s) => s.all));
    return (
        <CentreShell at="safety" title="Inspections" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/safety')}>Safety</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.note}</p></div>{b.may.keep && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/inspections/new')}>An inspector comes</Button>}</section>
            {b.may.see && <Tiles tiles={[{ area: 'control', icon: ClipboardCheck, value: String(n.visits), label: 'Visits', note: 'In one year' }, { area: 'day', icon: Clock, value: String(n.open), label: 'To repair', note: n.late ? `${n.late} late` : 'None is late' }, { area: 'centres', icon: Eye, value: String(n.look), label: 'Repaired, to look at' }, { area: 'money', icon: BadgeCheck, value: n.repaired ? `${n.inTime} of ${n.repaired}` : '0', label: 'Repaired in time', note: 'In one year' }]} />}
            {b.release.length > 0 && <Card area="support" title="Files to read and release" note="You may read notes, so you decide" className="mt-4"><ul className="flex flex-wrap gap-2.5">{b.release.map((f) => <li key={f.id}><Button onClick={() => router.visit(`/centre/inspections/files/${f.id}`)}>Patient {f.number}, inspection {f.visit}</Button></li>)}</ul></Card>}
            <Card title={b.may.see ? 'Findings that are not closed' : 'Yours to repair'} note="The nearest last day first" className="mt-4">{b.findings.length ? <ul className="grid gap-3 lg:grid-cols-2">{b.findings.map((f) => <FindingCard key={f.id} f={f}>{b.may.see ? <Button quiet className={`mt-3 ${small}`} aria-label={`Open inspection ${f.visit} for finding ${f.number}`} onClick={() => router.visit(`/centre/inspections/${f.inspection}`)}>Open inspection {f.visit}</Button> : f.state === 'open' && (done === f.id ? <WordsForm path={`/centre/inspections/findings/${f.id}/done`} name="words" label="What was done, and where can one see it?" button="It is repaired" onDone={() => setDone('')} /> : <Button className={`mt-3 ${small}`} onClick={() => setDone(f.id)}>It is repaired</Button>)}</FindingCard>)}</ul> : <p>Nothing. Good.</p>}</Card>
            {b.may.see && <>
                <Card title="Visits" className="mt-4"><List rows={b.visits} id={(v) => v.id} caption="Visits" empty="No inspector was written down yet." columns={[
                    { title: 'Office', cell: (v) => <span><b className="font-head text-lg break-words">{v.office}</b><span className="block break-words text-mute">{v.name}, inspection {v.number}</span></span> },
                    { title: 'Days', cell: (v) => (v.from === v.until ? day(v.from) : `${day(v.from)} to ${day(v.until)}`) },
                    { title: 'Page', cell: (v) => <span>{v.state === 'closed' ? <Pill area="money">Over</Pill> : <Pill area={pageWords[v.page].area}>{pageWords[v.page].title}</Pill>}{v.answerUntil && <span className="mt-1 block font-semibold">Answer until {day(v.answerUntil)}</span>}</span> },
                    { title: 'Open findings', right: true, cell: (v) => `${v.open} of ${v.all}` }, { title: '', right: true, cell: (v) => <Button quiet className={small} aria-label={`Open inspection ${v.number}`} onClick={() => router.visit(`/centre/inspections/${v.id}`)}>Open</Button> },
                ]} /></Card>
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2"><ChartCard title="Found and repaired" note="Findings, by month" first="Month" labels={b.months.labels} series={series}><LineChart label="Found and repaired" labels={b.months.labels} series={series} /></ChartCard>
                    <Card title="What they are about" note="In one year. Dark: still to repair">{b.subjects.length ? <ul className="grid gap-3">{b.subjects.map((s) => <li key={s.key}><p className="flex justify-between gap-3"><span className="min-w-0 break-words">{subjectTitle(s.key)}</span><b className="shrink-0">{s.open} open of {s.all}</b></p><div aria-hidden className="mt-1 h-2.5 rounded-full bg-[#eef1f8]"><div className="flex h-full gap-0.5" style={{ width: `${(100 * s.all) / most}%` }}>{s.open > 0 && <span className="rounded-full bg-[#3f55dd]" style={{ width: `${(100 * s.open) / s.all}%` }} />}{s.open < s.all && <span className="flex-1 rounded-full bg-[#b9c1d6]" />}</div></div></li>)}</ul> : <p>No findings yet.</p>}</Card></div></>}
        </CentreShell>
    );
}
