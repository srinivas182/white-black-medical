import { against, chanceWords, differs, gaps, hospitalHead, hospitalPeriods, known, long, nightWords, type HospitalPage, type HospitalWard, type TogetherMonth, type Wait } from '@bwm/domain/hospital-reports';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BedDouble, Clock, Download, DoorOpen, EyeOff, Printer, Scale, ShieldCheck, Target } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart, LineChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

interface Props extends CentreFrame { report: HospitalPage; together: { yes: boolean; since: string | null; may: boolean; others: TogetherMonth | null }; mayGoal: boolean }

const Number = ({ label, value, note }: { label: string; value: string | null; note?: string }) => <div><dt className="text-mute">{label}</dt><dd><b className="num text-xl">{value ?? 'No number'}</b>{note && <span className="block">{note}</span>}</dd></div>;
const waits = (label: string, w: Wait | null, before: Wait | null) => <Number label={label} value={w && long(w.middle)} note={w ? `9 of 10 within ${long(w.nine)}. ${against(w.middle, before?.middle ?? null, long)}` : undefined} />;

/** What is different comes before the numbers. */
function Ward({ w, r }: { w: HospitalWard; r: HospitalPage }) {
    const n = w.now;
    const other = differs(n, r.all);
    return (
        <li data-testid="ward" className="grid content-start gap-3 rounded-3xl border-[1.5px] border-line p-4">
            <h3 className="text-xl break-words">{w.name}{w.kind && <span className="block font-sans text-base font-normal text-mute">{w.kind}</span>}</h3>
            {n.few ? <p className="flex items-start gap-2 rounded-2xl bg-[#f4f6fb] p-3"><EyeOff size={20} aria-hidden className="mt-0.5 shrink-0" />{n.beds === null ? 'Nothing to show for these days.' : 'No details, so that nobody can be found.'}</p>
                : other.length > 0 ? <div className="rounded-2xl bg-[#e8ecff] p-3"><b>What is different here</b><ul className="grid list-disc gap-1 pl-5">{other.map((x) => <li key={x}>{x}</li>)}</ul></div> : <p className="rounded-2xl bg-[#f4f6fb] p-3">The people here are much like in the whole hospital.</p>}
            <dl className="grid gap-3 min-[420px]:grid-cols-2">
                <Number label="Beds in use" value={n.beds === null ? null : `${n.beds}%`} note={n.beds === null ? undefined : n.counted < r.nights ? `${n.counted} of ${r.nights} nights counted` : against(n.beds, w.before.beds, (x) => `${x}%`)} />
                {!n.few && <>{waits('Wait for a bed', n.bed, w.before.bed)}{waits('From "may go" to gone', n.going, w.before.going)}
                    <Number label="Stay" value={n.stay === null ? null : nightWords(n.stay)} note={`${n.people} patients`} />
                    {r.writes && <Number label="Infections that began here" value={n.infections === null ? 'A few' : String(n.infections)} note={n.rate === null ? `Fewer than ${r.safe}` : `${n.rate} for 1000 nights`} />}</>}
            </dl>
            {r.writes && n.chance && <p><Pill area={chanceWords[n.chance].area}>Infections</Pill> {chanceWords[n.chance].words}</p>}
        </li>
    );
}

function Goal({ kind, label, now }: { kind: 'bed' | 'going'; label: string; now: number | null }) {
    const form = useForm({ kind, minutes: now === null ? '' : String(now) });
    return (
        <form noValidate className="flex flex-wrap items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/hospital-report/goal', { preserveScroll: true }); }}>
            <div className="min-w-48 flex-1"><Field label={label} unit="minutes" htmlFor={`goal-${kind}`} error={form.errors.minutes}><input id={`goal-${kind}`} inputMode="numeric" maxLength={5} value={form.data.minutes} onChange={(e) => { form.setData('minutes', e.target.value.replace(/\D/g, '')); form.clearErrors(); }} /></Field></div>
            <Button type="submit" quiet disabled={form.processing} aria-label={`Save the goal: ${label}`}>Save</Button>
        </form>
    );
}

