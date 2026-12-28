import { plain } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { breachWhose, protectionHead, type Breach, type BreachStep, type BreachWhose, type Drill, type HqPerson, type ProtectionPage } from '@bwm/domain/protection';
import { Link, useForm } from '@inertiajs/react';
import { Check, CircleAlert, ClipboardCheck, DatabaseBackup, Dumbbell, Plus, Server, ShieldAlert, ShieldCheck, UserX } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart, LineChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';

type Props = HqFrame & ProtectionPage & { /** Only a super admin. */ mayEnd: boolean; myself: string };
const SHOWN = 12;
const two = (n: number) => String(n).padStart(2, '0');
/** Day and time in South Africa, wherever the person sits. */
const nowThere = () => { const d = new Date(Date.now() + 2 * 3_600_000); return { day: d.toISOString().slice(0, 10), time: `${two(d.getUTCHours())}:${two(d.getUTCMinutes())}` }; };

function Sign({ ok }: { ok: boolean }) {
    return <span className={`grid size-9 shrink-0 place-items-center rounded-xl ${ok ? 'bg-good text-white' : 'bg-bad text-white'}`}>{ok ? <Check size={20} aria-hidden /> : <CircleAlert size={20} aria-hidden />}<span className="sr-only">{ok ? 'Good' : 'Not safe yet'}</span></span>;
}

function NewBreach({ onBack }: { onBack: () => void }) {
    const form = useForm({ title: '', words: '', whose: 'both' as BreachWhose, ...nowThere(), key: newKey() });
    const e = form.errors;
    return (
        <Card area="support" title="Write down a breach" note="You need only three things to begin. This cannot be changed later." className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post('/hq/protection', { preserveScroll: true, onSuccess: onBack }); }}>
                <Field label="Title" htmlFor="title" error={e.title}><input id="title" autoComplete="off" maxLength={160} value={form.data.title} onChange={(ev) => { form.setData('title', ev.target.value); form.clearErrors('title'); }} /></Field>
                <Field label="What happened?" unit="no names of patients" htmlFor="words" error={e.words}><textarea id="words" rows={3} maxLength={4000} value={form.data.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors('words'); }} /></Field>
                <fieldset className="grid gap-2.5 sm:grid-cols-3"><legend className="mb-2 font-bold">Whose data is it?</legend>{breachWhose.map((w) => <Choice key={w.key} on={form.data.whose === w.key} title={w.title} note={w.note} onPick={() => form.setData('whose', w.key)} />)}</fieldset>
                <div className="grid gap-4 sm:grid-cols-2"><Field label="Day it was found" htmlFor="day" error={e.day}><input id="day" type="date" value={form.data.day} onChange={(ev) => { form.setData('day', ev.target.value); form.clearErrors('day'); }} /></Field>
                    <Field label="Time" htmlFor="time" error={e.time}><input id="time" type="time" value={form.data.time} onChange={(ev) => { form.setData('time', ev.target.value); form.clearErrors('time'); }} /></Field></div>
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" className="min-h-14" disabled={form.processing}>Write it down</Button><Button quiet className="min-h-14" onClick={onBack}>Back</Button></div>
            </form>
        </Card>
    );
}

