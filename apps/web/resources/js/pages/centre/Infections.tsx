import { fromWords, infectionStart, reportWords, usualWords, whoWords, type InfectionBoard, type InfectionKindLine, type InfectionRow } from '@bwm/domain/quality';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BellRing, Bug, Check, CircleAlert, ClipboardList, Clock, ExternalLink, House, Pencil, Plus, Send, ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { TaskForm } from '@/kit/quality';
import { Chips, small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const box = '!min-h-0 size-6 shrink-0 accent-[var(--k)]';
const Official = ({ link }: { link: string }) => <a href={link} target="_blank" rel="noopener noreferrer" className="inline-flex min-h-11 items-center gap-1.5 font-semibold underline underline-offset-4">Official list and app of the NICD<ExternalLink size={16} aria-hidden /></a>;

function Kind({ old, link, onDone }: { old?: InfectionKindLine; link: string; onDone: () => void }) {
    const form = useForm({ name: old?.name ?? '', least: String(old?.least ?? infectionStart.least), days: String(old?.days ?? infectionStart.days), report: String(old?.report ?? ''), looked: false, active: old?.active ?? true });
    const e = form.errors;
    return (
        <form noValidate className="mb-4 grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(ev) => { ev.preventDefault(); const go = { preserveScroll: true, onSuccess: (p: { props: Record<string, unknown> }) => { if (taken(p)) onDone(); } }; if (old) form.put(`/centre/infections/kinds/${old.id}`, go); else form.post('/centre/infections/kinds', go); }}>
            <div className="sm:col-span-2"><Field label="Name" unit="as your team says it" htmlFor="k-name" error={e.name}><input id="k-name" autoComplete="off" maxLength={80} value={form.data.name} onChange={(ev) => { form.setData('name', ev.target.value); form.clearErrors('name'); }} /></Field></div>
            <Field label="Tell us from so many on" htmlFor="k-least" error={e.least}><input id="k-least" inputMode="numeric" value={form.data.least} onChange={(ev) => form.setData('least', ev.target.value)} /></Field>
            <Field label="Within so many days" htmlFor="k-days" error={e.days}><input id="k-days" inputMode="numeric" value={form.data.days} onChange={(ev) => form.setData('days', ev.target.value)} /></Field>
            <div className="sm:col-span-2"><Chips label="Has it to be reported?" options={Object.entries(reportWords).sort((a, b) => Number(a[0]) - Number(b[0]))} value={form.data.report} onPick={(v) => { form.setData('report', v); form.clearErrors('report'); }} error={e.report} /><Official link={link} /></div>
            <label className="flex min-h-12 cursor-pointer items-center gap-3 sm:col-span-2"><input type="checkbox" className={box} checked={form.data.looked} onChange={(ev) => { form.setData('looked', ev.target.checked); form.clearErrors('looked'); }} /><span>I have looked at the official list today.</span></label>
            {e.looked && <p role="alert" className="font-semibold text-bad sm:col-span-2">{e.looked}</p>}
            {old && <label className="flex min-h-12 cursor-pointer items-center gap-3 sm:col-span-2"><input type="checkbox" className={box} checked={form.data.active} onChange={(ev) => form.setData('active', ev.target.checked)} /><span>We watch this one</span></label>}
            <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:flex-auto"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save</Button></div>
        </form>
    );
}

function Add({ b, chosen, onDone }: { b: InfectionBoard; chosen: { name: string; number: number } | null; onDone: () => void }) {
    const form = useForm({ key: crypto.randomUUID(), kind: '', who: 'patient' as 'patient' | 'staff' | 'visitor', file: chosen ? String(chosen.number) : '', began: b.today, sure: '' as '' | '1' | '0', from: '' as '' | 'here' | 'outside' | 'unknown', place: '', apart: false, words: '' });
    const e = form.errors;
    return (
        <Card area="store" title="Put somebody on the list" className="mt-4">
            <form noValidate className="grid gap-4 sm:grid-cols-2" onSubmit={(ev) => { ev.preventDefault(); form.post('/centre/infections', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <Field label="Which infection?" htmlFor="i-kind" error={e.kind}><select id="i-kind" value={form.data.kind} onChange={(ev) => { form.setData('kind', ev.target.value); form.clearErrors('kind'); }}><option value="">Choose</option>{b.kinds.filter((k) => k.active).map((k) => <option key={k.id} value={k.id}>{k.name}</option>)}</select></Field>
                <Field label="When did it begin?" htmlFor="i-began" error={e.began}><input id="i-began" type="date" max={b.today} value={form.data.began} onChange={(ev) => { form.setData('began', ev.target.value); form.clearErrors('began'); }} /></Field>
                <Chips label="Who has it?" options={Object.entries(whoWords) as ['patient' | 'staff' | 'visitor', string][]} value={form.data.who} onPick={(v) => form.setData('who', v)} error={e.who} />
                {form.data.who === 'patient' ? <Field label="Number of the file" unit={chosen && String(chosen.number) === form.data.file ? chosen.name : undefined} htmlFor="i-file" error={e.file}><input id="i-file" inputMode="numeric" autoComplete="off" value={form.data.file} onChange={(ev) => { form.setData('file', ev.target.value.replace(/\D/g, '')); form.clearErrors('file'); }} /></Field> : <p className="self-center rounded-2xl bg-k-tint p-3.5">We keep no name of a colleague or visitor. Do not write it below.</p>}
                <Chips label="Has a doctor or a laboratory said so?" options={[['1', 'Yes'], ['0', 'We think so']]} value={form.data.sure} onPick={(v) => { form.setData('sure', v); form.clearErrors('sure'); }} error={e.sure} />
                <Chips label="Where did it come from?" options={Object.entries(fromWords) as ['here' | 'outside' | 'unknown', string][]} value={form.data.from} onPick={(v) => { form.setData('from', v); form.clearErrors('from'); }} error={e.from} />
                <Field label="Room or place" unit="if it matters" htmlFor="i-place" error={e.place}><input id="i-place" autoComplete="off" maxLength={60} value={form.data.place} onChange={(ev) => form.setData('place', ev.target.value)} /></Field>
                <Field label="Anything to add?" htmlFor="i-words" error={e.words}><input id="i-words" autoComplete="off" maxLength={500} value={form.data.words} onChange={(ev) => form.setData('words', ev.target.value)} /></Field>
                <label className="flex min-h-12 cursor-pointer items-center gap-3 sm:col-span-2"><input type="checkbox" className={box} checked={form.data.apart} onChange={(ev) => form.setData('apart', ev.target.checked)} /><span>Keep away from other patients. The care team sees it in the file.</span></label>
                <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:flex-auto"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Plus} disabled={form.processing}>Put on the list</Button></div>
            </form>
        </Card>
    );
}

function Row({ r, link }: { r: InfectionRow; link: string }) {
    const [open, setOpen] = useState<'report' | 'end' | null>(null);
    const form = useForm({ number: '', sent: false });
    const waits = r.report && !r.report.done && !r.wrong;
    return (
        <li data-testid="infection" className={`rounded-2xl border-[1.5px] p-3.5 ${waits ? 'border-warn bg-[#fffaf0]' : 'border-line'} ${r.over ? 'text-mute' : ''}`}>
            <div className="flex flex-wrap items-center gap-2"><b className="min-w-36 flex-1 font-head text-lg break-words">{r.who === 'patient' ? r.name : whoWords[r.who]}</b>{r.apart && <Pill area="support" icon={ShieldAlert}>Keep apart</Pill>}{r.wrong ? <Pill area="setup">Was something else</Pill> : r.over ? <Pill area="money" icon={Check}>Over</Pill> : <Pill area={r.sure ? 'store' : 'day'}>{r.sure ? 'Sure' : 'We think so'}</Pill>}</div>
            <p className="break-words"><b>{r.kind}</b>, since {day(r.began)}{r.place && `, ${r.place}`}. {fromWords[r.from]}.</p>
            {r.words && <p className="mt-1 break-words">{r.words}</p>}<p className="mt-1 text-mute">Written down by {r.by}</p>
            {r.report?.done && <p className="mt-1.5 flex items-start gap-1.5"><Check size={18} aria-hidden className="mt-0.5 shrink-0" />Reported by {r.report.done.by}, {day(r.report.done.at)}{r.report.done.number && `, number ${r.report.done.number}`}</p>}
            {waits && <p className={`mt-1.5 flex items-start gap-1.5 font-semibold ${r.report!.late ? 'text-bad' : ''}`}><Clock size={18} aria-hidden className="mt-0.5 shrink-0" />{r.report!.late ? 'Late. It had to be reported until' : 'Report it until'} {r.report!.until}</p>}
            {open === 'report' && <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(ev) => { ev.preventDefault(); form.post(`/centre/infections/${r.id}/reported`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOpen(null); } }); }}><p>We do not send anything. Report it on the official page or in the app, then come back.</p><Official link={link} /><Field label="Number you got" unit="if there is one" htmlFor={`n-${r.id}`} error={form.errors.number}><input id={`n-${r.id}`} autoComplete="off" maxLength={60} value={form.data.number} onChange={(ev) => form.setData('number', ev.target.value)} /></Field><label className="flex min-h-12 cursor-pointer items-center gap-3"><input type="checkbox" className={box} checked={form.data.sent} onChange={(ev) => { form.setData('sent', ev.target.checked); form.clearErrors(); }} /><span>I have reported it there.</span></label>{form.errors.sent && <p role="alert" className="font-semibold text-bad">{form.errors.sent}</p>}<div className="flex flex-wrap gap-2.5 max-sm:*:flex-auto"><Button quiet onClick={() => setOpen(null)}>Back</Button><Button type="submit" icon={Send} disabled={form.processing}>Write it down</Button></div></form>}
            {open === 'end' && <div className="mt-3 flex flex-wrap items-center gap-2.5 rounded-2xl bg-k-tint p-4 max-sm:*:flex-auto"><Button quiet onClick={() => setOpen(null)}>Back</Button><Button quiet onClick={() => router.post(`/centre/infections/${r.id}/end`, { wrong: true }, { preserveScroll: true, onSuccess: () => setOpen(null) })}>It was something else</Button><Button icon={Check} onClick={() => router.post(`/centre/infections/${r.id}/end`, { wrong: false }, { preserveScroll: true, onSuccess: () => setOpen(null) })}>It is over</Button></div>}
            {open === null && (waits || !r.over) && <div className="mt-2.5 flex flex-wrap gap-2">{waits && <Button className={small} icon={Send} aria-label={`Report ${r.kind}, ${r.name || whoWords[r.who]}`} onClick={() => setOpen('report')}>Report it</Button>}{!r.over && <Button quiet className={small} aria-label={`Close ${r.kind}, ${r.name || whoWords[r.who]}`} onClick={() => setOpen('end')}>Close</Button>}{r.patient && <Button quiet className={small} aria-label={`File of ${r.name}`} onClick={() => router.visit(`/centre/patients/${r.patient}`)}>File</Button>}</div>}
        </li>
    );
}

export default function Infections({ board: b, chosen, ...frame }: CentreFrame & { board: InfectionBoard; chosen: { id: string; name: string; number: number } | null }) {
    const [adding, setAdding] = useState(chosen !== null && b.sees);
    const [kind, setKind] = useState<InfectionKindLine | 'new' | null>(null);
    const [alarm, setAlarm] = useState<{ id: string; how: 'task' | 'close' } | null>(null);
    const active = b.kinds.filter((k) => k.active);
    const open = b.alarms.filter((a) => !a.over);
    const series = [{ name: 'Probably here', values: b.weeks.here }, { name: 'Outside or not known', values: b.weeks.other }];
    return (
        <CentreShell at="quality" title="Infections" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/quality')}>Quality</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{open.length ? 'More than usual' : b.numbers.open ? `${b.numbers.open} on the list` : 'Nobody on the list'}</h2><p className="mt-1 text-lg">{open.length ? 'What do they have in common? A room, a day, the same tools, the same medicine?' : 'We only count what your team writes down. An empty list does not mean that there is nothing.'}</p></div>{b.sees && active.length > 0 && !adding && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdding(true)}>Put on the list</Button>}</section>
            <Tiles tiles={[
                { area: 'store', icon: Bug, value: String(b.numbers.open), label: 'Now' }, { area: 'support', icon: ShieldAlert, value: String(b.numbers.apart), label: 'Keep apart' }, { area: 'day', icon: House, value: String(b.numbers.here), label: 'Probably got it here' }, { area: 'control', icon: Send, value: String(b.numbers.report), label: 'To report', note: b.numbers.report ? 'To the authority' : 'Nothing waits' },
            ]} />
            {adding && <Add b={b} chosen={chosen} onDone={() => setAdding(false)} />}
            {b.alarms.length > 0 && <Card area="support" title="More than usual" note="A sum, not a proof. A person has to look" className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{b.alarms.map((a) => (
                <li key={a.id} data-testid="alarm" className={`rounded-2xl border-[1.5px] p-3.5 ${a.over ? 'border-line' : 'border-bad'}`}>
                    <div className="flex flex-wrap items-center gap-2"><b className="min-w-32 flex-1 font-head text-lg break-words">{a.kind}</b>{a.over ? <Pill area="money" icon={Check}>Closed</Pill> : <Pill area="support" icon={BellRing}>Open</Pill>}</div><p>{a.count} when it began, {day(a.at)}. Usual: {usualWords(a.usual)}.</p>
                    {a.over && <p className="mt-1 break-words">{a.over.words}<span className="block text-mute">{a.over.by}, {day(a.over.at)}</span></p>}
                    {!a.over && b.setUp && (alarm?.id === a.id ? (alarm.how === 'task' ? <TaskForm team={b.team} about={{ about: 'alarm', of: a.id }} onDone={() => setAlarm(null)} /> : <WordsForm path={`/centre/infections/alarms/${a.id}`} name="words" label="What did you find and do?" button="Close it" onDone={() => setAlarm(null)} />) : <div className="mt-2.5 flex flex-wrap gap-2"><Button className={small} icon={ClipboardList} aria-label={`Give a task about ${a.kind}`} onClick={() => setAlarm({ id: a.id, how: 'task' })}>Give a task</Button><Button quiet className={small} aria-label={`Close the warning about ${a.kind}`} onClick={() => setAlarm({ id: a.id, how: 'close' })}>Close</Button></div>)}
                </li>))}</ul></Card>}
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.4fr_1fr]">
                <Card title="The list" note="Open ones, and what was closed in the last 30 days">{!b.sees ? <p>You see the numbers. Who it is, only the care team and the quality lead see.</p> : b.rows.length ? <ul className="grid gap-3">{b.rows.map((r) => <Row key={r.id} r={r} link={b.link} />)}</ul> : <p>Nobody.</p>}</Card>
                <div className="grid gap-4">
                    <Card title="What we watch" note="Your own list, from your doctor or quality lead" action={b.setUp && kind === null ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setKind('new')}>Add</Button> : undefined}>
                        {kind !== null && <Kind key={kind === 'new' ? 'new' : kind.id} old={kind === 'new' ? undefined : kind} link={b.link} onDone={() => setKind(null)} />}
                        {b.kinds.length ? <ul className="grid gap-2.5">{b.kinds.map((k) => (
                            <li key={k.id} data-testid="kind" className={`flex flex-wrap items-center gap-2 border-b border-line pb-2.5 last:border-0 ${k.active ? '' : 'text-mute'}`}><span className="min-w-40 flex-1 break-words"><b className="block">{k.name}</b><span className="text-mute">{k.active ? `${k.now} in ${k.days} days, usual ${usualWords(k.usual)}` : 'Not watched any more'}{k.report > 0 && `. To report ${reportWords[k.report]!.toLowerCase()}`}</span></span>{k.active && k.more && <Pill area="support" icon={CircleAlert}>More</Pill>}{b.setUp && <Button quiet className="!min-h-11 !px-3" aria-label={`Change ${k.name}`} onClick={() => setKind(k)}><Pencil size={18} aria-hidden /></Button>}</li>
                        ))}</ul> : <p>{b.setUp ? 'Nothing yet. We deliver no list: ask your doctor which ones matter here.' : 'Nothing yet. The quality lead or the manager makes this list.'}</p>}
                        <Official link={b.link} />
                    </Card>
                    <ChartCard title="Per week" note="When it began, last 12 weeks" first="Week from" labels={b.weeks.labels} series={series}><ColumnChart label="Infections per week" labels={b.weeks.labels} series={series} /></ChartCard>
                    {b.places.length > 0 && <Card title="Where" note="Last 12 weeks"><BarList rows={b.places} /></Card>}
                </div>
            </div>
        </CentreShell>
    );
}
