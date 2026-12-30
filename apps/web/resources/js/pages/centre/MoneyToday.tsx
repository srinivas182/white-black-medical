import { boardHead, byAge, byKind, dayStates, forToday, jobGroups, jobKinds, later, openDays, type JobGroup, type MoneyBoard, type MoneyJob, type MoneyStart } from '@bwm/domain/money-day';
import { router, useForm } from '@inertiajs/react';
import { CalendarCheck, CirclePlay, HandCoins, PenLine, Plus, ReceiptText, Scale, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard } from '@/kit/charts';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

const path = '/centre/money-today';

function PlanForm({ s, onDone }: { s: MoneyStart; onDone?: () => void }) {
    const form = useForm<{ lines: { key: string | null; words: string }[]; looks: string }>({ lines: s.lines.length ? s.lines.map(({ key, words }) => ({ key, words })) : [{ key: null, words: '' }], looks: s.looks === null ? '' : String(s.looks) });
    const errors = form.errors as Record<string, string | undefined>;
    const lines = form.data.lines;
    const put = (next: typeof lines) => { form.setData('lines', next); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`${path}/plan`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone?.(); } }); }}>
            {lines.map((l, i) => <Field key={i} label={`Thing ${i + 1}`} htmlFor={`m-${i}`} error={errors[`lines.${i}.words`]}><div className="flex gap-2"><input id={`m-${i}`} className="min-w-0 flex-1" maxLength={160} autoComplete="off" value={l.words} onChange={(e) => put(lines.map((x, n) => (n === i ? { ...x, words: e.target.value } : x)))} /><Button quiet icon={Trash2} className={small} disabled={lines.length === 1} aria-label={`Take out thing ${i + 1}`} onClick={() => put(lines.filter((_, n) => n !== i))} /></div></Field>)}
            {wrong(errors.lines)}<Button quiet icon={Plus} className="justify-self-start" onClick={() => put([...lines, { key: null, words: '' }])}>One more thing</Button>
            <Field label="How many first bills does a second person look at?" unit="your hospital decides it" htmlFor="m-looks" error={form.errors.looks}><input id="m-looks" inputMode="numeric" maxLength={3} className="sm:!w-40" value={form.data.looks} onChange={(e) => { form.setData('looks', e.target.value.replace(/\D/g, '')); form.clearErrors('looks'); }} /></Field>
            <div className="flex flex-wrap gap-2.5">{onDone && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" disabled={form.processing}>Write the list down</Button></div>
        </form>
    );
}

function Sign({ s }: { s: MoneyStart }) {
    const form = useForm({ print: s.print, words: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, print: s.print })); form.post(`${path}/sign`, { preserveScroll: true }); }}>
            <Field label="What did you look at, and what do you think?" htmlFor="m-words" error={form.errors.words}><textarea id="m-words" rows={3} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <Button type="submit" icon={PenLine} className="justify-self-start max-sm:w-full" disabled={form.processing}>Put my name under it</Button>
        </form>
    );
}

/** Before the first real bill. The hospital writes the list, two people sign, and a person says that it begins. */
function Start({ s, lead }: { s: MoneyStart; lead: boolean }) {
    const [edit, setEdit] = useState(false);
    const names = s.signs.filter((x) => !x.old).length;
    if (s.lines.length === 0 || edit) return <Card area="centres" title="What has to be ready before the first real bill?" note="Your hospital writes it. We have no list" className="mt-4">{lead ? <PlanForm s={s} onDone={edit ? () => setEdit(false) : undefined} /> : <p>Whoever leads the money of your hospital writes it here.</p>}</Card>;
    return (
        <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
            <Card area="centres" title="What has to be ready" note={`Then a second person looks at the first ${s.looks} bills`} action={lead ? <Button quiet className={small} onClick={() => setEdit(true)}>Change</Button> : undefined}><div className="grid gap-2">{s.lines.map((l) => <div key={l.key}><Tick on={!!l.done} off={!lead} onFlip={() => router.post(`${path}/tick`, { ready: l.key, done: !l.done }, { preserveScroll: true })}>{l.words}</Tick>{l.done && <p className="mt-1 pl-2 text-mute">{l.done.by}, {at(l.done.at)}</p>}</div>)}</div></Card>
            <Card area="control" title="Two people sign" note={`${names} of 2. The page does not know if everything is right`}>
                {s.signs.length > 0 && <ul className="grid gap-2.5">{s.signs.map((x) => <li key={`${x.name}${x.at}`} className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="flex flex-wrap items-center gap-1.5"><b className="font-head text-lg">{x.name}</b><Pill area={x.old ? 'day' : 'money'}>{x.old ? 'Something is new since' : 'Counts'}</Pill></p><p className="break-words">{x.words}</p><p className="text-mute">{at(x.at)}</p></li>)}</ul>}
                {!s.ready ? <p>First everything on the list has to be ready.</p> : !s.signed && names < 2 && <Sign s={s} />}
                {s.signed && names < 2 && <p className="mt-3">You have signed. A second person has to look too.</p>}
                {names >= 2 && s.ready && lead && <Button icon={CirclePlay} className="mt-4 min-h-14 max-sm:w-full" onClick={() => router.post(`${path}/begin`, {}, { preserveScroll: true })}>Begin with real bills</Button>}
            </Card>
        </div>
    );
}

