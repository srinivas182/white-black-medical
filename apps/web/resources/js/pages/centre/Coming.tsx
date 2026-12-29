import { comingLook, daysWords, type ComingBoard } from '@bwm/domain/stay-ahead';
import { router } from '@inertiajs/react';
import { CalendarCheck, CalendarDays, CircleAlert, FileText, Plus, UserRoundCheck } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

type Show = 'all' | 'week' | 'open' | 'no';

/** Who comes, who is ready, and what is missing. */
export default function Coming({ board: b, ...frame }: CentreFrame & { board: ComingBoard }) {
    const [show, setShow] = useState<Show>('all');
    const today = b.rows.filter((r) => r.days === 0);
    const soon = b.rows.filter((r) => r.days <= 3 && !r.ready);
    const no = b.rows.filter((r) => r.no > 0);
    const rows = b.rows.filter((r) => (show === 'all' ? true : show === 'week' ? r.days < 7 : show === 'open' ? !r.ready : r.no > 0));
    const series = [{ name: 'Ready', values: b.chart.ready }, { name: 'Something is open', values: b.chart.open }];
    return (
        <CentreShell at="beds" title="Who comes" frame={frame}>
            <BedTabs at="coming" ahead can={{ ask: false, setup: b.can.papers }} admits={frame.new.includes('admissions')} prices={b.can.cost && frame.new.includes('stay-prices')} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{soon.length ? `${soon.length} ${soon.length === 1 ? 'person comes' : 'people come'} soon and ${soon.length === 1 ? 'is' : 'are'} not ready` : today.length ? `${today.length} ${today.length === 1 ? 'person comes' : 'people come'} today` : b.rows.length ? 'Everybody who comes soon is ready' : 'Nobody is planned'}</h2><p className="mt-1 text-lg">{soon.length ? 'Call them, or finish it together when they arrive.' : 'Patients prepare at home, so that nobody waits at the desk.'}</p></div>
                {b.can.plan && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/beds/coming/new')}>Plan a stay</Button>}
            </section>
            {b.can.papers && b.papers + b.things === 0 && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>You have no papers and no list yet.</b> Patients can only fill in the form. <button type="button" className="min-h-11 font-semibold underline" onClick={() => router.visit('/centre/beds/papers')}>Write them now</button></p>}
            <Tiles tiles={[
                { area: 'day', icon: CalendarCheck, value: String(today.length), label: 'Come today' }, { area: 'centres', icon: CalendarDays, value: String(b.rows.filter((r) => r.days < 7).length), label: 'In 7 days' },
                { area: 'money', icon: UserRoundCheck, value: `${b.rows.filter((r) => r.ready).length} of ${b.rows.length}`, label: 'Are ready' }, { area: 'support', icon: CircleAlert, value: String(no.length), label: 'Said no to a paper' },
            ]} />
            <div className="mt-4"><Chips label="Show" options={[['all', 'All'], ['week', 'Next 7 days'], ['open', 'Not ready'], ['no', 'Said no']] as [Show, string][]} value={show} onPick={setShow} /></div>
            <Card title="Who comes" className="mt-4">
                <List rows={rows} id={(r) => r.id} caption="Who comes" empty="Nobody here." columns={[
                    { title: 'Patient', cell: (r) => <span className="break-words"><b className="font-head text-lg">{r.name}</b><span className="block text-mute">File {r.number}{r.ward && `, ${r.ward}`}</span></span> },
                    { title: 'Day', cell: (r) => <span><b>{daysWords(r.days)}</b><span className="block text-mute">{day(r.day)}{r.time && `, ${r.time}`}</span></span> },
                    { title: 'At home', cell: (r) => { const s = comingLook(r); return <span className="grid justify-items-start gap-1"><Pill area={s.area}>{s.words}</Pill>{!r.inApp && <span className="text-mute">Not in the app</span>}{!r.cost && <span className="text-mute">No cost written</span>}</span>; } },
                    { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open: ${r.name}`} onClick={() => router.visit(`/centre/coming/${r.id}`)}>Open</Button> },
                ]} />
                {b.elsewhere > 0 && <p className="mt-3 text-mute">{b.elsewhere} more {b.elsewhere === 1 ? 'person is' : 'people are'} on other wards. You see the ward where you are planned now.</p>}
            </Card>
            {b.rows.length > 0 && <ChartCard title="The next 14 days" note="People for each day" className="mt-4" first="Day" labels={b.chart.labels} series={series}><ColumnChart label="People for each day" labels={b.chart.labels} series={series} /></ChartCard>}
            {b.can.papers && <Button quiet icon={FileText} className="mt-4 max-sm:w-full" onClick={() => router.visit('/centre/beds/papers')}>Our papers and what to bring</Button>}
        </CentreShell>
    );
}
