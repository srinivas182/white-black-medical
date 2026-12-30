import { afterCheck, afterHead, afterOpen, afterOrder, reportState, type AfterBoard, type AfterRow } from '@bwm/domain/after-home';
import { router } from '@inertiajs/react';
import { ArrowLeft, FileCheck2, HeartPulse, Package, Pencil, PhoneCall } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

type Show = 'open' | 'all';

/** Whom to call today, what is not there yet, and which report nobody has read. */
export default function AfterHome({ board: b, ...frame }: CentreFrame & { board: AfterBoard }) {
    const [show, setShow] = useState<Show>('open');
    const head = afterHead(b.rows, b.rule !== null);
    const rows = afterOrder(b.rows).filter((r) => show === 'all' || afterOpen(r));
    const count = (is: (r: AfterRow) => boolean) => String(b.rows.filter(is).length);
    const series = [{ name: 'Answered', values: b.chart.reached }, { name: 'Not reached', values: b.chart.not }, { name: 'Still open', values: b.chart.open }];
    return (
        <CentreShell at="goingHome" title="Some days after" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/going-home')}>Going home</Button><Button quiet icon={Pencil} onClick={() => router.visit('/centre/after-home/rules')}>Days and questions</Button></div>
            <section data-area={head.state === 'bad' ? 'store' : head.state === 'look' ? 'day' : 'money'} className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></section>
            <Tiles tiles={[{ area: 'store', icon: HeartPulse, value: count((r) => r.check === 'look'), label: 'Answers that worry' }, { area: 'day', icon: PhoneCall, value: count((r) => ['call', 'lost'].includes(r.check)), label: 'To call', note: b.rule ? `${b.rule.days} ${b.rule.days === 1 ? 'day' : 'days'} after going home` : undefined }, { area: 'centres', icon: Package, value: String(b.rows.reduce((n, r) => n + r.things, 0)), label: 'Things not there yet' }, { area: 'control', icon: FileCheck2, value: count((r) => ['sent', 'late'].includes(r.report)), label: 'Reports not read', note: 'By the next doctor' }]} />
            <div className="mt-4"><Chips label="Show" options={[['open', 'Something is open'], ['all', 'Everybody']] as [Show, string][]} value={show} onPick={setShow} /></div>
            <Card title="Who went home" note="Whoever may need help stands first" className="mt-4"><List rows={rows} id={(r) => r.id} caption="Who went home" empty={show === 'open' ? 'Nothing is open.' : 'Nobody went home in the last weeks.'} columns={[
                { title: 'Patient', cell: (r) => <span className="break-words"><b className="font-head text-lg">{r.name}</b><span className="block text-mute">File {r.number}</span></span> },
                { title: 'Went home', cell: (r) => <span><b>{r.gone ? day(r.gone) : 'Still here'}</b>{r.due && r.check === 'soon' && <span className="block text-mute">Asked from {day(r.due)}</span>}</span> },
                { title: 'How is this person?', cell: (r) => { const s = afterCheck(r); return <Pill area={s.area}>{s.words}</Pill>; } },
                { title: 'Things and report', cell: (r) => { const s = reportState(r.report); return <span className="grid justify-items-start gap-1">{r.questions > 0 && <Pill area="store">The next doctor asks</Pill>}{r.report !== 'none' && <Pill area={s.area}>{s.words}</Pill>}{r.things > 0 && <span className={r.thingsLate > 0 ? 'font-semibold text-bad' : ''}>{r.things === 1 ? 'One thing' : `${r.things} things`} not there{r.thingsLate > 0 && ', late'}</span>}{r.report === 'none' && r.things === 0 && <span className="text-mute">Nothing</span>}</span>; } },
                { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open: ${r.name}`} onClick={() => router.visit(`/centre/after-home/${r.id}`)}>Open</Button> }]} /></Card>
            <ChartCard title="Who was asked in 14 days" note="By the day on which it was due. It says nothing about how people are" className="mt-4" first="Day" labels={b.chart.labels} series={series}><ColumnChart label="People for each day" labels={b.chart.labels} series={series} /></ChartCard>
            <p className="mt-4 text-mute">This page has no alarm. Somebody has to look at it, also in the evening and at the weekend.</p>
        </CentreShell>
    );
}
