import type { LeaveRow, PeopleBoard, StaffRow, Training } from '@bwm/domain/people-work';
import { paperKinds } from '@bwm/domain/safety';
import { router, useForm } from '@inertiajs/react';
import { CalendarDays, Check, GraduationCap, ListPlus, Palmtree, Plus, RefreshCw, UserRoundCheck, UserRoundX, Users } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { GoodPill, kindWords, LeaveForm, span, states } from '@/kit/work';

type Tab = 'leave' | 'people' | 'training' | 'papers';
const tabs: [Tab, string][] = [['leave', 'Days off'], ['people', 'People'], ['training', 'Training'], ['papers', 'Papers']];
const go = (path: string) => router.post(path, {}, { preserveScroll: true });

function Answer({ l, yes, onDone }: { l: LeaveRow; yes: boolean; onDone: () => void }) {
    const form = useForm({ yes, days: String(l.days), words: '', proof: false });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/work/leaves/${l.id}/answer`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {yes && <Field label="Working days" unit="take off public holidays" htmlFor="ans-days" error={form.errors.days}><input id="ans-days" inputMode="numeric" value={form.data.days} onChange={(e) => { form.setData('days', e.target.value); form.clearErrors(); }} /></Field>}
            <Field label={yes ? 'A few words' : 'Why not?'} unit={yes ? 'if you want' : undefined} htmlFor="ans-words" error={form.errors.words}><input id="ans-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>{yes ? 'Say yes' : 'Say no'}</Button></div>
        </form>
    );
}

function Leave({ l, today }: { l: LeaveRow; today: string }) {
    const [open, setOpen] = useState<'yes' | 'no' | null>(null);
    const now = l.state === 'yes' && l.first <= today;
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${l.state === 'asked' || l.open ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{l.person}{l.mine && ' (you)'}</b><Pill area={now ? 'centres' : states[l.state][0]}>{now ? 'Away now' : l.state === 'yes' ? 'Agreed' : states[l.state][1]}</Pill></div>
            <p className="font-semibold">{span(l.first, l.last)}</p><p className="text-mute">{kindWords(l)}{l.proof && ', paper seen'}</p>
            {l.words && <p className="mt-1 break-words">{l.words}</p>}
            {l.state === 'yes' && <p className="mt-1 break-words">{l.open ? <b>{l.open} {l.open === 1 ? 'line has' : 'lines have'} nobody yet</b> : l.cover ? `${l.cover} takes over` : 'Nothing is open'}</p>}
            {open ? <Answer l={l} yes={open === 'yes'} onDone={() => setOpen(null)} /> : (
                <div className="mt-2.5 flex flex-wrap gap-2">
                    {l.state === 'asked' && <><Button className={small} icon={Check} aria-label={`Yes for ${l.person}`} onClick={() => setOpen('yes')}>Yes</Button><Button quiet className={small} aria-label={`No for ${l.person}`} onClick={() => setOpen('no')}>No</Button></>}
                    {l.open > 0 && <Button className={small} icon={UserRoundCheck} aria-label={`Who takes over from ${l.person}?`} onClick={() => router.visit(`/centre/work/leaves/${l.id}/cover`)}>Who takes over?</Button>}
                    {l.state === 'yes' && l.kind === 'sick' && !l.proof && !l.mine && <Button quiet className={small} aria-label={`Paper seen for ${l.person}`} onClick={() => go(`/centre/work/leaves/${l.id}/proof`)}>Paper seen</Button>}
                    {l.state === 'yes' && l.last >= today && <Button quiet className={small} aria-label={`${now ? 'Back at work' : 'Take back'}: ${l.person}`} onClick={() => go(`/centre/work/leaves/${l.id}/back`)}>{now ? 'Back at work' : 'Take back'}</Button>}
                </div>
            )}
        </li>
    );
}

function Dates({ p, onDone }: { p: StaffRow; onDone: () => void }) {
    const form = useForm({ started: p.started ?? '', last: p.last ?? '', week: String(p.week), yearly: String(p.yearly) });
    const f = (k: keyof typeof form.data, label: string, date: boolean, unit?: string) => <Field label={label} unit={unit} htmlFor={`d-${k}`} error={form.errors[k]}><input id={`d-${k}`} type={date ? 'date' : 'text'} inputMode={date ? undefined : 'numeric'} value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(); }} /></Field>;
    return (
        <Card title={`Work of ${p.name}`} note="No pay stands here" className="mt-4 lg:max-w-3xl">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/work/people/${p.id}/dates`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
                <div className="grid gap-4 sm:grid-cols-2">{f('started', 'First day of work', true)}{f('last', 'Last day of work', true, 'only if known')}{f('week', 'Days of work in a week', false)}{f('yearly', 'Working days of leave in a year', false)}</div>
                <p className="rounded-2xl bg-k-tint p-3.5">The morning after the last day, access stops by itself. What stands in the diary after it is shown to you, so a colleague can take over.</p>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} className="flex-1 sm:flex-none" disabled={form.processing}>Save</Button></div>
            </form>
        </Card>
    );
}

