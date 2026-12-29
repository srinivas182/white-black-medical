import { medicineHead, medicineOrder, momentWords, waitWords, type MedicineBoard, type MedicineRow } from '@bwm/domain/stay-medicines';
import { router } from '@inertiajs/react';
import { CircleHelp, Eye, ListChecks, Scale, ShieldAlert, Timer, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { BedTabs, FreshLine } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

type Only = 'open' | 'asks' | 'lists' | 'all';
const fits: Record<Only, (r: MedicineRow) => boolean> = { open: (r) => r.open > 0, asks: (r) => r.asks > 0, lists: (r) => r.needs !== null, all: () => true };

function One({ r, doctor }: { r: MedicineRow; doctor: boolean }) {
    const alarm = r.allergy && r.open > 0;
    return (
        <li className={`grid content-start gap-3 rounded-2xl border-2 p-3.5 ${alarm ? 'border-bad bg-[#fff5f6]' : r.first && r.open > 0 ? 'border-k' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{r.name}<span className="block font-body text-base font-normal text-mute">{r.place ?? 'No bed'}</span></h3>{r.risk && <Pill area={r.first ? 'store' : 'setup'}>{r.risk.points} {r.risk.points === 1 ? 'point' : 'points'}{r.first && ', look first'}</Pill>}</div>
            {alarm && <p className="flex items-start gap-2 font-semibold text-bad"><ShieldAlert size={22} aria-hidden className="mt-0.5 shrink-0" />The same word stands in a medicine and in the allergies</p>}
            {r.risk && r.risk.why.length > 0 && <ul className="grid gap-1 rounded-2xl bg-k-tint p-3">{r.risk.why.map((w) => <li key={w.words} className="flex justify-between gap-3"><span className="min-w-0 break-words">{w.words}</span><b className="num">{w.points}</b></li>)}</ul>}
            <p>{r.medicines === 0 ? 'No medicines yet' : `${r.medicines} ${r.medicines === 1 ? 'medicine' : 'medicines'}`}. {r.open > 0 ? <b>{r.open} not looked at, for {waitWords(r.since ?? 0)}</b> : r.medicines > 0 && 'All looked at'}{r.asks > 0 && <span className="block">{r.asks} {r.asks === 1 ? 'question waits' : 'questions wait'} for a doctor{r.mine > 0 && <b>, {r.mine === r.asks ? 'for you' : `${r.mine} for you`}</b>}</span>}{r.needs && <span className="block">{momentWords[r.needs].title}</span>}</p>
            <Button quiet={!(doctor ? r.mine > 0 : r.open > 0)} className={`${small} justify-self-start max-sm:w-full`} aria-label={`Open the medicines of ${r.name}`} onClick={() => router.visit(`/centre/stays/${r.id}/medicines`)}>Open</Button>
        </li>
    );
}

/** Medicines of the wards: whom to look at first, and why. */
export default function WardMedicines({ board: b, ...frame }: CentreFrame & { board: MedicineBoard }) {
    const { stale } = useLive('board', b, 30);
    const open = b.rows.reduce((n, r) => n + r.open, 0);
    const asks = b.rows.reduce((n, r) => n + r.asks, 0);
    const lists = b.rows.filter((r) => r.needs).length;
    const [only, setOnly] = useState<Only>(b.can.order ? (b.rows.some((r) => r.mine) ? 'asks' : 'all') : b.can.check && open ? 'open' : 'all');
    const rows = medicineOrder(b.rows.filter(fits[only]));
    const head = medicineHead(b);
    const series = [{ name: 'Fine', values: b.chart.fine }, { name: 'Asked or proposed', values: b.chart.asked }];
    return (
        <CentreShell at="beds" title="Medicines of the wards" frame={frame}>
            <BedTabs at="medicines" can={{ ask: false, setup: false }} shift={!!frame.can.wardShift && frame.new.includes('ward-nurse')} round={!!frame.can.round && frame.new.includes('ward-round')} day={!!frame.can.patientDay && frame.new.includes('hospital-day')} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at.slice(11)} stale={stale} /></section>
            <Tiles tiles={[
                { area: 'day', icon: Eye, value: String(open), label: 'Not looked at' }, { area: 'control', icon: CircleHelp, value: String(asks), label: 'Wait for a doctor' },
                { area: 'support', icon: Scale, value: String(lists), label: 'Lists to compare' }, { area: 'money', icon: Timer, value: b.middle === null ? 'None' : waitWords(b.middle), label: 'Until somebody looks', note: 'Usual, 14 days' },
            ]} />
            <div className="mt-4"><Chips label="Whom do you want to see?" options={[['open', `Not looked at (${b.rows.filter(fits.open).length})`], ['asks', `Questions (${b.rows.filter(fits.asks).length})`], ['lists', `Lists (${lists})`], ['all', `Everybody (${b.rows.length})`]] as [Only, string][]} value={only} onPick={setOnly} /></div>
            <Card area="day" title="Patients" note={b.rule ? `Order: “${b.rule.name}”, signed by ${b.rule.signed}, ${day(b.rule.day)}` : 'Your hospital has signed no points. Whoever waits longest stands first'} className="mt-4">
                {rows.length === 0 ? <p>Nobody here. Good.</p> : <ol className="grid gap-3 lg:grid-cols-2 xl:grid-cols-3">{rows.map((r) => <One key={r.id} r={r} doctor={b.can.order} />)}</ol>}
                <p className="mt-3 text-mute">Points only help with the order. They say nothing about whether a medicine is right.{b.elsewhere > 0 && ` ${b.elsewhere} on other wards.`}</p>
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Looked at each day" note="The last 14 days, all wards" first="Day" labels={b.chart.labels} series={series}><ColumnChart label="Looked at each day" labels={b.chart.labels} series={series} /></ChartCard>
                <Card area="setup" title="Who is looked at first" note="Points that your hospital writes and signs. None comes from us">{b.drafts > 0 && b.can.sign && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>A list waits for a second signature.</b> Read it.</p>}<Button quiet icon={b.elsewhere ? UsersRound : ListChecks} className="max-sm:w-full" onClick={() => router.visit('/centre/beds/medicines/points')}>{b.rule || !b.can.risks ? 'Read the points' : 'Write the points'}</Button></Card>
            </div>
        </CentreShell>
    );
}