function StepRow({ breach, step: s, first }: { breach: Breach; step: BreachStep; first: boolean }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ words: '', skipped: false });
    const id = `${breach.id}-${s.key}`;
    return (
        <li className={`rounded-2xl p-4 ${s.done ? 'bg-[#e2f5ec]' : s.late ? 'bg-[#ffe3e0]' : 'border-[1.5px] border-line'}`}>
            <div className="flex flex-wrap items-start gap-3">
                <div className="min-w-52 flex-1"><p className="font-bold">{s.title}</p>{s.done ? <p className="break-words">{s.done.skipped && 'Not needed: '}{s.done.words}<span className="block text-mute">{s.done.by}, {s.done.at}</span></p> : <><p>{s.note}</p><p className="mt-1 text-mute">{s.late ? 'Was due' : 'Until'} {s.due}</p></>}</div>
                {s.done ? <Pill area="money" icon={Check}>{s.done.skipped ? 'Not needed' : 'Done'}</Pill> : <div className="flex flex-wrap gap-2 max-sm:w-full max-sm:*:w-full">{s.link && <Link href={s.link} className="grid min-h-11 place-items-center rounded-2xl px-4 font-bold underline">Open Safety</Link>}{!open && <Button quiet={!first} onClick={() => setOpen(true)} aria-label={`Write down: ${s.title}`}>Write down</Button>}</div>}
            </div>
            {open && !s.done && <form noValidate className="mt-3 grid gap-3" onSubmit={(ev) => { ev.preventDefault(); form.post(`/hq/protection/${breach.id}/${s.key}`, { preserveScroll: true, onSuccess: () => setOpen(false) }); }}>
                <Field label={form.data.skipped ? 'Why is it not needed?' : 'What was done?'} htmlFor={id} error={form.errors.words}><textarea id={id} rows={2} maxLength={2000} value={form.data.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors('words'); }} /></Field>
                <label className="flex min-h-11 items-center gap-3 font-normal"><input type="checkbox" checked={form.data.skipped} onChange={(ev) => form.setData('skipped', ev.target.checked)} className="!size-5 shrink-0" />This step is not needed</label>
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" disabled={form.processing}>Save the step</Button><Button quiet onClick={() => setOpen(false)}>Back</Button></div>
            </form>}
        </li>
    );
}

function BreachCard({ breach: b, first }: { breach: Breach; first: boolean }) {
    const [open, setOpen] = useState(first && b.open > 0);
    const next = b.steps.find((s) => !s.done);
    return (
        <article className="rounded-2xl border-[1.5px] border-line p-4" aria-label={`Breach ${b.number}`}>
            <div className="flex flex-wrap items-start gap-3"><div className="min-w-52 flex-1"><h4 className="text-xl font-bold break-words">{b.number}. {b.title}</h4><p className="text-mute">Found {b.found}. {breachWhose.find((w) => w.key === b.whose)?.title}. By {b.by}</p></div>
                <Pill area={b.late > 0 ? 'support' : b.open > 0 ? 'day' : 'money'}>{b.late > 0 ? `${b.late} late` : b.open > 0 ? `${b.open} to go` : 'Finished'}</Pill></div>
            <p className="mt-2 break-words whitespace-pre-line">{b.words}</p>
            {open ? <ol className="mt-3 grid gap-2.5">{b.steps.map((s) => <StepRow key={s.key} breach={b} step={s} first={s === next} />)}</ol> : <Button quiet className="mt-3" onClick={() => setOpen(true)} aria-label={`Show the steps of breach ${b.number}`}>Show the steps</Button>}
        </article>
    );
}

const drillWords = { ok: 'Good', failed: 'Did not work', due: 'Time again', never: 'Never done' };

