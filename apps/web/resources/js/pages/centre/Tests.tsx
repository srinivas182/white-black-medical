import { newKey } from '@bwm/domain/bill';
import { keeps, loads, needs, pickSamples, plusHours, toTake, type LabBoard, type Load, type SampleFilter } from '@bwm/domain/lab';
import { readDays, type WorkRow } from '@bwm/domain/lab-results';
import { router, useForm } from '@inertiajs/react';
import { House, BookOpenCheck, CircleAlert, Clock, PackageCheck, Search, Syringe, Tags, TestTubes, Truck, MessageCircleQuestion } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { Warm, warmSaid } from '@/kit/collect';
import { keepWords, NothingYet, ScanTube, StatePill, TubeWords, when } from '@/kit/lab';
import { Letters } from '@/kit/results';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Pack({ l, now, warm }: { l: Load; now: string; /** Ask how warm the box is. */ warm: boolean }) {
    const [open, setOpen] = useState(false);
    const due = l.rows.map((r) => r.due).filter((d): d is string => d !== null).sort()[0];
    const best = plusHours(now, 4).replace(' ', 'T');
    const form = useForm({ key: newKey(), samples: l.rows.map((r) => r.id), carrier: '', degrees: '', no_temp: '', expected: due && due.replace(' ', 'T') < best ? due.replace(' ', 'T') : best });
    const errors = form.errors as Record<string, string | undefined>;
    const toggle = (id: string) => form.setData('samples', form.data.samples.includes(id) ? form.data.samples.filter((s) => s !== id) : [...form.data.samples, id]);
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5">
            <div className="flex flex-wrap items-center justify-between gap-3"><div><b className="font-head text-lg break-words">{l.lab}</b><p>{l.rows.length} {l.rows.length === 1 ? 'tube' : 'tubes'}, {keeps[l.keep].toLowerCase()}{due && `. First one before ${when(due)}`}</p></div>{!open && <Button icon={Truck} className={small} aria-label={`Pack a bag for ${l.lab}, ${keeps[l.keep].toLowerCase()}`} onClick={() => setOpen(true)}>Pack a bag</Button>}</div>
            {open && <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.transform(({ degrees, no_temp, ...d }) => ({ ...d, expected: d.expected.replace('T', ' '), ...(warm ? warmSaid({ degrees, no_temp }) : {}) }) as never); form.post('/centre/tests/bags'); }}>
                <fieldset><legend className="mb-1.5 font-semibold">What goes in?</legend><ul className="grid gap-1.5">{l.rows.map((r) => <li key={r.id}><label className="flex min-h-12 items-center gap-3"><input type="checkbox" checked={form.data.samples.includes(r.id)} onChange={() => toggle(r.id)} className="!size-6 !min-h-0 shrink-0" /><span className="min-w-0 break-words"><b>{r.patient}</b>, {r.tests.join(', ')}</span></label></li>)}</ul></fieldset>
                {errors.samples && <p role="alert" className="font-semibold text-bad">{errors.samples}</p>}
                <div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Who takes it along?" htmlFor={`carrier-${l.key}`} error={errors.carrier}><input id={`carrier-${l.key}`} maxLength={80} autoComplete="off" value={form.data.carrier} onChange={(e) => { form.setData('carrier', e.target.value); form.clearErrors('carrier'); }} /></Field>
                    <Field label="There at the latest" htmlFor={`expected-${l.key}`} error={errors.expected}><input id={`expected-${l.key}`} type="datetime-local" value={form.data.expected} onChange={(e) => { form.setData('expected', e.target.value); form.clearErrors('expected'); }} /></Field>
                </div>
                {warm && <Warm id={`warm-${l.key}`} data={form.data} set={(m) => { form.setData((d) => ({ ...d, ...m })); form.clearErrors('degrees'); }} error={errors.degrees} />}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" disabled={form.processing}>It goes now</Button></div>
            </form>}
        </li>
    );
}

