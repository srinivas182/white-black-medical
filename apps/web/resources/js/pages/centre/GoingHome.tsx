import { homeHead, homeLook, homeOrder, type HomeBoard } from '@bwm/domain/going-home';
import { router } from '@inertiajs/react';
import { DoorOpen, FileText, HeartPulse, MessageCircleQuestion, PhoneCall, UserRoundCheck } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

type Show = 'all' | 'open' | 'gone';

/** Who goes home, what is still open, and who asks from home. */
export default function GoingHome({ board: b, ...frame }: CentreFrame & { board: HomeBoard }) {
    const [show, setShow] = useState<Show>('all');
    const head = homeHead(b.rows);
    const ready = (r: HomeBoard['rows'][number]) => homeLook(r).words === 'Ready';
    const rows = homeOrder(b.rows).filter((r) => (show === 'all' ? true : show === 'gone' ? !r.inside : r.asks > 0 || !ready(r)));
    const here = b.rows.filter((r) => r.inside);
    const series = [{ name: 'Said back', values: b.chart.back }, { name: 'Page only', values: b.chart.paper }, { name: 'Without', values: b.chart.without }];
    return (
        <CentreShell at="goingHome" title="Going home" frame={frame}>
            <section data-area={head.state === 'bad' ? 'store' : head.state === 'look' ? 'day' : 'money'} className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></section>
            {b.sheets === 0 && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>No sheet is signed yet.</b> A page can be written without one. With a sheet it is quicker, and every ward says the same. Your hospital writes every word, nothing comes from us.</p>}
            <Tiles tiles={[{ area: 'centres', icon: DoorOpen, value: String(here.filter((r) => r.may).length), label: 'May go now' }, { area: 'money', icon: UserRoundCheck, value: `${here.filter(ready).length} of ${here.length}`, label: 'Are ready', note: 'Signed, said back, given' }, { area: 'store', icon: MessageCircleQuestion, value: String(b.rows.reduce((n, r) => n + r.asks, 0)), label: 'Questions from home' }, { area: 'day', icon: PhoneCall, value: String(b.rows.filter((r) => r.gone && !r.signed).length), label: 'Went without a page', note: 'In 14 days' }]} />
            <div className="mt-4"><Chips label="Show" options={[['all', 'All'], ['open', 'Something is open'], ['gone', 'Went home']] as [Show, string][]} value={show} onPick={setShow} /></div>
            <Card title="Who goes home" note="Questions first, then who may go" className="mt-4"><List rows={rows} id={(r) => r.id} caption="Who goes home" empty="Nobody here." columns={[
                { title: 'Patient', cell: (r) => <span className="break-words"><b className="font-head text-lg">{r.name}</b><span className="block text-mute">File {r.number}{r.place && `, ${r.place}`}</span></span> },
                { title: 'When', cell: (r) => <b>{r.gone ? `Went ${day(r.gone)}` : r.may ? 'May go now' : r.likely ? `Most likely ${day(r.likely)}` : 'Not known'}</b> },
                { title: 'Next step', cell: (r) => { const s = homeLook(r); return <span className="grid justify-items-start gap-1"><Pill area={s.area}>{s.words}</Pill>{!r.medicines && <span className="text-mute">No medicine list yet</span>}{!r.inApp && <span className="text-mute">Not in the app, print it</span>}</span>; } },
                { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open: ${r.name}`} onClick={() => router.visit(`/centre/going-home/${r.id}`)}>Open</Button> }]} /></Card>
            <ChartCard title="Who went home in 14 days" note="People for each day. Look at it with the team, it says nothing about one nurse" className="mt-4" first="Day" labels={b.chart.labels} series={series}><ColumnChart label="People for each day" labels={b.chart.labels} series={series} /></ChartCard>
            {frame.new.includes('after-home') && <Button quiet icon={HeartPulse} className="mt-4 mr-2.5 max-sm:w-full" onClick={() => router.visit('/centre/after-home')}>Some days after going home</Button>}
            <Button quiet icon={FileText} className="mt-4 max-sm:w-full" onClick={() => router.visit('/centre/going-home/sheets')}>Sheets of the hospital, and the languages</Button>
        </CentreShell>
    );
}
