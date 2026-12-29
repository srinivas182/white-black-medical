import { cupboardHead, levelWords, type CupboardBoard, type CupboardRow } from '@bwm/domain/ward-stock';
import { router, useForm } from '@inertiajs/react';
import { Archive, ClipboardCheck, PackageMinus, Plus, Receipt, Signature, TriangleAlert, Truck } from 'lucide-react';
import { useState } from 'react';
import { BedTabs, FreshLine } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { LockPill, SecondCard, TripCard } from '@/kit/cupboards';
import type { CentreFrame } from '@/kit/page';
import { when } from '@/kit/shelf';
import { Chips, small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

function One({ c }: { c: CupboardRow }) {
    return (
        <li className={`grid content-start gap-3 rounded-2xl border-2 p-3.5 ${c.bad > 0 ? 'border-bad bg-[#fff5f6]' : c.low.length > 0 ? 'border-k' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{c.name}<span className="block font-body text-base font-normal text-mute">{c.ward}</span></h3>{c.locked && <LockPill />}</div>
            {c.bad > 0 && <p className="flex items-start gap-2 font-semibold text-bad"><TriangleAlert size={22} aria-hidden className="mt-0.5 shrink-0" />{c.bad} {c.bad === 1 ? 'batch has' : 'batches have'} ended or was pulled back. Send it to the shelf</p>}
            {c.low.length > 0 ? <ul className="grid gap-2 rounded-2xl bg-k-tint p-3">{c.low.slice(0, 4).map((t) => <li key={t.id} className="flex justify-between gap-3"><span className="min-w-0 break-words">{t.name}<span className="block text-mute">{levelWords(t)}</span></span><b className="num shrink-0">{t.left} left</b></li>)}{c.low.length > 4 && <li>and {c.low.length - 4} more</li>}</ul> : <p>{c.things === 0 ? 'Empty, and nothing written yet' : 'Enough of everything'}</p>}
            {(c.soon > 0 || c.coming > 0) && <p className="flex flex-wrap gap-1.5">{c.soon > 0 && <Pill area="day">{c.soon} {c.soon === 1 ? 'batch ends' : 'batches end'} soon</Pill>}{c.coming > 0 && <Pill area="support">{c.coming} on the way</Pill>}</p>}
            <p className="text-mute">{c.counted ? `Counted ${when(c.counted.at)}, ${c.counted.by}${c.counted.differences ? `, ${c.counted.differences} did not fit` : ''}` : 'Never counted'}</p>
            <Button quiet={c.low.length === 0 && c.bad === 0} className={`${small} justify-self-start max-sm:w-full`} aria-label={`Open ${c.name}`} onClick={() => router.visit(`/centre/beds/cupboards/${c.id}`)}>Open</Button>
        </li>
    );
}

function NewCupboard({ wards, onBack }: { wards: CupboardBoard['wards']; onBack: () => void }) {
    const form = useForm<{ ward: string; name: string; locked: boolean | null }>({ ward: '', name: '', locked: null });
    return (
        <Card area="setup" title="New cupboard" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/cupboards', { preserveScroll: true }); }}>
                <Chips label="Which ward?" options={wards.map((w) => [w.id, w.name])} value={form.data.ward} onPick={(v) => { form.setData('ward', v); form.clearErrors('ward'); }} error={form.errors.ward} />
                <Field label="Name" unit="with the ward in it" htmlFor="cup-name" error={form.errors.name}><input id="cup-name" autoComplete="off" maxLength={60} value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
                <fieldset><legend className="mb-1.5 font-semibold">What kind is it?</legend><div className="grid gap-2.5 sm:grid-cols-2"><Choice on={form.data.locked === false} title="Open cupboard" note="Things for care, and medicines that need no lock" onPick={() => { form.setData('locked', false); form.clearErrors('locked'); }} /><Choice on={form.data.locked === true} title="Locked cupboard" note="Each line needs a second name. Your pharmacist says what belongs in it" onPick={() => { form.setData('locked', true); form.clearErrors('locked'); }} /></div>{form.errors.locked && <p role="alert" className="mt-1.5 font-semibold text-bad">{form.errors.locked}</p>}</fieldset>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button type="submit" disabled={form.processing}>Open the cupboard</Button></div>
            </form>
        </Card>
    );
}

/** Cupboards of the wards: what runs low, what is on the way, and what needs a second name. */
export default function Cupboards({ board: b, ...frame }: CentreFrame & { board: CupboardBoard }) {
    const { stale } = useLive('board', b, 30);
    const [makes, setMakes] = useState(false);
    const [ward, setWard] = useState('all');
    const head = cupboardHead(b);
    const sum = (f: (c: CupboardRow) => number) => b.cupboards.reduce((n, c) => n + f(c), 0);
    const rows = b.cupboards.filter((c) => ward === 'all' || c.ward === ward).sort((x, y) => Number(y.bad > 0) - Number(x.bad > 0) || y.low.length - x.low.length);
    const wards = [...new Set(b.cupboards.map((c) => c.ward))];
    const series = [{ name: 'Taken for patients', values: b.chart.taken }, { name: 'Thrown away', values: b.chart.thrown }];
    const jobs = b.receive.length + b.missing.length + b.seconds.length;
    return (
        <CentreShell at="beds" title="Cupboards of the wards" frame={frame}>
            <BedTabs at="cupboards" can={{ ask: false, setup: false }} shift={!!frame.can.wardShift && frame.new.includes('ward-nurse')} round={!!frame.can.round && frame.new.includes('ward-round')} medicines={!!frame.can.stayMedicines && frame.new.includes('stay-medicines')} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at.slice(11)} stale={stale} /></div>
                {b.can.setup && !makes && <Button icon={Plus} quiet={b.cupboards.length > 0} className="max-sm:w-full" onClick={() => setMakes(true)}>New cupboard</Button>}</section>
            {makes && <NewCupboard wards={b.wards} onBack={() => setMakes(false)} />}
            <Tiles tiles={[
                { area: 'day', icon: PackageMinus, value: String(sum((c) => c.low.length)), label: 'Run low' }, { area: 'store', icon: TriangleAlert, value: String(sum((c) => c.bad + c.soon)), label: 'End soon or go back' },
                { area: 'support', icon: Truck, value: String(b.receive.length + b.away.length), label: 'On the way' }, { area: 'control', icon: Signature, value: String(b.seconds.length), label: 'Wait for your name' },
            ]} />
            {b.can.prices && b.charges > 0 && <div className="mt-4 flex flex-wrap items-center gap-3 rounded-2xl bg-[#fff1cf] p-4"><p className="min-w-56 flex-1"><b>{b.charges} {b.charges === 1 ? 'thing was' : 'things were'} used, and nobody has said what {b.charges === 1 ? 'it costs' : 'they cost'}.</b></p><Button icon={Receipt} className="max-sm:w-full" onClick={() => router.visit('/centre/beds/cupboards/prices')}>What is charged</Button></div>}
            {jobs > 0 && <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {b.missing.length > 0 && <Card area="store" title="Did not arrive" note="Somebody has to look for it"><ul className="grid gap-3">{b.missing.map((t) => <TripCard key={t.id} t={t} may="settle" />)}</ul></Card>}
                {b.receive.length > 0 && <Card area="support" title="To receive" note="Count it, then type the number"><ul className="grid gap-3">{b.receive.map((t) => <TripCard key={t.id} t={t} may="receive" />)}</ul></Card>}
                {b.seconds.length > 0 && <Card area="control" title="Second name" note="Look into the cupboard before you tap"><ul className="grid gap-3">{b.seconds.map((m) => <SecondCard key={m.id} m={m} />)}</ul></Card>}
            </div>}
            <Card area="centres" title="Cupboards" className="mt-4">
                {wards.length > 1 && <div className="mb-3"><Chips label="Which ward?" options={[['all', 'All'], ...wards.map((w) => [w, w] as [string, string])]} value={ward} onPick={setWard} /></div>}
                {rows.length === 0 ? <p>No cupboard yet.{b.can.setup ? '' : ' Whoever runs the ward or the pharmacy opens the first one.'}</p> : <ol className="grid gap-3 lg:grid-cols-2 xl:grid-cols-3">{rows.map((c) => <One key={c.id} c={c} />)}</ol>}
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Taken and thrown away" note="Lines in the last 14 days" first="Day" labels={b.chart.labels} series={series}><ColumnChart label="Taken and thrown away" labels={b.chart.labels} series={series} /></ChartCard>
                {b.away.length > 0 && <Card area="support" title="Waits for others" note="Sent, and not received yet"><ul className="grid gap-3">{b.away.map((t) => <TripCard key={t.id} t={t} may={null} />)}</ul></Card>}
                {b.can.prices && b.charges === 0 && <Card area="money" title="What is charged" note="Your own prices. Nothing is billed by itself"><Button quiet icon={Receipt} className="max-sm:w-full" onClick={() => router.visit('/centre/beds/cupboards/prices')}>Look at the prices</Button></Card>}
                {b.can.use && b.cupboards.length > 0 && <Card area="money" title="How it works"><ol className="grid gap-2"><li className="flex gap-2"><Archive size={22} aria-hidden className="mt-0.5 shrink-0" />Open the cupboard, choose the patient, tap what you take.</li><li className="flex gap-2"><ClipboardCheck size={22} aria-hidden className="mt-0.5 shrink-0" />Count it when your hospital says so. We do not show the number before.</li></ol></Card>}
            </div>
        </CentreShell>
    );
}
