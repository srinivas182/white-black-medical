import { sleepHead, sleepLook, type SleepBoard, type SleepRow } from '@bwm/domain/sleep';
import { theatreSides } from '@bwm/domain/theatre';
import { router } from '@inertiajs/react';
import { Activity, ArrowLeft, BedDouble, ClipboardList, FileText, Moon, Siren, TriangleAlert } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

const Look = ({ r }: { r: SleepRow }) => { const l = sleepLook(r); return <Pill area={l.area}>{l.words}</Pill>; };

/** Whoever wakes up comes first. */
export default function Sleep({ board: b, ...frame }: CentreFrame & { board: SleepBoard }) {
    const { stale } = useLive('board', b, 20);
    const head = sleepHead(b);
    const wakes = b.rows.filter((r) => r.phase === 'recovery').sort((x, y) => (x.due ?? '').localeCompare(y.due ?? ''));
    const rest = b.rows.filter((r) => r.phase !== 'recovery').sort((x, y) => Number(y.unlooked) - Number(x.unlooked));
    const open = (r: SleepRow) => router.visit(`/centre/sleep/${r.id}`);
    const series = [{ name: 'With the score', values: b.chart.with }, { name: 'Without', values: b.chart.without }];
    const count = (f: (r: SleepRow) => boolean) => String(b.rows.filter(f).length);
    return (
        <CentreShell at="theatre" title="Sleep and recovery" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/theatre')}>Theatre</Button><Button quiet icon={FileText} onClick={() => router.visit('/centre/sleep/rules')}>Questions and score</Button></div>
            {stale && <p role="alert" className="mb-3 font-semibold text-bad">Nothing new comes in. Look at your internet, and at the beds.</p>}
            <section data-area={head.area} className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></section>
            {(!b.hasLook || !b.hasWake) && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>{!b.hasLook && !b.hasWake ? 'Your hospital has signed no questions and no score yet.' : b.hasWake ? 'Your hospital has signed no questions yet.' : 'Your hospital has signed no recovery score yet.'}</b> Until then use your paper. Nothing comes from us.</p>}
            <Tiles tiles={[{ area: 'day', icon: ClipboardList, value: count((r) => r.phase === 'look'), label: 'To look at' }, { area: 'control', icon: Moon, value: count((r) => r.phase === 'asleep' || r.phase === 'end'), label: 'Asleep' }, { area: 'support', icon: BedDouble, value: String(wakes.length), label: 'In recovery', note: b.middle === null ? undefined : `${b.middle} min is the middle` }, { area: 'store', icon: TriangleAlert, value: count((r) => r.unlooked), label: 'Left without the score', note: 'A doctor has to look' }]} />
            <h2 className="mt-6 mb-3 text-2xl">In recovery</h2>
            {wakes.length === 0 ? <p>Nobody now.</p> : <ul className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">{wakes.map((r) => (
                <li key={r.id} data-testid="waking" className={`grid content-start gap-2 rounded-3xl border-2 p-4 ${r.late ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
                    <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-32 flex-1 text-xl break-words">{r.name}</h3><Look r={r} /></div>
                    <p className="break-words">{r.what}, {theatreSides[r.side].toLowerCase()}. Here since {r.since?.slice(11)}</p>
                    <p>{r.score ? <><b className="num text-2xl">{r.score.total}</b> points at {r.score.at.slice(11)}, {r.score.enough ? 'enough' : 'not enough'}</> : 'No score yet'}</p>
                    {r.due && <p className={r.late ? 'font-semibold text-bad' : ''}>{r.late ? `Due since ${r.due.slice(11)}` : `Next score at ${r.due.slice(11)}`}</p>}
                    <Button quiet={!r.late} className="mt-1 max-sm:w-full" aria-label={`Open recovery: ${r.name}`} onClick={() => open(r)}>{r.late ? 'Take the score' : 'Open'}</Button>
                </li>))}</ul>}
            <Card title="Everybody else" className="mt-6"><List rows={rest} id={(r) => r.id} caption="Everybody else" empty="Nobody." columns={[
                { title: 'Patient', cell: (r) => <span className="break-words"><b className="font-head text-lg">{r.name}</b>{r.urgent && <span className="ml-2 inline-block"><Pill area="store" icon={Siren}>Emergency</Pill></span>}<span className="block text-mute">{r.number === null ? 'No file yet' : `File ${r.number}`}, {r.surgeon}</span></span> },
                { title: 'Operation', cell: (r) => <span className="break-words">{r.what}<b className="block">{theatreSides[r.side]}</b></span> },
                { title: 'Begins', cell: (r) => <b>{r.at ? (r.day === b.today ? r.at.slice(11) : `${day(r.day)}, ${r.at.slice(11)}`) : r.day === b.today ? 'Today' : day(r.day)}</b> },
                { title: 'Now', cell: (r) => <Look r={r} /> },
                { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open sleep: ${r.name}`} onClick={() => open(r)}>Open</Button> }]} /></Card>
            <ChartCard title="Who left recovery" note="14 days. Without the score somebody has written why" className="mt-4" labels={b.chart.labels} series={series}><ColumnChart label="Who left recovery, by day" labels={b.chart.labels} series={series} /></ChartCard>
            <p className="mt-4 flex items-start gap-2 text-mute"><Activity size={20} aria-hidden className="mt-0.5 shrink-0" />This page has no alarm. The monitor beside the patient and your eyes count.</p>
        </CentreShell>
    );
}
