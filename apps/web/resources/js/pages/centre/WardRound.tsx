import { isLate, roundHead, urgencies, type RoundBoard, type RoundRow, type Urgency } from '@bwm/domain/ward-round';
import { router, useForm } from '@inertiajs/react';
import { ClipboardCheck, ClipboardList, FlaskConical, PhoneCall, Stethoscope, Timer, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { BedTabs, FreshLine } from '@/kit/beds';
import { at, CallCard, NotTheAlarm } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

function Rule({ b, onDone }: { b: RoundBoard; onDone: () => void }) {
    const form = useForm({ minutes: { now: b.rule ? String(b.rule.minutes.now) : '', soon: b.rule ? String(b.rule.minutes.soon) : '', today: b.rule ? String(b.rule.minutes.today) : '' }, name: b.rule?.name ?? '', phone: b.rule?.phone ?? '', words: '' });
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/round/rule', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-4 sm:grid-cols-3">{(Object.keys(urgencies) as Urgency[]).map((k) => <Field key={k} label={urgencies[k].title} unit="minutes" htmlFor={`rule-${k}`} error={errors[`minutes.${k}`]}><input id={`rule-${k}`} inputMode="numeric" autoComplete="off" value={form.data.minutes[k]} onChange={(e) => { form.setData('minutes', { ...form.data.minutes, [k]: e.target.value }); form.clearErrors(); }} /></Field>)}</div>
            <div className="grid gap-4 sm:grid-cols-2"><Field label="Who is next when nobody answers?" htmlFor="rule-name" error={errors.name}><input id="rule-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field><Field label="Phone of this person" htmlFor="rule-phone" error={errors.phone}><input id="rule-phone" type="tel" maxLength={30} autoComplete="off" value={form.data.phone} onChange={(e) => { form.setData('phone', e.target.value); form.clearErrors('phone'); }} /></Field></div>
            <Field label="Who decided it?" unit="your clinical lead, with the day" htmlFor="rule-words" error={errors.words}><input id="rule-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the times</Button></div>
        </form>
    );
}