function DrillRow({ drill: d }: { drill: Drill }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ kind: d.key, day: nowThere().day, ok: true, minutes: '', words: '', key: newKey() });
    const e = form.errors;
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-4">
            <div className="flex flex-wrap items-start gap-3">
                <div className="min-w-52 flex-1"><p className="font-bold">{d.title}</p><p>{d.note}</p>{d.last && <p className="mt-1 break-words text-mute">{d.last.at}, {d.last.by}, {d.last.minutes} min. {d.last.words}</p>}<p className="text-mute">{d.next ? `Next: ${d.next}` : `Every ${d.days} days`}</p></div>
                <div className="flex flex-wrap items-center gap-2 max-sm:w-full"><Pill area={d.state === 'ok' ? 'money' : d.state === 'due' ? 'day' : 'support'}>{drillWords[d.state]}</Pill>{!d.auto && !open && <Button quiet onClick={() => setOpen(true)} aria-label={`Write down a practice: ${d.title}`}>Write down</Button>}</div>
            </div>
            {open && <form noValidate className="mt-3 grid gap-3" onSubmit={(ev) => { ev.preventDefault(); form.post('/hq/protection/drills', { preserveScroll: true, onSuccess: () => { setOpen(false); form.setData((v) => ({ ...v, minutes: '', words: '', key: newKey() })); } }); }}>
                <div className="grid gap-2.5 sm:grid-cols-2"><Choice on={form.data.ok} title="It went well" onPick={() => form.setData('ok', true)} /><Choice on={!form.data.ok} title="It did not work" note="It stays open until it does" onPick={() => form.setData('ok', false)} /></div>
                <div className="grid gap-3 sm:grid-cols-2"><Field label="Day" htmlFor={`${d.key}-day`} error={e.day}><input id={`${d.key}-day`} type="date" value={form.data.day} onChange={(ev) => { form.setData('day', ev.target.value); form.clearErrors('day'); }} /></Field>
                    <Field label="How long" unit="minutes" htmlFor={`${d.key}-min`} error={e.minutes}><input id={`${d.key}-min`} inputMode="numeric" value={form.data.minutes} onChange={(ev) => { form.setData('minutes', ev.target.value); form.clearErrors('minutes'); }} /></Field></div>
                <Field label="What did you see, and what has to change?" htmlFor={`${d.key}-words`} error={e.words}><textarea id={`${d.key}-words`} rows={2} maxLength={2000} value={form.data.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors('words'); }} /></Field>
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" disabled={form.processing}>Save the practice</Button><Button quiet onClick={() => setOpen(false)}>Back</Button></div>
            </form>}
        </li>
    );
}