function PaperForm({ people, onDone }: { people: StaffRow[]; onDone: () => void }) {
    const form = useForm({ kind: '', title: '', number: '', ends: '' });
    const [who, setWho] = useState('');
    const on = (k: keyof typeof form.data) => ({ id: `p-${k}`, value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(); } });
    return (
        <form noValidate className="mb-4 grid gap-4 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/work/people/${who}/papers`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Whose is it?" htmlFor="p-who"><select id="p-who" value={who} onChange={(e) => setWho(e.target.value)}><option value="">Choose</option>{people.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>
            <Field label="Which paper?" htmlFor="p-kind" error={form.errors.kind}><select {...on('kind')}><option value="">Choose</option>{paperKinds('person').map((k) => <option key={k.key} value={k.key}>{k.title}</option>)}</select></Field>
            {form.data.kind === 'other' && <Field label="Name of the paper" htmlFor="p-title" error={form.errors.title}><input {...on('title')} maxLength={120} autoComplete="off" /></Field>}
            <Field label="Number" htmlFor="p-number" error={form.errors.number}><input {...on('number')} maxLength={60} autoComplete="off" /></Field>
            <Field label="Last day it is good" htmlFor="p-ends" error={form.errors.ends}><input {...on('ends')} type="date" /></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={!who || form.processing}>Save the paper</Button></div>
        </form>
    );
}

function TrainingForm({ choices, onDone }: { choices: { key: string; title: string }[]; onDone: () => void }) {
    const form = useForm({ title: '', months: '', roles: [] as string[] });
    return (
        <form noValidate className="mb-4 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/work/trainings', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Name of the training" htmlFor="t-title" error={form.errors.title}><input id="t-title" maxLength={80} autoComplete="off" value={form.data.title} onChange={(e) => { form.setData('title', e.target.value); form.clearErrors(); }} /></Field>
                <Field label="Again after" unit="months, empty for once" htmlFor="t-months" error={form.errors.months}><input id="t-months" inputMode="numeric" value={form.data.months} onChange={(e) => { form.setData('months', e.target.value); form.clearErrors(); }} /></Field>
            </div>
            <fieldset><legend className="mb-1.5 font-semibold">Who has to do it?</legend><div className="flex flex-wrap gap-2"><button type="button" aria-pressed={!form.data.roles.length} className={chip(!form.data.roles.length)} onClick={() => form.setData('roles', [])}>Everybody</button>{choices.map((c) => { const on = form.data.roles.includes(c.key); return <button key={c.key} type="button" aria-pressed={on} className={chip(on)} onClick={() => form.setData('roles', on ? form.data.roles.filter((r) => r !== c.key) : [...form.data.roles, c.key])}>{c.title}</button>; })}</div></fieldset>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Plus} disabled={form.processing}>Put it on the list</Button></div>
        </form>
    );
}