/** The day of a ward doctor on one page: who calls, who was not seen, what is new. */
export default function WardRound({ round: b, ...frame }: CentreFrame & { round: RoundBoard }) {
    const [only, setOnly] = useState<'all' | 'left' | 'seen'>('all');
    const [ward, setWard] = useState('');
    const [writes, setWrites] = useState(false);
    const { stale } = useLive('round', b, 20, !writes);
    const head = roundHead(b);
    const wards = [...new Set(b.rows.map((r) => r.ward).filter(Boolean))].sort();
    const rows = b.rows.filter((r) => (only === 'all' || (only === 'seen') === (r.seen !== null)) && (ward === '' || r.ward === ward));
    const open = b.calls.filter((c) => c.state === 'open' || c.state === 'coming');
    const ended = b.calls.filter((c) => !open.includes(c));
    const waits = open.filter((c) => c.state === 'open');
    const tasks = b.rows.reduce((n, r) => n + r.tasks, 0);
    const first = b.rows.find((r) => r.seen === null);
    const series = [{ name: 'On the wards', values: b.chart.there }, { name: 'Seen by a doctor', values: b.chart.seen }];
    return (
        <CentreShell at="beds" title="Round and calls" frame={frame}>
            <BedTabs at="round" medicines={!!frame.can.stayMedicines && frame.new.includes('stay-medicines')} can={{ ask: false, setup: b.can.setup }} day={!!frame.can.patientDay && frame.new.includes('hospital-day')} shift={!!frame.can.wardShift && frame.new.includes('ward-nurse')} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><FreshLine at={b.at} stale={stale} /></div>
                {b.can.round && first && <Button icon={Stethoscope} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/stays/${first.id}/round`)}>{b.rows.length === b.rows.filter((r) => r.seen === null).length ? 'Begin the round' : 'Go on with the round'}</Button>}
            </section>
            <Tiles tiles={[
                { area: 'money', icon: ClipboardCheck, value: `${b.rows.filter((r) => r.seen).length} of ${b.rows.length}`, label: 'Seen today' },
                { area: waits.some(isLate) ? 'store' : 'day', icon: PhoneCall, value: String(waits.length), label: 'Calls without an answer' },
                { area: 'centres', icon: ClipboardList, value: String(tasks), label: 'Tasks open' },
                { area: 'control', icon: Timer, value: b.middle === null ? 'None' : b.middle < 1 ? 'Under 1 min' : `${b.middle} min`, label: 'Usual time to an answer', note: b.answered ? `${b.answered} ${b.answered === 1 ? 'call' : 'calls'} in 14 days` : 'No call in 14 days' },
            ]} />
            <Card area="store" title="Calls from the wards" note={b.rule ? `Time to answer: now ${b.rule.minutes.now} min, soon ${b.rule.minutes.soon} min, today ${b.rule.minutes.today} min` : 'Your hospital has not written how long an answer may take'} className="mt-4">
                <div className="grid gap-3"><NotTheAlarm />
                    {open.length === 0 ? <p>Nobody waits for a doctor.</p> : <ul className="grid gap-3 xl:grid-cols-2">{open.map((c) => <CallCard key={c.id} c={c} doctors={b.doctors} rule={b.rule} doctor={b.can.round} />)}</ul>}
                    {ended.length > 0 && <details><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Finished in the last 12 hours ({ended.length})</summary><ul className="grid gap-3 xl:grid-cols-2">{ended.map((c) => <CallCard key={c.id} c={c} doctors={b.doctors} doctor={b.can.round} />)}</ul></details>}
                </div>
            </Card>
            <Card area="centres" title="People on the wards" note="Whoever calls comes first, then whoever was not seen. Seen means: a doctor signed a note about today" className="mt-4">
                <div className="mb-3 grid gap-3"><Chips label="Show" options={[['all', 'All'], ['left', 'Not seen'], ['seen', 'Seen']] as ['all' | 'left' | 'seen', string][]} value={only} onPick={setOnly} />{wards.length > 1 && <Chips label="Which ward?" options={[['', 'Each ward'], ...wards.map((w) => [w, w] as [string, string])]} value={ward} onPick={setWard} />}</div>
                <List rows={rows} id={(r) => r.id} caption="People on the wards" empty={b.rows.length ? 'Nobody here. Good.' : 'Nobody has a bed now.'} columns={[
                    { title: 'Patient', cell: (r: RoundRow) => <span><b className="font-head text-lg break-words">{r.name}</b><span className="block text-mute">{r.place ?? 'No bed'}, day {r.days + 1}</span></span> },
                    { title: 'Today', cell: (r) => (r.seen ? <Pill area="money">Seen {r.seen.at}, {r.seen.by}</Pill> : <span><Pill area="day">Not seen</Pill><span className="block text-mute">{r.last ? `Last ${day(r.last)}` : 'Never'}</span></span>) },
                    { title: 'New', cell: (r) => <span className="flex flex-wrap gap-1.5">{r.call && <Pill area={r.call === 'late' ? 'store' : r.call === 'open' ? 'day' : 'support'} icon={PhoneCall}>{r.call === 'late' ? 'Call without an answer' : r.call === 'open' ? 'Calls' : 'A doctor comes'}</Pill>}{r.fresh > 0 && <Pill area="setup" icon={FlaskConical}>{r.fresh === 1 ? '1 result' : `${r.fresh} results`}</Pill>}{!!r.asks && <Pill area="control">{r.asks === 1 ? '1 question' : `${r.asks} questions`}</Pill>}{r.tasks > 0 && <Pill area="centres">{r.tasks === 1 ? '1 task' : `${r.tasks} tasks`}</Pill>}{r.ready && <Pill area="support">May go</Pill>}{!r.call && !r.fresh && !r.tasks && !r.ready && <span className="text-mute">Nothing</span>}</span> },
                    { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open the round of ${r.name}`} onClick={() => router.visit(`/centre/stays/${r.id}/round`)}>Open</Button> },
                ]} />
                {b.elsewhere > 0 && <p className="mt-3 flex items-center gap-2 text-mute"><UsersRound size={20} aria-hidden />{b.elsewhere === 1 ? 'One person lies' : `${b.elsewhere} people lie`} on other wards. You work here now.</p>}
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Seen each day" note="The last 14 days" labels={b.chart.labels} series={series}><ColumnChart label="People on the wards, and seen by a doctor" labels={b.chart.labels} series={series} side /></ChartCard>
                <div className="grid gap-4">
                    <Card area="setup" title="Sets of orders" note="Written by your hospital, signed by a doctor">{b.toSign > 0 && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>{b.toSign === 1 ? 'One set waits' : `${b.toSign} sets wait`} for the signature of a doctor.</b></p>}<Button quiet icon={ClipboardList} className="max-sm:w-full" onClick={() => router.visit('/centre/beds/sets')}>Open the sets</Button></Card>
                    <Card area="setup" title="How long may an answer take?" note="Your hospital decides. We have no times">
                        {writes ? <Rule b={b} onDone={() => setWrites(false)} /> : <>
                            {b.rule ? <><p className="text-lg">Next is <b>{b.rule.name}</b>, <a href={`tel:${b.rule.phone}`} className="inline-flex min-h-11 items-center font-semibold underline">{b.rule.phone}</a></p><p className="text-mute">{b.rule.words}. Written by {b.rule.by}, {at(b.rule.at)}</p></> : <p>Without times nothing gets red, and nobody else is told. Your clinical lead has to decide them.</p>}
                            {b.can.rule && <Button quiet className="mt-3" onClick={() => setWrites(true)}>{b.rule ? 'Change the times' : 'Write the times'}</Button>}</>}
                    </Card>
                </div>
            </div>
        </CentreShell>
    );
}