/** Beds, waits and infections. No name, no list from best to worst, and every gap is said. */
export default function HospitalReport({ report: r, together: t, mayGoal, ...frame }: Props) {
    const head = hospitalHead(r);
    const missing = gaps(r);
    const go = (period: string) => router.get('/centre/hospital-report', { period }, { preserveScroll: true, preserveState: true });
    const [beds, bed, going, infections] = [known(r.months, 'beds'), known(r.months, 'bed'), known(r.months, 'going'), known(r.months, 'infections')];
    const left = (x: { missing: string[] }) => (x.missing.length === 0 ? '12 months' : `Without ${x.missing.length === 1 ? x.missing[0] : `${x.missing.length} months`}: no number`);
    const o = t.others;
    return (
        <CentreShell at="reports" title="Beds, waits and infections" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/reports')}>Reports</Button><Button quiet icon={Printer} onClick={() => window.print()}>Print</Button><a href={`/centre/hospital-report/file?period=${r.period}`} className="inline-flex min-h-12 items-center gap-2 rounded-2xl border-[1.5px] border-line px-4 font-head font-bold"><Download size={20} aria-hidden />File</a></div>
            <div className="mb-4 print:hidden"><Chips label="Which days?" options={hospitalPeriods} value={r.period} onPick={go} /></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><p className="mt-1">{day(r.from)} to {day(r.to)}, next to {day(r.beforeFrom)} to {day(r.beforeTo)}.</p></section>
            <Tiles tiles={[
                { area: 'centres', icon: BedDouble, value: r.all.beds === null ? 'No number' : `${r.all.beds}%`, label: 'Beds in use', note: r.all.beds === null ? 'Not counted yet' : against(r.all.beds, r.before.beds, (x) => `${x}%`) },
                { area: 'day', icon: Clock, value: r.all.bed ? long(r.all.bed.middle) : 'No number', label: 'Wait for a bed', note: r.all.bed ? `9 of 10 within ${long(r.all.bed.nine)}` : undefined },
                { area: 'support', icon: DoorOpen, value: r.all.going ? long(r.all.going.middle) : 'No number', label: 'From "may go" to gone', note: r.all.going ? `9 of 10 within ${long(r.all.going.nine)}` : undefined },
                { area: 'store', icon: ShieldCheck, value: !r.writes || r.all.few ? 'No number' : r.all.infections === null ? 'A few' : String(r.all.infections), label: 'Infections that began here', note: r.all.rate === null ? undefined : `${r.all.rate} for 1000 nights` },
            ]} />
            <Card area="day" title="What this report does not know" className="mt-4">{missing.length === 0 ? <p>We found no gap in these days. What nobody wrote down, a program cannot see.</p> : <ul className="grid list-disc gap-1.5 pl-5">{missing.map((x) => <li key={x}>{x}</li>)}</ul>}</Card>
            <h2 className="mt-6 mb-1 flex items-center gap-2 text-2xl"><Scale size={26} aria-hidden />Ward by ward</h2>
            <p className="mb-3">By name, not from best to worst. Wards look after different people, so read first what is different.</p>
            {r.wards.length === 0 ? <p>No ward yet.</p> : <ul className="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">{r.wards.map((w) => <Ward key={w.id} w={w} r={r} />)}</ul>}
            <div className="mt-6 grid items-start gap-4 lg:grid-cols-2">
                {beds.values.length > 1 && <ChartCard title="Beds in use" note={left(beds)} first="Month" labels={beds.labels} series={[{ name: 'Percent', values: beds.values }]} format={(v) => `${v}%`}><LineChart label="Beds in use, per month" labels={beds.labels} series={[{ name: 'Percent', values: beds.values }]} format={(v) => `${v}%`} /></ChartCard>}
                {bed.values.length > 1 && <ChartCard title="Wait for a bed" note={`Minutes, the middle. ${left(bed)}`} first="Month" labels={bed.labels} series={[{ name: 'Minutes', values: bed.values }]}><LineChart label="Wait for a bed, per month" labels={bed.labels} series={[{ name: 'Minutes', values: bed.values }]} target={r.goals.bed === null ? undefined : { value: r.goals.bed, name: 'Your goal' }} /></ChartCard>}
                {going.values.length > 1 && <ChartCard title={'From "may go" to gone'} note={`Minutes, the middle. ${left(going)}`} first="Month" labels={going.labels} series={[{ name: 'Minutes', values: going.values }]}><LineChart label="From may go to gone, per month" labels={going.labels} series={[{ name: 'Minutes', values: going.values }]} target={r.goals.going === null ? undefined : { value: r.goals.going, name: 'Your goal' }} /></ChartCard>}
                {r.writes && infections.values.length > 1 && <ChartCard title="Infections that began here" note={infections.missing.length === 0 ? '12 months' : `${infections.missing.length === 1 ? '1 month is' : `${infections.missing.length} months are`} left out: a few, or no number`} first="Month" labels={infections.labels} series={[{ name: 'Infections', values: infections.values }]}><ColumnChart label="Infections that began here, per month" labels={infections.labels} series={[{ name: 'Infections', values: infections.values }]} /></ChartCard>}
                {r.emergency && <Card area="store" title="Emergency department" note="From arriving to leaving it"><dl>{waits('In the department', r.emergency.now, r.emergency.before)}</dl></Card>}
                <Card area="setup" title="Goals of your hospital" note="We propose no number">{mayGoal ? <div className="grid gap-4"><Goal kind="bed" label="Wait for a bed" now={r.goals.bed} /><Goal kind="going" label={'From "may go" to gone'} now={r.goals.going} /></div> : <p className="flex items-center gap-2"><Target size={20} aria-hidden />Wait for a bed: {r.goals.bed === null ? 'none' : long(r.goals.bed)}. To go: {r.goals.going === null ? 'none' : long(r.goals.going)}.</p>}</Card>
            </div>
            <Card className="mt-4" title="Learn from other hospitals" note={t.yes ? `You take part since ${day(t.since!)}` : 'Your hospital does not take part'}>
                <div className="flex flex-wrap items-center gap-4"><span className="max-sm:hidden"><IconBox icon={Scale} area="money" /></span>
                    <div className="min-w-60 flex-1">{o && <div className="mb-3 rounded-2xl bg-k-tint p-3.5"><b>{o.hospitals} hospitals together, {o.month}</b><p>{o.beds !== null && `${o.beds}% of the beds in use. `}{o.bed !== null && `Wait for a bed: ${long(o.bed)}. `}{o.stay !== null && `Stay: ${o.stay} nights. `}</p><p>Who they look after: {o.unplanned === null ? 'not known' : `${o.unplanned}% came without a plan, ${o.older}% are over 65`}. Yours: {r.all.unplanned === null ? 'not known' : `${r.all.unplanned}% and ${r.all.older}%`}.</p></div>}
                        <p>{t.yes ? 'Each month HQ gets sums of your hospital: beds, nights, waits, how many came without a plan, how many are over 65, and if infections were fewer than ten in a year. They are added to those of other hospitals, and then deleted.' : 'If the owner says yes, HQ adds some sums of your hospital to those of at least four others: beds, nights, waits, how many came without a plan, how many are over 65, and if infections were fewer than ten in a year. No name, no ward, no file. In return you see how all of them do. This is a new yes, not the one for visits.'}</p></div>
                    {t.may ? <Button quiet={t.yes} className="max-sm:w-full" onClick={() => router.post('/centre/hospital-report/count', { yes: !t.yes }, { preserveScroll: true })}>{t.yes ? 'Stop taking part' : 'Take part'}</Button> : <p className="text-mute">Only the owner can change this.</p>}</div>
            </Card>
            <p className="mt-4 text-mute">Made {day(r.made.slice(0, 10))}, {r.made.slice(11)}. This page only counts. It does not say that a ward is safe, or that somebody works well.</p>
        </CentreShell>
    );
}
