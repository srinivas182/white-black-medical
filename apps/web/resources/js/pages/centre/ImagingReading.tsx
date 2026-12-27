import { agoWords, examWords, readHead, waitWords, type ReadPage } from '@bwm/domain/imaging';
import { router } from '@inertiajs/react';
import { ArrowLeft, Clock, FileCheck2, Image, Images, ScanEye, Siren } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart, LineChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/imaging';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

type Row = ReadPage['rows'][number];

function Waits({ r, busy, onRead }: { r: Row; busy: boolean; onRead: () => void }) {
    const free = r.reader === null || r.reader === 'me';
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${r.urgent ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-52 flex-1"><b className="block font-head text-xl break-words">{r.patient}, {r.age}</b><p className="font-semibold break-words">{examWords(r)}</p><p className="break-words">{r.why}</p>
                    <p className="mt-1.5 flex flex-wrap gap-2">{r.urgent && <Pill area="support" icon={Siren}>Urgent</Pill>}<Pill area={r.late ? 'store' : 'setup'} icon={Clock}>{waitWords(r.minutes)}</Pill>{r.older > 0 && <Pill area="centres" icon={Images}>{r.older} older</Pill>}{r.files > 0 && <Pill area="control" icon={Image}>{r.files} to look at</Pill>}</p></div>
                {free ? <Button className="min-h-14 max-sm:w-full" quiet={r.reader === 'me'} disabled={busy} aria-label={`Read ${r.patient}, ${examWords(r)}`} onClick={onRead}>{r.reader === 'me' ? 'Go on' : 'Read it'}</Button> : <p className="font-semibold">{r.reader} reads it now</p>}
            </div>
        </li>
    );
}

/** The day of a radiologist: what waits, urgent first, and what nobody has confirmed yet. */
export default function ImagingReading({ page: p, ...frame }: CentreFrame & { page: ReadPage }) {
    const [busy, setBusy] = useState(false);
    const [all, setAll] = useState(false);
    const head = readHead(p);
    const n = p.numbers;
    const post = (path: string) => router.post(path, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const next = p.rows.find((r) => r.reader === 'me') ?? p.rows.find((r) => r.reader === null);
    const rows = all ? p.rows : p.rows.slice(0, 10);
    const reports = [{ name: 'Reports', values: p.weeks.reports }];
    const hours = [{ name: 'Hours', values: p.weeks.hours }];
    return (
        <CentreShell at="imaging" title="Read pictures" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/imaging')}>Imaging</Button></div>
            <section data-area={p.unheard.length ? 'store' : undefined} className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.note}</p></div>
                {p.unheard[0] ? <Button className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/imaging/orders/${p.unheard[0]!.id}`)}>Open {p.unheard[0].patient}</Button> : next && <Button className="min-h-14 max-sm:w-full" disabled={busy} onClick={() => post(`/centre/imaging/orders/${next.id}/take`)}>{next.reader === 'me' ? 'Go on' : 'Read the next one'}</Button>}</section>
            <Tiles tiles={[{ area: 'control', icon: ScanEye, value: String(n.waiting), label: 'Wait' }, { area: 'support', icon: Siren, value: String(n.urgent), label: 'Urgent' }, { area: 'store', icon: Clock, value: String(n.late), label: 'Too long', note: `Over ${p.lateHours} hours, urgent over ${p.lateUrgentHours}` }, { area: 'money', icon: FileCheck2, value: n.middle === null ? '–' : waitWords(n.middle), label: 'Usual wait', note: '30 days' }]} />
            {p.unheard.length > 0 && <Card area="store" title="Nobody has confirmed it" note="It cannot wait. It stands with one doctor, by name" className="mt-4"><ul className="grid gap-2.5 lg:grid-cols-2">{p.unheard.map((r) => <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-2 border-bad bg-[#fff5f6] p-3.5"><div className="min-w-40 flex-1"><b className="font-head text-lg break-words">{r.patient}</b><p className="break-words">{examWords(r)}, signed {agoWords(r.since)}</p><p className="break-words">{r.holder ? <>With <b>{r.holder}</b></> : 'With nobody yet. Please call'}</p></div><Button quiet className={small} aria-label={`Open ${r.patient}, ${examWords(r)}, not confirmed`} onClick={() => router.visit(`/centre/imaging/orders/${r.id}`)}>Open</Button></li>)}</ul></Card>}
            {p.left > 0 && <div className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4"><p className="min-w-60 flex-1"><b>{p.left} {p.left === 1 ? 'picture is' : 'pictures are'} not on this list.</b> They were made in the last {p.bringDays} days, before reports were written here.</p><Button quiet disabled={busy} onClick={() => post('/centre/imaging/reading/bring')}>Put them on the list</Button></div>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <Card area="control" title="Wait for a report" note="Urgent first, then who waits longest">{rows.length ? <><ul className="grid gap-2.5">{rows.map((r) => <Waits key={r.id} r={r} busy={busy} onRead={() => post(`/centre/imaging/orders/${r.id}/take`)} />)}</ul>{rows.length < p.rows.length && <Button quiet className="mt-3 w-full" onClick={() => setAll(true)}>Show all {p.rows.length}</Button>}</> : <p>Nothing waits.</p>}</Card>
                <div className="grid min-w-0 gap-4">
                    <Card area="money" title="Signed by you" note="The newest ones">{p.last.length ? <ul className="grid gap-2">{p.last.map((r) => <li key={`${r.id}${r.version}`}><button type="button" aria-label={`Open the report about ${r.patient}, ${r.exam}, ${when(r.at)}`} onClick={() => router.visit(`/centre/imaging/orders/${r.id}`)} className="flex min-h-14 w-full flex-wrap items-center justify-between gap-2 rounded-2xl border-[1.5px] border-line p-3 text-left"><span className="min-w-0 break-words"><b>{r.patient}</b>, {r.exam}<span className="block text-mute">{when(r.at)}{r.version > 1 && `, version ${r.version}`}</span></span><Pill area={r.seen ? 'money' : 'day'}>{r.seen ? 'Read' : 'Not read yet'}</Pill></button></li>)}</ul> : <p>You have not signed a report yet.</p>}</Card>
                    {p.kinds.length > 0 && <Card title="What waits" note="By machine"><BarList rows={p.kinds} /></Card>}
                </div>
            </div>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Hours until the report" note="Half of them were faster. Last 8 weeks" first="Week from" labels={p.weeks.labels} series={hours}><LineChart label="Hours until the report" labels={p.weeks.labels} series={hours} /></ChartCard>
                <ChartCard title="Reports" note="First versions, last 8 weeks" first="Week from" labels={p.weeks.labels} series={reports}><ColumnChart label="Reports" labels={p.weeks.labels} series={reports} /></ChartCard>
            </div>
            <p className="mt-4 rounded-3xl bg-[#e8ecff] p-4">{p.viewer ? 'Pictures open in the licensed viewer. ' : 'No licensed viewer is connected. Read at the screen of your archive or of the machine, and write the report here. '}Pictures on our own pages are only to look at.</p>
        </CentreShell>
    );
}
