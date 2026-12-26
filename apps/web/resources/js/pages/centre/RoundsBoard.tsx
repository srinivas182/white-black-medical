import type { RoundBoard as Board, RoundRow } from '@bwm/domain/people-care';
import { router, useForm } from '@inertiajs/react';
import { CalendarClock, CheckCheck, House, MapPinned, Search, Siren } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const looks = { plan: ['centres', 'Planned'], done: ['money', 'Visit done'], away: ['day', 'Nobody there'], no: ['store', 'Did not want a visit'], off: ['setup', 'Cancelled'] } as const;

function Move({ r, team, onDone }: { r: RoundRow; team: Board['team']; onDone: () => void }) {
    const form = useForm({ who: r.whoId, day: r.day });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/rounds/${r.id}/move`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="Who goes?" options={team.map((t) => [t.id, t.name])} value={form.data.who} onPick={(k) => form.setData('who', k)} error={form.errors.who} />
            <Field label="Day" htmlFor="move-day" error={form.errors.day}><input id="move-day" type="date" value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1" disabled={form.processing}>Save</Button></div>
        </form>
    );
}

function Visit({ r, team, open, setOpen }: { r: RoundRow; team: Board['team']; open: string | null; setOpen: (x: string | null) => void }) {
    const [area, state] = looks[r.state];
    const needs = r.need !== 'none' && !r.seen;
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${needs ? 'border-bad bg-[#fde7ea]' : 'border-line'}`}>
            <div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{r.patient}</b>{needs && <Pill area="store" icon={Siren}>{r.need === 'now' ? 'Needed now' : 'Clinic, this week'}</Pill>}<Pill area={r.late ? 'store' : area}>{r.late ? 'Not done yet' : state}</Pill></div>
            <p className="break-words text-mute">{day(r.day)}, {r.who}. {r.address}</p>
            <p className="mt-1 break-words">{r.why}</p>
            {r.words && <p className="mt-1 font-semibold break-words">{r.words}</p>}
            <ul className="mt-1 flex flex-wrap gap-x-4 gap-y-1">{r.tasks.map((t) => <li key={t.title} className="break-words">{t.title}{t.done && <span className="text-mute">: {t.done === 'done' ? 'done' : 'not done'}</span>}</li>)}</ul>
            {r.at && <p className="text-mute">Written at the door on {day(r.at.slice(0, 10))}, {r.at.slice(11)}</p>}
            {r.answer && <p className="mt-1 break-words">Answer: {r.answer}</p>}
            {r.may && open !== r.id + 'seen' && open !== r.id + 'move' && open !== r.id + 'off' && (needs || r.state === 'plan') && <div className="mt-2.5 flex flex-wrap gap-2">{needs && <Button className={small} aria-label={`Answer for ${r.patient}`} onClick={() => setOpen(r.id + 'seen')}>Answer</Button>}<Button quiet className={small} aria-label={`File of ${r.patient}`} onClick={() => router.visit(`/centre/patients/${r.patientId}`)}>File</Button>{r.state === 'plan' && <><Button quiet className={small} aria-label={`Change the visit of ${r.patient}`} onClick={() => setOpen(r.id + 'move')}>Change</Button><Button quiet className={small} aria-label={`Cancel the visit of ${r.patient}`} onClick={() => setOpen(r.id + 'off')}>Cancel</Button></>}</div>}
            {open === r.id + 'seen' && <WordsForm path={`/centre/rounds/${r.id}/seen`} name="words" label="What happens now, and who does it?" button="Save the answer" onDone={() => setOpen(null)} />}
            {open === r.id + 'off' && <WordsForm path={`/centre/rounds/${r.id}/off`} label="Why is it cancelled?" button="Cancel the visit" onDone={() => setOpen(null)} />}
            {open === r.id + 'move' && <Move r={r} team={team} onDone={() => setOpen(null)} />}
        </li>
    );
}

export default function RoundsBoard({ board: b, ...frame }: CentreFrame & { board: Board }) {
    const [open, setOpen] = useState<string | null>(null);
    const [only, setOnly] = useState<'open' | 'all'>('open');
    const n = b.numbers;
    const rows = b.rows.filter((r) => only === 'all' || r.state === 'plan' || (r.need !== 'none' && !r.seen));
    const series = [{ name: 'Visits', values: b.days.values }];
    return (
        <CentreShell at="rounds" title="Home visits" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.need ? `${n.need} ${n.need === 1 ? 'home needs' : 'homes need'} the clinic` : n.today ? `${n.today} ${n.today === 1 ? 'visit' : 'visits'} today` : 'No visit is open today'}</h2><p className="mt-1 text-lg">The list of the day stands in the care app, also without internet.</p></div>
                {b.may && <Button icon={Search} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/patients')}>Find a patient</Button>}
            </section>
            <Tiles tiles={[
                { area: 'store', icon: Siren, value: String(n.need), label: 'Needs the clinic' }, { area: 'centres', icon: MapPinned, value: String(n.today), label: 'Today' },
                { area: 'day', icon: CalendarClock, value: String(n.late), label: 'Late' }, { area: 'money', icon: CheckCheck, value: String(n.done), label: 'Done in 7 days' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title="Visits" note="What needs the clinic stands first">
                    <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{([['open', 'Open'], ['all', 'Last 2 weeks too']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={only === k} onClick={() => setOnly(k)} className={`min-h-11 rounded-xl border-2 px-3.5 font-semibold ${only === k ? 'border-k bg-k text-white' : 'border-line'}`}>{t}</button>)}</div>
                    {rows.length ? <ul className="grid gap-3">{rows.map((r) => <Visit key={r.id} r={r} team={b.team} open={open} setOpen={setOpen} />)}</ul> : <p>Nothing is open. {b.may ? 'Find a patient and open Home visit to plan one.' : 'The clinic plans your visits.'}</p>}
                </Card>
                <div className="grid gap-4">
                    <ChartCard title="Visits per day" note="Last 14 days" labels={b.days.labels} series={series}><ColumnChart label="Visits per day" labels={b.days.labels} series={series} /></ChartCard>
                    <Card title="Still to go" note="Planned visits per person, to share the work">{b.people.length ? <BarList rows={b.people} /> : <p className="flex items-center gap-2"><House size={20} aria-hidden />Nothing planned.</p>}</Card>
                </div>
            </div>
        </CentreShell>
    );
}