function EndAccess({ person, onBack }: { person: HqPerson; onBack: () => void }) {
    const form = useForm({ why: '' });
    return (
        <form noValidate className="mb-4 grid gap-3 rounded-2xl bg-[#ffe3e0] p-4" aria-label={`End the access of ${person.name}`} onSubmit={(ev) => { ev.preventDefault(); form.post(`/hq/protection/people/${person.id}/end`, { preserveScroll: true, onSuccess: onBack }); }}>
            <p><b>{person.name}, {person.role}, cannot come in to HQ any more.</b> It works at once, on every phone and computer. What this person did stays in the log.</p>
            <Field label="Why?" htmlFor="why" error={form.errors.why}><input id="why" autoFocus autoComplete="off" maxLength={200} value={form.data.why} onChange={(ev) => { form.setData('why', ev.target.value); form.clearErrors('why'); }} /></Field>
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" disabled={form.processing}>End the access now</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

export default function Protection({ mayEnd, myself, checks, breaches, drills, team, numbers: n, gone, restores, ...frame }: Props) {
    const [writing, setWriting] = useState(false);
    const [ending, setEnding] = useState<HqPerson | null>(null);
    const [find, setFind] = useState('');
    const [all, setAll] = useState(false);
    const head = protectionHead({ numbers: n, breaches });
    const bad = checks.filter((c) => !c.ok);
    const found = team.filter((p) => `${p.name} ${p.role}`.toLowerCase().includes(find.trim().toLowerCase()));
    const lastTime = restores.seconds.at(-1);
    return (
        <HqShell at="protection" title="Protection" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <span className={`grid size-14 shrink-0 place-items-center rounded-2xl ${head.good ? 'bg-[#e2f5ec] text-[#0b6b45]' : 'bg-bad text-white'}`}>{head.good ? <ShieldCheck size={28} aria-hidden /> : <ShieldAlert size={28} aria-hidden />}</span>
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.note}</p></div>
                {!writing && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setWriting(true)}>Write down a breach</Button>}
            </section>
            <Tiles tiles={[
                { area: n.stepsOpen > 0 ? 'support' : 'money', icon: ShieldAlert, value: String(n.stepsOpen), label: 'Steps open', note: 'Of breaches' }, { area: n.checksOpen > 0 ? 'support' : 'money', icon: Server, value: `${checks.length - n.checksOpen} of ${checks.length}`, label: 'Settings safe', note: 'Of this server, now' },
                { area: n.drillsDue > 0 ? 'day' : 'money', icon: Dumbbell, value: String(n.drillsDue), label: 'Practices to do', note: `Of ${drills.length}` }, { area: 'centres', icon: UserX, value: String(n.erased), label: 'Accounts erased', note: n.leaving === 0 ? 'Last 6 months. None is waiting' : `Last 6 months. ${n.leaving} waiting` },
            ]} />
            {writing && <NewBreach onBack={() => setWriting(false)} />}
            <Card area="support" title="Breaches" note="Somebody saw, took or lost data. Nobody can change or delete a line." className="mt-4">{breaches.length === 0 ? <p>None was written down.</p> : <div className="grid gap-3">{breaches.map((b, i) => <BreachCard key={b.id} breach={b} first={i === 0} />)}</div>}</Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="This server" note={bad.length === 0 ? 'All settings are safe' : 'Read now, from the server itself'}>
                    <ul className="grid gap-3" aria-label="Settings of this server">{(all ? checks : bad).map((c) => <li key={c.key} className="flex items-start gap-3"><Sign ok={c.ok} /><span className="min-w-0 break-words"><b>{c.title}</b>{c.todo && <span className="block">{c.todo}</span>}</span></li>)}</ul>
                    {!all && <Button quiet className="mt-3 w-full" icon={ClipboardCheck} onClick={() => setAll(true)}>Show all {checks.length}</Button>}
                </Card>
                <Card title="Practices" note="What was never tried does not count"><ul className="grid gap-2.5" aria-label="Practices">{drills.map((d) => <DrillRow key={d.key} drill={d} />)}</ul></Card>
                {restores.seconds.length === 0 ? <Card title="Time to put a backup back"><p>The chart starts with the first test on the closed server.</p></Card> : <ChartCard title="Time to put a backup back" note={`${lastTime} seconds for ${plain((restores.rows ?? 0))} rows`} labels={restores.labels} series={[{ name: 'Seconds', values: restores.seconds }]} format={(v) => `${v} s`}><LineChart label="Seconds to put a backup back" labels={restores.labels} series={[{ name: 'Seconds', values: restores.seconds }]} format={(v) => `${v} s`} /></ChartCard>}
                <ChartCard title="Accounts erased" note="People who deleted their own account" labels={gone.labels} first="Month" series={[{ name: 'Accounts', values: gone.values }]}><ColumnChart label="Accounts erased per month" labels={gone.labels} series={[{ name: 'Accounts', values: gone.values }]} /></ChartCard>
            </div>
            <Card title="Who of HQ may do what" note="Nobody here sees inside the file of a patient without a yes of the centre." className="mt-4">{ending && <EndAccess key={ending.id} person={ending} onBack={() => setEnding(null)} />}{team.length > SHOWN && <div className="mb-3"><Field label="Find a person of HQ" unit={`${found.length} of ${team.length}`} htmlFor="find"><input id="find" type="search" autoComplete="off" value={find} onChange={(ev) => setFind(ev.target.value)} /></Field></div>}<List rows={found.slice(0, SHOWN)} id={(p) => p.id} caption="Who of HQ may do what" empty="Nobody with this name." columns={[{ title: 'Who', cell: (p) => <><b>{p.name}</b><span className="block text-mute">{p.role}</span></> }, { title: 'May', cell: (p) => p.may.join(', ') || 'Only the list of centres' }, { title: 'Did something last', cell: (p) => p.last ?? 'Never' }, ...(mayEnd ? [{ title: 'Access', cell: (p: HqPerson) => (p.id === myself ? 'You' : <Button quiet onClick={() => setEnding(p)} aria-label={`End the access of ${p.name}`}>End access</Button>) }] : [])]} /></Card>
            <p className="mt-4"><Link href="/hq/safety" className="inline-flex min-h-11 items-center gap-2 font-bold underline"><DatabaseBackup size={20} aria-hidden />Backups, and who of HQ opened what</Link></p>
        </HqShell>
    );
}
