import { newKey } from '@bwm/domain/bill';
import { clock } from '@bwm/domain/hospital-care';
import { departments, helpNow, helpWords, mostPoints, quietWords, startHead, startStates, startStory, talkWords, type FirstDaysOne, type StartPoint } from '@bwm/domain/start-days';
import { planMissing } from '@bwm/domain/ward-plan';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, CirclePlay, HeartHandshake, MessagesSquare, PenLine, Plus, ShieldCheck, Siren, UserPlus, X } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { ReadyForm } from '@/kit/wardplan';

function DayForm({ p, base, onDone }: { p: FirstDaysOne; base: string; onDone: () => void }) {
    const form = useForm({ on: p.row.goes && !p.row.late ? p.row.goes : '', doctor: p.leads?.doctorId ?? '', nurse: p.leads?.nurseId ?? '', why: '', key: newKey() });
    const put = (k: 'on' | 'doctor' | 'nurse' | 'why', v: string) => { form.setData(k, v); form.clearErrors(k); };
    const person = (k: 'doctor' | 'nurse', label: string, list: FirstDaysOne['doctors']) => <Field label={label} htmlFor={`d-${k}`} error={form.errors[k]}><select id={`d-${k}`} value={form.data[k]} onChange={(e) => put(k, e.target.value)}><option value="">Choose a person</option>{list.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`${base}/date`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="Which day?" htmlFor="d-on" error={form.errors.on}><input id="d-on" type="date" min={p.today} className="sm:!w-56" value={form.data.on} onChange={(e) => put('on', e.target.value)} /></Field>
            <p className="rounded-2xl bg-k-tint p-3.5">{p.row.key === 'theatre' ? 'Some hospitals plan fewer operations in the first weeks, because each one takes longer at the start.' : 'Some hospitals put more doctors and nurses on duty in the first weeks, because each patient takes longer at the start.'} How many is your decision.</p>
            <div className="grid gap-4 sm:grid-cols-2">{person('doctor', 'Who signs for the doctors?', p.doctors)}{person('nurse', 'Who signs for the nurses?', p.nurses)}</div>
            {p.row.goes && <Field label="Why does the day move?" htmlFor="d-why" error={form.errors.why}><input id="d-why" maxLength={300} autoComplete="off" value={form.data.why} onChange={(e) => put('why', e.target.value)} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write the day down</Button></div>
        </form>
    );
}

function Sign({ p, base }: { p: FirstDaysOne; base: string }) {
    const form = useForm({ print: p.print, words: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, print: p.print })); form.post(`${base}/sign`, { preserveScroll: true }); }}>
            <p><b>{p.may.sign === 'doctor' ? 'You sign for the doctors.' : 'You sign for the nurses.'}</b> Go there first, and talk with the team, the night too. This page cannot know if they are ready.</p>
            <Field label="What did you look at, and what do you think?" htmlFor="s-words" error={form.errors.words}><textarea id="s-words" rows={3} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <Button type="submit" icon={PenLine} className="justify-self-start max-sm:w-full" disabled={form.processing}>Put my name under it</Button>
        </form>
    );
}

