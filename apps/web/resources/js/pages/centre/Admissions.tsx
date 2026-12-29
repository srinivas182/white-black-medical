import { admissionLooks, type AdmissionBoard, type AdmissionRow } from '@bwm/domain/admissions';
import { router, useForm } from '@inertiajs/react';
import { BadgeCheck, HandCoins, PackageOpen, ScanLine, ShieldQuestion } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Show = 'open' | 'here' | 'comes' | 'gone';

/** A scanner types the code and presses enter. */
function Scan() {
    const form = useForm({ code: '' });
    return (
        <form noValidate className="grid min-w-64 flex-1 gap-2.5 rounded-2xl bg-white p-3.5 sm:grid-cols-[1fr_auto] sm:items-end lg:max-w-md" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/bands', { onError: () => form.reset() }); }}>
            <Field label="Scan a band" unit="or type its numbers" htmlFor="band-code" error={form.errors.code}><input id="band-code" inputMode="numeric" autoComplete="off" maxLength={40} value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field>
            <Button type="submit" icon={ScanLine} disabled={form.processing}>Find</Button>
        </form>
    );
}

/** Who is taken in, and what is missing. */
export default function Admissions({ board: b, ...frame }: CentreFrame & { board: AdmissionBoard }) {
    const [show, setShow] = useState<Show>('open');
    const here = b.rows.filter((r) => r.state === 'here');
    const noBand = here.filter((r) => r.band !== 'yes');
    const gone = b.rows.filter((r) => r.state === 'gone');
    const asks = b.rows.filter((r) => r.state !== 'gone' && (r.permission?.late || r.permission?.state === 'asked' || (r.aid && !r.permission)));
    const rows = b.rows.filter((r) => (show === 'open' ? admissionLooks(r).length > 0 : r.state === show));
    const series = [{ name: 'With a band', values: b.chart.with }, { name: 'Without', values: b.chart.without }];
    const go = (r: AdmissionRow) => router.post('/centre/beds/admissions', { [r.kind]: r.id });
    return (
        <CentreShell at="beds" title="Taking people in" frame={frame}>
            <BedTabs at="admissions" can={{ ask: false, setup: b.can.setup }} ahead={frame.new.includes('stay-ahead')} admits cases={b.can.permission && frame.new.includes('stay-cases')} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{noBand.length ? `${noBand.length} ${noBand.length === 1 ? 'person has' : 'people have'} no sure band` : here.length ? 'Everybody here wears a band' : 'Nobody is here'}</h2><p className="mt-1 text-lg">{noBand.length ? 'Look who they are first. Then everything else is written for the right person.' : 'Money and papers never stop care. They only have to be known.'}</p></div>
                <Scan />
            </section>
            <Tiles tiles={[
                { area: 'support', icon: BadgeCheck, value: `${here.length - noBand.length} of ${here.length}`, label: 'Wear a sure band' }, { area: 'day', icon: ShieldQuestion, value: String(asks.length), label: 'Medical aid: to ask' },
                { area: 'money', icon: HandCoins, value: String(b.rows.filter((r) => r.state !== 'gone' && r.asked > r.held).length), label: 'Deposit is open' }, { area: 'store', icon: PackageOpen, value: String(gone.length), label: 'Have gone, but we hold something' },
            ]} />
            <div className="mt-4"><Chips label="Show" options={[['open', 'Something is open'], ['here', 'Here'], ['comes', 'Next 7 days'], ['gone', 'Have gone']] as [Show, string][]} value={show} onPick={setShow} /></div>
            <Card title="People" className="mt-4">
                <List rows={rows} id={(r) => `${r.kind}${r.id}`} caption="People" empty={show === 'open' ? 'Nothing is open. Well done.' : 'Nobody.'} columns={[
                    { title: 'Patient', cell: (r) => <span className="break-words"><b className="font-head text-lg">{r.name}</b><span className="block text-mute">File {r.number}</span></span> },
                    { title: 'Where', cell: (r) => <span><b>{r.state === 'comes' ? `Comes ${day(r.day.slice(0, 10))}` : r.state === 'gone' ? 'Has gone' : r.place ?? 'Waits for a bed'}</b><span className="block text-mute">{r.state === 'comes' ? r.day.slice(11) : `Since ${day(r.day.slice(0, 10))}`}</span></span> },
                    { title: 'To do', cell: (r) => { const l = admissionLooks(r); return <span className="flex flex-wrap gap-1.5 max-sm:justify-end">{l.length ? l.map((x) => <Pill key={x.words} area={x.area}>{x.words}</Pill>) : <Pill area="money">All done</Pill>}</span>; } },
                    { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open: ${r.name}`} onClick={() => go(r)}>Open</Button> },
                ]} />
                {b.elsewhere > 0 && <p className="mt-3 text-mute">{b.elsewhere} more {b.elsewhere === 1 ? 'person is' : 'people are'} on other wards. You see the ward where you are planned now.</p>}
            </Card>
            <ChartCard title="Who came in, with and without a band" note="The last 14 days" className="mt-4" first="Day" labels={b.chart.labels} series={series}><ColumnChart label="People for each day" labels={b.chart.labels} series={series} /></ChartCard>
        </CentreShell>
    );
}
