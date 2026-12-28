import { shiftWords, type WardPlanPage } from '@bwm/domain/wards';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, CalendarCheck, CircleAlert, Plus, Star } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const weekday = (d: string) => new Date(`${d}T12:00:00Z`).toLocaleDateString('en-GB', { weekday: 'long', timeZone: 'UTC' });

function Put({ p, on, shift, onDone }: { p: WardPlanPage; on: string; shift: string; onDone: () => void }) {
    const form = useForm({ ward: p.ward!.id, shift, day: on, person: '', leads: false });
    return (
        <form noValidate className="mt-2 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/plan', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="Who works?" htmlFor="plan-person" error={form.errors.person}><select id="plan-person" value={form.data.person} onChange={(e) => { form.setData('person', e.target.value); form.clearErrors('person'); }}><option value="">Choose</option>{p.team.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}</select></Field>
            <label className="flex min-h-11 cursor-pointer items-center gap-3 font-semibold"><input type="checkbox" className="size-6" checked={form.data.leads} onChange={(e) => form.setData('leads', e.target.checked)} />Leads the shift</label>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Plan</Button></div>
        </form>
    );
}

/** Who works on which ward, one week at a time. */
export default function WardPlan({ plan: p, ...frame }: CentreFrame & { plan: WardPlanPage }) {
    const [at, setAt] = useState('');
    const go = (ward: string, week: string) => router.get('/centre/beds/plan', { ward, week }, { preserveScroll: true });
    const first = p.days[0]!.day;
    return (
        <CentreShell at="beds" title="Who works" frame={frame}>
            <BedTabs at="plan" can={p.can} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{p.ward === null ? 'No ward yet' : p.missing > 0 ? `${p.missing} ${p.missing === 1 ? 'place is' : 'places are'} still open` : `${p.ward.name}, ${day(first)} to ${day(p.days[6]!.day)}`}</h2><p className="mt-1 text-lg">{p.ward === null ? 'Write down the wards and shifts first.' : p.shifts.length === 0 ? 'Write down the shifts first.' : p.missing > 0 ? `In ${p.ward.name}, this week.` : 'Everybody that you asked for is planned, as far as numbers are written down.'}</p></section>
            {p.mine.length > 0 && <Card title="My next shifts" className="mt-4"><ul className="grid gap-2 sm:grid-cols-2">{p.mine.map((m) => <li key={m.from} className="flex items-start gap-3 rounded-2xl bg-k-tint p-3"><CalendarCheck size={22} aria-hidden className="mt-0.5 shrink-0" /><span><b>{weekday(m.from.slice(0, 10))}, {day(m.from.slice(0, 10))}</b><span className="block">{m.from.slice(11)} to {m.until.slice(11)}, {m.ward}{m.leads && ', you lead'}</span></span></li>)}</ul></Card>}
            {p.ward && <div className="mt-4 flex flex-wrap items-end justify-between gap-3">
                {p.wards.length > 1 ? <Chips label="Ward" options={p.wards.map((w) => [w.id, w.name] as [string, string])} value={p.ward.id} onPick={(v) => go(v, first)} /> : <span />}
                <div className="flex gap-2.5"><Button quiet icon={ArrowLeft} aria-label="The week before" onClick={() => go(p.ward!.id, p.before)}>Before</Button><Button quiet icon={ArrowRight} aria-label="The next week" onClick={() => go(p.ward!.id, p.after)}>Next</Button></div>
            </div>}
            {p.ward && p.shifts.length > 0 && <div className="mt-4 grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">{p.days.map((d) => (
                <Card key={d.day} area={d.today ? 'day' : undefined} title={`${weekday(d.day)}, ${day(d.day)}`} note={d.today ? 'Today' : undefined} className={d.past ? 'opacity-75' : ''}>
                    <ul className="grid gap-4">{d.shifts.map((s) => {
                        const shift = p.shifts.find((x) => x.id === s.shift)!;
                        const key = `${d.day}/${s.shift}`;
                        return (
                            <li key={s.shift}>
                                <div className="flex flex-wrap items-center gap-2"><b className="font-head">{shift.name}</b><span className="text-mute">{shiftWords(shift)}</span>{s.missing > 0 && <Pill area="store" icon={CircleAlert}>{s.missing} missing</Pill>}</div>
                                {s.people.length ? <ul className="mt-1.5 grid gap-1.5">{s.people.map((x) => <li key={x.id} className={`flex flex-wrap items-center gap-2 rounded-xl px-3 py-1.5 ${x.mine ? 'bg-k-tint font-semibold' : 'bg-[#f4f6fb]'}`}>{x.leads && <Star size={17} aria-label="Leads" />}<span className="min-w-20 flex-1 break-words">{x.name}</span>{x.away && <Pill area="store">Is away</Pill>}{p.can.plan && !x.over && <Button quiet className={small} aria-label={`Take out: ${x.name}, ${weekday(d.day)}, ${shift.name}`} onClick={() => router.post(`/centre/beds/plan/${x.id}/off`, {}, { preserveScroll: true })}>Take out</Button>}</li>)}</ul> : <p className="mt-1 text-mute">Nobody yet.</p>}
                                {p.can.plan && !d.past && shift.active && (at === key ? <Put p={p} on={d.day} shift={s.shift} onDone={() => setAt('')} /> : <Button quiet icon={Plus} className={`${small} mt-2`} aria-label={`Plan somebody: ${weekday(d.day)}, ${shift.name}`} onClick={() => setAt(key)}>Plan somebody</Button>)}
                            </li>);
                    })}</ul>
                </Card>))}</div>}
        </CentreShell>
    );
}