function Wait({ j, team, today, onDone }: { j: MoneyJob; team: MoneyBoard['team']; today: string; onDone: () => void }) {
    const form = useForm({ why: j.note ?? '', who: '', until: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ why: d.why, who: d.who || null, until: d.until || null } as typeof d)); form.post(`${path}/waits/${j.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Why does it wait?" unit="no illness here" htmlFor="w-why" error={form.errors.why}><input id="w-why" maxLength={200} autoComplete="off" value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors('why'); }} /></Field>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Who can help?" unit="may stay empty" htmlFor="w-who" error={form.errors.who}><select id="w-who" value={form.data.who} onChange={(e) => form.setData('who', e.target.value)}><option value="">Nobody named</option>{team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
                <Field label="Look again on" unit="may stay empty" htmlFor="w-until" error={form.errors.until}><input id="w-until" type="date" min={today} value={form.data.until} onChange={(e) => { form.setData('until', e.target.value); form.clearErrors('until'); }} /></Field></div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Job({ j, b, begun }: { j: MoneyJob; b: MoneyBoard; begun: boolean }) {
    const [open, setOpen] = useState(false);
    const k = jobKinds[j.kind];
    const bills = k.group === 'bills';
    return (
        <li data-area={k.area} data-testid="job" className="min-w-0 rounded-2xl border-[1.5px] border-line p-3.5">
            <div className="flex flex-wrap items-start gap-3"><IconBox icon={bills ? ReceiptText : k.group === 'claims' ? HandCoins : CalendarCheck} size={36} />
                <div className="min-w-0 flex-1"><b className="block font-head text-lg break-words">{j.title}</b><p>{k.title}</p>
                    <p className="text-mute">{bills ? (j.days === 0 ? 'Went home today' : `Went home ${j.days} ${j.days === 1 ? 'day' : 'days'} ago`) : j.again ? `${k.group === 'claims' ? 'Last day' : 'Until'} ${day(j.again)}` : ''}{j.cents !== null && `${bills || j.again ? ', ' : ''}${money(j.cents)}`}</p>
                    {j.note && <p className="mt-1 break-words"><b>Waits:</b> {j.note}{j.who && `. ${j.who} can help`}{bills && j.again && `. Look again ${day(j.again)}`}</p>}</div></div>
            <div className="mt-2.5 flex flex-wrap gap-2.5">{j.path && <Button quiet={bills && !begun && j.kind === 'close'} className={small} aria-label={`${k.next}: ${j.title}`} onClick={() => router.visit(j.path!)}>{k.next}</Button>}{bills && !open && <Button quiet className={small} aria-label={`Say why it waits: ${j.title}`} onClick={() => setOpen(true)}>{j.note ? 'Change why it waits' : 'Say why it waits'}</Button>}</div>
            {open && <Wait j={j} team={b.team} today={b.today} onDone={() => setOpen(false)} />}
        </li>
    );
}

/** The morning of whoever works with the money of stays. */
export default function MoneyToday({ board: b, ...frame }: CentreFrame & { board: MoneyBoard }) {
    const [only, setOnly] = useState<JobGroup | 'all'>('all');
    const [most, setMost] = useState(8);
    const head = boardHead(b);
    const now = forToday(b.jobs, b.today);
    const put = b.jobs.filter((j) => later(j, b.today));
    const shown = now.filter((j) => only === 'all' || jobKinds[j.kind].group === only);
    const days = openDays(b.days, b.today);
    const bills = b.jobs.filter((j) => jobKinds[j.kind].group === 'bills');
    const [ages, kinds] = [byAge(b.jobs), byKind(b.jobs)];
    const n = (g: JobGroup | 'all') => now.filter((j) => g === 'all' || jobKinds[j.kind].group === g).length;
    return (
        <CentreShell at="stayBills" title="Money today" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ReceiptText} className="!min-h-11" onClick={() => router.visit('/centre/stay-bills')}>All bills of stays</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg break-words">{head.text}</p>
                {b.first && <p className="mt-2 text-lg"><b>First bills:</b> {b.first.done} of {b.first.of} are made. Each one needs a second person.</p>}
                <p className="mt-2 text-mute">All money goes straight to your hospital. An open bill never stops care.</p></section>
            {b.start && <Start s={b.start} lead={b.may.lead} />}
            <Tiles tiles={[
                { area: 'day', icon: ReceiptText, value: String(bills.length), label: 'Stays without a bill', note: put.length ? `${put.length} for a later day` : undefined }, { area: 'centres', icon: HandCoins, value: String(n('claims')), label: 'Claims for a person' },
                { area: 'store', icon: CalendarCheck, value: String(n('yes')), label: 'Yes ends or is over', note: 'Of people who are here' }, { area: 'money', icon: Scale, value: String(days.length), label: 'Days not closed', note: b.fits === null ? undefined : b.fits === 0 ? 'This month fits' : `${b.fits} do not fit this month` },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                <Card title="To do" note="The longest wait stands on top">
                    <div role="group" aria-label="Which ones" className="mb-3 flex flex-wrap gap-2">{(['all', ...Object.keys(jobGroups)] as (JobGroup | 'all')[]).map((g) => <button key={g} type="button" aria-pressed={only === g} className={chip(only === g)} onClick={() => { setOnly(g); setMost(8); }}>{g === 'all' ? 'All' : jobGroups[g]} ({n(g)})</button>)}</div>
                    {shown.length === 0 ? <p>Nothing here.</p> : <ul className="grid gap-2.5">{shown.slice(0, most).map((j) => <Job key={`${j.kind}${j.id}`} j={j} b={b} begun={b.begun} />)}</ul>}
                    {shown.length > most && <Button quiet className="mt-3 w-full" onClick={() => setMost(most + 12)}>Show {Math.min(12, shown.length - most)} more</Button>}
                    {b.more > 0 && <p className="mt-2 text-mute">And {b.more} more, not in this list.</p>}
                    {put.length > 0 && <details className="mt-4"><summary className="min-h-11 cursor-pointer py-2 font-semibold">For a later day ({put.length})</summary><ul className="mt-2 grid gap-2.5">{put.map((j) => <Job key={j.id} j={j} b={b} begun={b.begun} />)}</ul></details>}
                </Card>
                <Card area="money" title="Days of money" note="Drawers, card machine and bank agree, or somebody has said why"><ul className="grid gap-1.5">{b.days.map((d) => { const s = dayStates[d.state]; return (
                    <li key={d.day}><button type="button" data-area={s.area} onClick={() => router.visit(`${path}/days/${d.day}`)} className="flex min-h-12 w-full items-center gap-2 rounded-xl px-2.5 py-1.5 text-left hover:bg-k-tint"><b className="min-w-0 flex-1">{d.day === b.today ? 'Today' : day(d.day)}{d.off !== null && d.off > 0 && <span className="block font-normal text-mute">{money(d.off)} different</span>}</b><Pill area={s.area}>{s.words}</Pill></button></li>
                ); })}</ul>{b.fits !== null && <Button quiet className={`${small} mt-3`} onClick={() => router.visit('/centre/finance/check')}>Money check of the month</Button>}</Card>
                <ChartCard title="How long stays wait for a bill" note="Groups for the eye. Your hospital decides what is too long" first="Since the stay" labels={ages.map((r) => r.name)} series={[{ name: 'Stays', values: ages.map((r) => r.value) }]}>{bills.length ? <BarList rows={ages} /> : <p>No stay waits.</p>}</ChartCard>
                <ChartCard title="What waits" note="All together, also for a later day" first="What" labels={kinds.map((r) => r.name)} series={[{ name: 'Number', values: kinds.map((r) => r.value) }]}>{kinds.length ? <BarList rows={kinds} /> : <p>Nothing.</p>}</ChartCard>
            </div>
        </CentreShell>
    );
}