function Done({ t, people, today, onDone }: { t: Training; people: StaffRow[]; today: string; onDone: () => void }) {
    const form = useForm({ people: t.missing.map((m) => m.id), day: today, proof: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/work/trainings/${t.id}/learned`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <fieldset><legend className="mb-1.5 font-semibold">Who did it?</legend><div className="flex flex-wrap gap-2">{people.map((p) => { const on = form.data.people.includes(p.id); return <button key={p.id} type="button" aria-pressed={on} className={chip(on)} onClick={() => { form.setData('people', on ? form.data.people.filter((x) => x !== p.id) : [...form.data.people, p.id]); form.clearErrors(); }}>{p.name}</button>; })}</div>{wrong(form.errors.people)}</fieldset>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label="Day" htmlFor="l-day" error={form.errors.day}><input id="l-day" type="date" max={today} value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors(); }} /></Field>
                <Field label="Proof" unit="who gave it, number" htmlFor="l-proof" error={form.errors.proof}><input id="l-proof" maxLength={200} autoComplete="off" value={form.data.proof} onChange={(e) => { form.setData('proof', e.target.value); form.clearErrors(); }} /></Field>
            </div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

export default function Work({ board: b, choices, ...frame }: CentreFrame & { board: PeopleBoard; choices: { key: string; title: string }[] }) {
    const [tab, setTab] = useState<Tab>('leave');
    const [adding, setAdding] = useState<Tab | null>(null);
    const [dates, setDates] = useState<StaffRow | null>(null);
    const [all, setAll] = useState(false);
    const [learning, setLearning] = useState<string | null>(null);
    const n = b.numbers;
    const pick = (t: Tab) => { setTab(t); setAdding(null); setDates(null); };
    const series = [{ name: 'People away', values: b.weeks.values }];
    const away = n.away === 0 ? 'Everybody is here today' : `${n.away} ${n.away === 1 ? 'person is' : 'people are'} away today`;
    return (
        <CentreShell at="work" title="People" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.open ? `${n.open} ${n.open === 1 ? 'line of work has' : 'lines of work have'} nobody` : away}</h2><p className="mt-1 text-lg">{n.open ? `${away}. Choose who takes over.` : 'Nobody waits for a colleague who is away.'}</p></div>
                <Button icon={Palmtree} className="min-h-14 max-sm:w-full" onClick={() => { pick('leave'); setAdding('leave'); }}>Somebody is away</Button>
            </section>
            <Tiles tiles={[
                { area: 'centres', icon: UserRoundX, value: String(n.away), label: 'Away today' }, { area: 'day', icon: CalendarDays, value: String(n.asked), label: 'Wait for an answer' },
                { area: 'support', icon: UserRoundCheck, value: String(n.open), label: 'Work without anybody' }, { area: 'money', icon: RefreshCw, value: String(n.renew), label: 'To renew', note: 'Papers and training' },
            ]} />
            <div role="group" aria-label="What to look at" className="mt-4 flex flex-wrap gap-2">{tabs.map(([k, t]) => <button key={k} type="button" aria-pressed={tab === k} onClick={() => pick(k)} className={`min-h-11 rounded-xl border-2 px-4 font-semibold ${tab === k ? 'border-k bg-k text-white' : 'border-line bg-white'}`}>{t}</button>)}</div>

            {tab === 'leave' && (adding === 'leave' ? <Card title="Somebody is away" note="It counts at once" className="mt-4 lg:max-w-3xl"><LeaveForm team={b.people.map((p) => ({ id: p.id, name: p.name }))} today={b.today} onDone={() => setAdding(null)} /></Card> : (
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                    <Card title="Days off" note="Questions first. Colleagues see only that somebody is away">{b.leaves.length ? <ul className="grid gap-3">{b.leaves.map((l) => <Leave key={l.id} l={l} today={b.today} />)}</ul> : <p>Nobody is away, and nobody asks.</p>}</Card>
                    <ChartCard title="Away per week" note="The next 8 weeks, agreed days" first="Week from" labels={b.weeks.labels} series={series}><ColumnChart label="People away per week" labels={b.weeks.labels} series={series} /></ChartCard>
                </div>
            ))}
            {tab === 'people' && (dates ? <Dates p={dates} onDone={() => setDates(null)} /> : (
                <Card title="People" note="Days left are a help to count. The contract counts" className="mt-4"><List rows={b.people} id={(p) => p.id} caption="People at work" empty="Nobody yet." columns={[
                    { title: 'Name', cell: (p) => <span><b className="font-head text-lg break-words">{p.name}</b><span className="block whitespace-normal text-mute">{p.roles}</span></span> },
                    { title: 'Leave left', cell: (p) => <span className="num">{p.left.yearly.of - p.left.yearly.used} of {p.left.yearly.of}</span> }, { title: 'Sick days', cell: (p) => <span className="num">{p.left.sick.used} of {p.left.sick.of}</span> },
                    { title: 'State', cell: (p) => <span className="flex flex-wrap gap-1.5">{p.away !== null ? <Pill area="centres">Away{p.away && ` until ${day(p.away)}`}</Pill> : <Pill area="money">Here</Pill>}{p.last && <Pill area="control">Last day {day(p.last)}</Pill>}{p.missing > 0 && <Pill area="day">{p.missing} to learn</Pill>}{p.papers > 0 && <Pill area="support">{p.papers} to renew</Pill>}</span> },
                    { title: '', right: true, cell: (p) => <span className="flex flex-wrap justify-end gap-2">{p.open > 0 && <Button className={small} aria-label={`Who takes over from ${p.name}?`} onClick={() => router.visit(`/centre/work/people/${p.id}/cover`)}>{p.open} open</Button>}<Button quiet className={small} aria-label={`Days of work of ${p.name}`} onClick={() => { setDates(p); window.scrollTo(0, 0); }}>Days</Button></span> },
                ]} /></Card>
            ))}
            {tab === 'training' && (
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                    <Card title="Trainings" note="You decide what your centre needs" action={adding === null && b.trainings.length > 0 ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setAdding('training')}>Add</Button> : undefined}>
                        {adding === 'training' && <TrainingForm choices={choices} onDone={() => setAdding(null)} />}
                        {b.trainings.length ? <ul className="grid gap-3">{b.trainings.map((t) => (
                            <li key={t.id} className="rounded-2xl border-[1.5px] border-line p-3.5">
                                <div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{t.title}</b><Pill area={t.missing.length ? 'day' : 'money'}>{t.have} of {t.need} done</Pill></div>
                                <p className="text-mute">{t.months ? `Again after ${t.months} months` : 'Once'}</p>{t.missing.length > 0 && <p className="mt-1 break-words">Still to do: {t.missing.map((m) => m.name).join(', ')}</p>}
                                {learning === t.id ? <Done t={t} people={b.people} today={b.today} onDone={() => setLearning(null)} /> : <div className="mt-2.5 flex flex-wrap gap-2"><Button className={small} icon={GraduationCap} aria-label={`Somebody did ${t.title}`} onClick={() => setLearning(t.id)}>Somebody did it</Button><Button quiet className={small} aria-label={`Take ${t.title} off the list`} onClick={() => go(`/centre/work/trainings/${t.id}/off`)}>Take off</Button></div>}
                            </li>))}</ul>
                            : adding === null && <div className="grid gap-3"><p>No list yet. Begin with ours and change it, or write your own.</p><div className="flex flex-wrap gap-2.5"><Button icon={ListPlus} onClick={() => go('/centre/work/trainings/starter')}>Use the first list</Button><Button quiet onClick={() => setAdding('training')}>Write my own</Button></div></div>}
                    </Card>
                    <div className="grid gap-4">
                        {b.trainings.length > 0 && <Card title="How far we are" note="In percent of the people who need it"><BarList max={100} format={(x) => `${x}%`} rows={b.trainings.map((t) => ({ name: t.title, value: t.need ? Math.round((100 * t.have) / t.need) : 100 }))} /></Card>}
                        <Card title="Who did what" note="What ends first stands on top">{b.learned.length ? <ul className="grid gap-3">{b.learned.slice(0, all ? undefined : 6).map((l) => <li key={l.id} className="border-b border-line pb-3 last:border-0"><div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 break-words">{l.person}</b><GoodPill state={l.state} words={l.ends ? (l.state === 'ended' ? `Ended ${day(l.ends)}` : `Until ${day(l.ends)}`) : 'Done'} /></div><p className="break-words text-mute">{l.training}, {day(l.day)}. {l.proof}</p><Button quiet className={`${small} mt-1.5`} aria-label={`Mistake: ${l.training} of ${l.person}`} onClick={() => go(`/centre/work/learned/${l.id}/gone`)}>A mistake</Button></li>)}{!all && b.learned.length > 6 && <li><Button quiet className="w-full" onClick={() => setAll(true)}>Show all {b.learned.length}</Button></li>}</ul> : <p className="flex items-center gap-2"><Users size={20} aria-hidden />Nothing is written down yet.</p>}</Card>
                    </div>
                </div>
            )}
            {tab === 'papers' && (
                <Card title="Registrations and papers" note="The person and you are reminded 60, 30 and 7 days before" className="mt-4" action={adding === null ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setAdding('papers')}>Add</Button> : undefined}>
                    {adding === 'papers' && <PaperForm people={b.people} onDone={() => setAdding(null)} />}
                    <List rows={b.papers} id={(p) => p.id} caption="Papers of the team" empty="Nothing yet. Add the registration of each doctor and nurse first." columns={[
                        { title: 'Paper', cell: (p) => <span><b className="font-head text-lg break-words">{p.title}</b><span className="block text-mute break-words">{p.who}</span></span> }, { title: 'Last day', cell: (p) => day(p.ends) },
                        { title: 'State', cell: (p) => <GoodPill state={p.state} words={p.left < 0 ? 'Ended' : p.left === 0 ? 'Last day today' : `${p.left} ${p.left === 1 ? 'day' : 'days'} left`} /> },
                    ]} />
                </Card>
            )}
        </CentreShell>
    );
}