export default function Tests({ board: b, letters, plain, outside, elsewhere, local, ...frame }: CentreFrame & { /** Common names and files of other laboratories. */ local: boolean; board: LabBoard; /** Tests whose results still come from the other system. */ elsewhere: string[]; /** Visits, bags and results from outside. */ outside: boolean; /** Questions of patients about results. Null: not here, or no doctor. */ plain: number | null; letters: WorkRow[] | null }) {
    const waiting = toTake(b.rows);
    const wait = b.rows.filter(needs).length;
    const [only, setOnly] = useState<SampleFilter>(wait ? 'you' : 'all');
    const rows = pickSamples(b.rows, only);
    const packs = loads(b.rows.filter((r) => !r.own));
    const series = [{ name: 'Taken', values: b.months.a }, { name: 'Refused or not found', values: b.months.b }];
    const n = b.numbers;
    return (
        <CentreShell at="tests" title="Tests" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{wait ? `${wait} ${wait === 1 ? 'sample needs' : 'samples need'} you` : waiting.length ? `${waiting.length} ${waiting.length === 1 ? 'patient has' : 'patients have'} to give a sample` : 'No sample is lost'}</h2><p className="mt-1 text-lg">{n.problems} refused or not found, {n.late} late, {n.moving} on the way.</p></div>
                {b.may.order && <Button icon={Search} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/patients')}>Find a patient</Button>}
            </section>
            {!b.ready && <div className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4"><BookOpenCheck aria-hidden className="shrink-0" /><p className="min-w-60 flex-1"><b>The list of tests is empty.</b> Copy it once from the handbook of your laboratory. We do not fill it in for you: a wrong tube means a second needle.</p>{b.may.setUp && <Button onClick={() => router.visit('/centre/tests/setup')}>Make the list</Button>}</div>}
            <Tiles tiles={[
                { area: 'day', icon: Syringe, value: String(n.wait), label: 'To take' }, { area: 'setup', icon: Truck, value: String(n.moving), label: 'On the way' },
                { area: 'support', icon: Clock, value: String(n.late), label: 'Late' }, { area: 'store', icon: CircleAlert, value: String(n.problems), label: 'Refused or lost' },
            ]} />
            {elsewhere.length > 0 && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4 text-lg break-words"><b>New results of {elsewhere.join(', ')} come from your old system.</b> The laboratory compares both. Look for them there.</p>}
            {plain !== null && <div className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e2f5ec] p-4"><MessageCircleQuestion aria-hidden className="shrink-0" /><p className="min-w-60 flex-1 text-lg"><b>{plain === 0 ? 'No patient waits for you' : plain === 1 ? '1 patient waits for you' : `${plain} patients wait for you`}</b><span className="block text-base">Questions about results, and results that nobody opened</span></p><Button quiet={plain === 0} onClick={() => router.visit('/centre/tests/letters')}>Results and patients</Button></div>}
            {outside && <div className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e8ecff] p-4"><House aria-hidden className="shrink-0" /><p className="min-w-60 flex-1 text-lg"><b>Samples from outside</b><span className="block text-base">Visits at home, bags on the way, results of other laboratories</span></p><Button quiet onClick={() => router.visit('/centre/collect')}>Open</Button></div>}
            {local && <div className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e2f6ec] p-4"><Tags aria-hidden className="shrink-0" /><p className="min-w-60 flex-1 text-lg"><b>Names and other laboratories</b><span className="block text-base">One test under all its names, files with results, one month on paper</span></p><Button quiet aria-label="Open names and other laboratories" onClick={() => router.visit('/centre/tests/local')}>Open</Button></div>}
            {letters !== null && letters.length > 0 && <Card area="money" title="Results for you" note={`What you asked for. After ${readDays} days without an answer, colleagues see it too`} className="mt-4"><Letters rows={letters} /></Card>}
            <Card title="Which tube is this?" className="mt-4"><ScanTube id="find" path="/centre/tests/find" label="Code" hint="scan it, or type it" button="Look" /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="day" title="To take" note="Urgent first, then who waits longest">{waiting.length ? <ul className="grid gap-2.5">{waiting.slice(0, 40).map((t) => <li key={t.patientId} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="min-w-0"><b className="font-head text-lg break-words">{t.patient}</b> {t.urgent && <Pill area="support" icon={CircleAlert}>Urgent</Pill>}<p className="text-mute">File {t.file}, {t.tubes} {t.tubes === 1 ? 'tube' : 'tubes'}, ordered {when(t.since)}</p></div>{b.may.take && <Button icon={Syringe} className={small} aria-label={`Take samples of ${t.patient}`} onClick={() => router.visit(`/centre/tests/take/${t.patientId}`)}>Take</Button>}</li>)}</ul> : <NothingYet>Nobody has to give a sample.</NothingYet>}</Card>
                <div className="grid min-w-0 gap-4">
                    <Card area="centres" title="Ready to go" note="One bag for each laboratory, and warm and cold apart">{packs.length ? <ul className="grid gap-2.5">{packs.map((l) => (b.may.take ? <Pack key={`${l.key}:${l.rows.length}`} l={l} now={b.now} warm={outside} /> : <li key={l.key}>{l.lab}: {l.rows.length}</li>))}</ul> : <NothingYet>No tube waits for a bag.</NothingYet>}</Card>
                    <Card area="setup" title="Bags on the way">{b.bags.length ? <ul className="grid gap-2.5">{b.bags.map((g) => <li key={g.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="min-w-0"><b className="font-head text-lg break-words">{g.lab}</b> {g.late && <Pill area="support" icon={Clock}>Late</Pill>}<p className="text-mute break-words">{g.carrier}, left {when(g.sent)}. {g.left} of {g.tubes} without an answer</p></div><Button quiet icon={PackageCheck} className={small} aria-label={`Open the bag for ${g.lab}, left ${when(g.sent)}`} onClick={() => router.visit(`/centre/tests/bags/${g.id}`)}>Open</Button></li>)}</ul> : <NothingYet>No bag is on the way.</NothingYet>}</Card>
                </div>
            </div>
            <Card title="Every sample" note="What is at the laboratory stays here for 7 days" className="mt-4">
                <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['you', 'Needs you'], ['wait', 'To take'], ['moving', 'On the way'], ['all', 'All']] as [SampleFilter, string][]).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={chip(only === k)}>{t}</button>)}</div>
                <List rows={rows.slice(0, 100)} id={(r) => r.id} caption="Samples" empty={b.rows.length ? 'Nothing here. Good.' : 'No samples yet.'} columns={[
                    { title: 'Patient', cell: (r) => <span className="min-w-0"><b className="block font-head text-lg break-words">{r.patient}</b><TubeWords s={r} /></span> },
                    { title: 'State', cell: (r) => <StatePill s={r} /> },
                    { title: 'Laboratory', cell: (r) => <span className="break-words">{r.lab}<span className="block text-mute">{r.problem || keepWords(r)}</span></span> },
                    { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open ${r.patient}, ${r.tests.join(', ')}`} onClick={() => router.visit(`/centre/tests/samples/${r.id}`)}>Open</Button> },
                ]} />
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Samples" note="Last 6 months" first="Month" labels={b.months.labels} series={series}><LineChart label="Samples" labels={b.months.labels} series={series} /></ChartCard>
                <Card title="Why samples come back" note="Last 6 months. Learn from it, do not look for who">{b.reasons.length ? <BarList rows={b.reasons} /> : <p>None came back.</p>}</Card>
            </div>
            {b.may.setUp && <div className="mt-4"><Button quiet icon={TestTubes} onClick={() => router.visit('/centre/tests/setup')}>Laboratories and tests</Button></div>}
        </CentreShell>
    );
}