function Talk({ base, onDone }: { base: string; onDone: () => void }) {
    const form = useForm<{ words: string; points: { words: string; serious: boolean | null }[]; key: string }>({ words: '', points: [], key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    const put = (i: number, part: Partial<{ words: string; serious: boolean }>) => { form.setData('points', form.data.points.map((x, n) => (n === i ? { ...x, ...part } : x))); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`${base}/talks`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="How does it go?" htmlFor="t-words" error={errors.words}><textarea id="t-words" rows={2} maxLength={talkWords} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            {form.data.points.map((x, i) => (
                <div key={i} role="group" aria-label={`Point ${i + 1}`} className="grid gap-3 rounded-2xl bg-k-tint p-3.5">
                    <Field label={`What has to change? Point ${i + 1}`} htmlFor={`t-p${i}`} error={errors[`points.${i}.words`]}><input id={`t-p${i}`} maxLength={300} autoComplete="off" value={x.words} onChange={(e) => put(i, { words: e.target.value })} /></Field>
                    <Chips label="Could somebody be harmed by it?" about={`Point ${i + 1}`} options={[['yes', 'Yes, it is serious'], ['no', 'No']]} value={x.serious === null ? '' : x.serious ? 'yes' : 'no'} onPick={(v) => put(i, { serious: v === 'yes' })} error={errors[`points.${i}.serious`]} />
                    <Button quiet icon={X} className={`${small} justify-self-start`} aria-label={`Take out point ${i + 1}`} onClick={() => form.setData('points', form.data.points.filter((_, n) => n !== i))}>Take out</Button>
                </div>
            ))}
            {form.data.points.length < mostPoints && <Button quiet icon={Plus} className="justify-self-start" onClick={() => form.setData('points', [...form.data.points, { words: '', serious: null }])}>Something has to change</Button>}
            <p className="text-mute">Without the name of a patient. Was somebody harmed? Write that in the report of incidents too.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>Write the talk down</Button></div>
        </form>
    );
}

function HelpForm({ p, base, onDone }: { p: FirstDaysOne; base: string; onDone: () => void }) {
    const form = useForm({ day: '', from: '', until: '', who: '' });
    const put = (k: 'day' | 'from' | 'until' | 'who', v: string) => { form.setData(k, v); form.clearErrors(k); };
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`${base}/helps`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="Who helps?" unit="of the hospital or from outside" htmlFor="h-who" error={form.errors.who}><input id="h-who" maxLength={80} autoComplete="off" value={form.data.who} onChange={(e) => put('who', e.target.value)} /></Field>
            <Field label="On which day?" htmlFor="h-day" error={form.errors.day}><input id="h-day" type="date" min={p.today} value={form.data.day} onChange={(e) => put('day', e.target.value)} /></Field>
            <div className="grid grid-cols-2 gap-3"><Field label="From" htmlFor="h-from" error={form.errors.from}><input id="h-from" type="time" value={form.data.from} onChange={(e) => put('from', e.target.value)} /></Field><Field label="Until" htmlFor="h-until" error={form.errors.until}><input id="h-until" type="time" value={form.data.until} onChange={(e) => put('until', e.target.value)} /></Field></div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Put it in the plan</Button></div>
        </form>
    );
}

function Point({ x, base }: { x: StartPoint; base: string }) {
    const [open, setOpen] = useState(false);
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${!x.done && x.serious ? 'border-bad bg-[#fff5f7]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start gap-2"><b className="min-w-0 flex-1 basis-56 break-words">{x.words}</b>{x.serious && <Pill area="store" icon={Siren}>Serious</Pill>}<Pill area={x.done ? 'money' : 'day'}>{x.done ? 'Done' : 'Open'}</Pill></div>
            <p className="text-mute">Written on {day(x.day)}</p>
            {x.done && <p className="break-words">{x.done.words} <span className="text-mute">{x.done.by}, {at(x.done.at)}</span></p>}
            {!x.done && (open ? <WordsForm path={`${base}/points/${x.id}`} name="words" label="What was done?" button="It is done" onDone={() => setOpen(false)} /> : <Button quiet className={`${small} mt-2`} aria-label={`Done: ${x.words}`} onClick={() => setOpen(true)}>Done</Button>)}
        </li>
    );
}

export default function FirstDaysOnePage({ page: p, ...frame }: CentreFrame & { page: FirstDaysOne }) {
    const [does, setDoes] = useState<'' | 'day' | 'list' | 'talk' | 'help' | 'back' | 'over'>('');
    const [all, setAll] = useState(false);
    const r = p.row;
    const of = departments[r.key];
    const base = `/centre/first-days/${r.key}`;
    const lives = r.state === 'live' || r.state === 'over';
    const head = startHead(r, p.today, day);
    const go = (path: string, data = {}) => router.post(path, data, { preserveScroll: true });
    const days = [...Array(7)].map((_, i) => new Date(Date.parse(`${p.today}T12:00:00Z`) + i * 864e5).toISOString().slice(0, 10));
    const mine = p.may.sign && p.signs.some((s) => s.kind === p.may.sign && !s.old);
    const now = helpNow(p.helps, p.today, new Date().getHours() * 60 + new Date().getMinutes());
    const labels = p.chart.days.map((d) => day(d).replace(/ \d{4}$/, ''));
    const many = [{ name: of.many, values: p.chart.many }];
    const minutes = [{ name: 'Minutes', values: p.chart.minutes.map((n) => n ?? 0) }];
    const left = p.missing.filter((m) => m !== 'early');
    const points = all ? p.points : p.points.filter((x, i) => !x.done || i < 6);
    return (
        <CentreShell at="beds" title={`First days: ${of.title}`} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5">{p.other && <Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/first-days')}>Theatre and emergency</Button>}<Button quiet onClick={() => router.visit(r.key === 'theatre' ? '/centre/theatre' : '/centre/first-hour')}>{r.key === 'theatre' ? 'To the theatre' : 'To the first hour'}</Button></div>
            <section data-area={r.serious ? 'store' : startStates[r.state].area} className="hero rounded-3xl p-5 lg:p-7"><p className="font-semibold">{startStates[r.state].words}</p><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg break-words">{head.text}</p>
                {r.state === 'live' && now.length > 0 && <p className="mt-2 text-lg"><b>Ask now:</b> {now.join(', ')}</p>}
                <div className="mt-4 flex flex-wrap gap-2.5 empty:hidden">
                    {r.state === 'live' && does !== 'talk' && <Button quiet={r.talked === p.today} icon={MessagesSquare} className="min-h-14 max-sm:w-full" onClick={() => setDoes('talk')}>{r.talked === p.today ? 'Another talk' : 'Write the talk of today'}</Button>}
                    {p.may.run && !lives && p.missing.length === 0 && <Button icon={CirclePlay} className="min-h-14 max-sm:w-full" onClick={() => go(`${base}/begin`)}>It begins now</Button>}
                    {p.may.run && !lives && does !== 'day' && <Button quiet={!!r.goes && !r.late} icon={CalendarDays} className="min-h-14 max-sm:w-full" onClick={() => setDoes('day')}>{r.goes ? 'Move the day' : 'Choose a day'}</Button>}
                </div></section>
            {does === 'talk' && <Card area="support" title="The talk of today" note="A few minutes with the team. Is anything not safe?" className="mt-4"><Talk base={base} onDone={() => setDoes('')} /></Card>}
            {!lives && does === 'day' && <Card area="day" title={r.goes ? 'Move the day' : 'Choose a day'} note="Both leads look at it before that day" className="mt-4"><DayForm p={p} base={base} onDone={() => setDoes('')} /></Card>}
            {lives && <Tiles tiles={[
                { area: 'centres', icon: CalendarDays, value: r.since ? day(r.since).replace(/ \d{4}$/, '') : 'Unknown', label: 'It began' }, { area: r.serious ? 'store' : 'money', icon: ShieldCheck, value: quietWords(p.quiet, r.serious), label: r.serious ? 'Serious point' : 'Since a serious point', note: 'As written in the talks' },
                { area: 'support', icon: MessagesSquare, value: String(r.open), label: 'Points open' }, { area: 'day', icon: HeartHandshake, value: helpWords(p.helps, p.today, 'theatre'), label: 'Beside the team today' },
            ]} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {p.points.length > 0 && <Card area="store" title="What has to change" note="Serious points first. Each stays until somebody writes what was done"><ul className="grid gap-3">{points.map((x) => <Point key={x.id} x={x} base={base} />)}</ul>{!all && points.length < p.points.length && <Button quiet className="mt-3 w-full" onClick={() => setAll(true)}>Show all {p.points.length}</Button>}</Card>}
                {!lives && <Card area="centres" title="What has to be ready" note="Written by your hospital. We propose nothing">{does === 'list' || (p.ready.length === 0 && p.may.run) ? <ReadyForm list={p.ready.map(({ key, words }) => ({ key, words }))} path={`${base}/list`} button="Use this list" onDone={p.ready.length ? () => setDoes('') : undefined} /> : p.ready.length === 0 ? <p>The list is not written yet.</p> : <><div className="grid gap-2">{p.ready.map((l) => <div key={l.key}><Tick on={!!l.done} off={!p.may.run} onFlip={() => go(`${base}/ready`, { ready: l.key, done: !l.done })}>{l.words}</Tick>{l.done && <p className="mt-1 pl-2 text-mute">{l.done.by}, {at(l.done.at)}</p>}</div>)}</div>{p.may.run && <Button quiet className={`${small} mt-3`} onClick={() => setDoes('list')}>Change the list</Button>}</>}</Card>}
                {!lives && <Card area="control" title="The two leads" note={p.leads ? `${p.leads.doctor} for the doctors, ${p.leads.nurse} for the nurses` : 'They are named together with the day'}>
                    {left.length > 0 && <ul className="grid gap-1.5">{left.map((m) => <li key={m} className="flex gap-2.5"><X size={20} aria-hidden className="mt-0.5 shrink-0 text-bad" />{planMissing[m]}</li>)}</ul>}
                    {p.signs.length > 0 && <ul className="mt-3 grid gap-2.5">{p.signs.map((s) => <li key={s.kind} className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="flex flex-wrap items-center gap-1.5"><b className="font-head text-lg">{s.name}</b><Pill area={s.old ? 'day' : 'money'}>{s.old ? 'Something is new since' : 'Counts'}</Pill></p><p className="break-words">{s.words}</p><p className="text-mute">{at(s.at)}</p></li>)}</ul>}
                    {p.may.sign && !mine && !p.missing.includes('list') && !p.missing.includes('ready') && <Sign p={p} base={base} />}
                    <p className="mt-3 text-mute">Two names open nothing. Emergencies go on as they do now.</p>
                </Card>}
                {r.state !== 'over' && <Card area="day" title="Who stands beside the team" note={r.key === 'emergency' ? 'The next 7 days. Empty hours are named, the nights too' : 'The next 7 days'}>
                    <ul className="grid gap-2.5">{days.map((d) => { const here = p.helps.filter((h) => h.day === d); return (
                        <li key={d} className="border-b border-line pb-2.5 last:border-0 last:pb-0"><div className="flex flex-wrap items-baseline justify-between gap-x-3"><b className="font-head">{d === p.today ? 'Today' : day(d).replace(/ \d{4}$/, '')}</b><span className={here.length ? 'text-mute' : 'font-semibold'}>{helpWords(p.helps, d, r.key)}</span></div>
                            {here.map((h) => <p key={h.id} className="flex flex-wrap items-center gap-2"><span className="min-w-0 flex-1 break-words"><b className="num">{clock(h.from)} to {clock(h.until)}</b> {h.who}</span>{p.may.run && <Button quiet icon={X} className={small} aria-label={`Take out ${h.who}, ${day(h.day)} ${clock(h.from)}`} onClick={() => go(`${base}/helps/${h.id}/off`)} />}</p>)}</li>); })}</ul>
                    {p.may.run && (does === 'help' ? <HelpForm p={p} base={base} onDone={() => setDoes('')} /> : <Button quiet icon={UserPlus} className={`${small} mt-3`} onClick={() => setDoes('help')}>Add somebody</Button>)}
                </Card>}
                <ChartCard title={of.many} note="Each day, last 14 days, as written in the program" first="Day" labels={labels} series={many}>{p.chart.many.some((n) => n > 0) ? <ColumnChart label={of.many} labels={labels} series={many} /> : <p>Nothing to count yet.</p>}</ChartCard>
                <ChartCard title={of.minutes} note={`Minutes, half were shorter. ${of.about}. It tells how the work goes, never how good a person is`} first="Day" labels={labels} series={minutes}>{p.chart.minutes.some((n) => n !== null) ? <ColumnChart label={of.minutes} labels={labels} series={minutes} /> : <p>Nothing to count yet.</p>}</ChartCard>
                {p.talks.length > 0 && <Card area="support" title="The talks"><ul className="grid gap-2.5">{p.talks.slice(0, 7).map((t) => <li key={t.id} className="border-b border-line pb-2.5 break-words last:border-0 last:pb-0"><b className="font-head">{day(t.day)}</b><p>{t.words}</p><p className="text-mute">{t.by}, {at(t.at)}</p></li>)}</ul></Card>}
                {p.story.length > 0 && <Card title="What has happened"><ol className="grid gap-2.5">{p.story.map((s, i) => <li key={i} className="border-b border-line pb-2.5 break-words last:border-0 last:pb-0"><b className="font-head text-lg">{startStory[s.kind]}{s.day && `: ${day(s.day)}`}</b>{s.words && <p>{s.words}</p>}<p className="text-mute">{s.by}, {at(s.at)}</p></li>)}</ol></Card>}
            </div>
            {p.may.run && lives && <div className="mt-4 grid gap-3">
                {does === 'over' && <Card area="money" title="The first days are over" note="No talk each day any more. Everything stays readable"><WordsForm path={`${base}/over`} name="words" label="Why are they over?" button="They are over" onDone={() => setDoes('')} /></Card>}
                {does === 'back' && <Card area="store" title="Back to the old way" note="Always possible, and at once. The day and both names are over"><WordsForm path={`${base}/back`} name="words" label="Why does it go back?" button="It goes back" onDone={() => setDoes('')} /></Card>}
                <div className="flex flex-wrap gap-2.5">{r.state === 'live' && does !== 'over' && <Button quiet className={small} onClick={() => setDoes('over')}>The first days are over</Button>}{does !== 'back' && <Button quiet className={small} onClick={() => setDoes('back')}>Back to the old way</Button>}</div>
            </div>}
        </CentreShell>
    );
}
