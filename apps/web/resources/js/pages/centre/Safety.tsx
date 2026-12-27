import type { Area } from '@bwm/design';
import { kindTitle, lookReason, paperKinds, type IncidentRow, type LookFlag, type PaperRow, type SafetyPage } from '@bwm/domain/safety';
import { router, useForm } from '@inertiajs/react';
import { BadgeCheck, Check, CircleAlert, Clock, Eye, FilePlus2, MessageSquareWarning, Plus, ScrollText, ShieldAlert, ShieldCheck, Trash2 } from 'lucide-react';
import { useState, type ChangeEvent } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import { SayWhy } from '@/kit/order';
import type { CentreFrame } from '@/kit/page';
import { IncidentPill, LatePill, LevelPill, NoticeList } from '@/kit/safety';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const left = (n: number): string => (n < 0 ? `Ended ${-n} ${n === -1 ? 'day' : 'days'} ago` : n === 0 ? 'Today is the last day' : `${n} ${n === 1 ? 'day' : 'days'} left`);

function Incidents({ rows, empty }: { rows: IncidentRow[]; empty: string }) {
    return <List rows={rows} id={(i) => i.id} caption="Incidents" empty={empty} columns={[
        { title: 'What', cell: (i) => <span><b className="font-head text-lg break-words">{i.words}</b><span className="block text-mute">Number {i.number}, {kindTitle(i.kind)}, {day(i.day)}</span></span> },
        { title: 'How bad', cell: (i) => <LevelPill level={i.level} /> }, { title: 'State', cell: (i) => <span className="flex flex-wrap gap-1.5"><IncidentPill stage={i.stage} /><LatePill i={i} /></span> },
        { title: '', right: true, cell: (i) => <Button quiet className="!min-h-11" aria-label={`Open incident ${i.number}`} onClick={() => router.visit(`/centre/safety/incidents/${i.id}`)}>Open</Button> },
    ]} />;
}

function Look({ f }: { f: LookFlag }) {
    const [answer, setAnswer] = useState<boolean | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const send = (note: string) => router.post(`/centre/safety/looks/${f.id}`, { fine: answer ?? true, note }, { preserveScroll: true, onStart: () => { setBusy(true); setError(undefined); }, onError: (e) => setError(e.note), onFinish: () => setBusy(false) });
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5">
            <p className="break-words"><b className="font-head text-lg">{f.staff}</b> opened {f.patient ? <>the file of <b>{f.patient.name}</b></> : f.reasons.includes('many') ? <b>{f.looks} files</b> : 'a file'} on {day(f.day)}{f.patient && f.looks > 1 && `, ${f.looks} times`}.</p>
            <p className="mt-2 flex flex-wrap gap-1.5">{f.reasons.map((r) => <Pill key={r} area="day" icon={Eye}>{lookReason(r)}</Pill>)}</p>
            {answer === null ? (f.mayCheck ? <div className="mt-3 flex flex-wrap gap-2.5 max-sm:*:flex-auto"><Button quiet icon={Check} aria-label={`There was a reason: ${f.staff}, ${day(f.day)}`} onClick={() => setAnswer(true)}>There was a reason</Button><Button quiet icon={ShieldAlert} aria-label={`No reason: ${f.staff}, ${day(f.day)}`} onClick={() => setAnswer(false)}>No reason</Button></div> : <p className="mt-2 text-mute">This is your own. Somebody else looks at it.</p>)
                : <div className="mt-3"><SayWhy label={answer ? 'What was the reason?' : 'What did the person say?'} hint="Ask the person first" button={answer ? 'Write it down' : 'Make it an incident'} icon={answer ? Check : ShieldAlert} busy={busy} error={error} onSend={send} onBack={() => setAnswer(null)} /></div>}
        </li>
    );
}

function PaperForm({ team, start, onBack }: { team: { id: string; name: string }[]; start?: PaperRow; onBack: () => void }) {
    const form = useForm({ person: start?.person ?? (start ? '' : (team[0]?.id ?? '')), kind: start?.kind ?? '', title: start && start.kind === 'other' ? start.title : '', number: start?.number ?? '', ends: '' });
    const e = form.errors;
    const on = (key: keyof typeof form.data) => ({ id: `paper-${key}`, value: form.data[key], onChange: (ev: ChangeEvent<HTMLInputElement | HTMLSelectElement>) => { form.setData(key, ev.target.value); form.clearErrors(key); } });
    return (
        <form noValidate className="mb-4 grid gap-4 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(ev) => { ev.preventDefault(); form.post('/centre/safety/papers', { preserveScroll: true, onSuccess: onBack }); }}>
            <Field label="Whose is it?" htmlFor="paper-person" error={e.person}><select {...on('person')} onChange={(ev) => form.setData((d) => ({ ...d, person: ev.target.value, kind: '' }))}><option value="">The centre itself</option>{team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
            <Field label="Which paper?" htmlFor="paper-kind" error={e.kind}><select {...on('kind')}><option value="">Choose</option>{paperKinds(form.data.person ? 'person' : 'centre').map((k) => <option key={k.key} value={k.key}>{k.title}</option>)}</select></Field>
            {form.data.kind === 'other' && <Field label="Name of the paper" htmlFor="paper-title" error={e.title}><input {...on('title')} maxLength={120} autoComplete="off" /></Field>}
            <Field label="Number" htmlFor="paper-number" error={e.number}><input {...on('number')} maxLength={60} autoComplete="off" /></Field>
            <Field label="Last day it is good" htmlFor="paper-ends" error={e.ends}><input {...on('ends')} type="date" /></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:flex-auto"><Button type="submit" icon={Check} disabled={form.processing}>Save</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

export default function Safety({ mayHandle, notices, mine, lead, team, inspections, ...frame }: CentreFrame & SafetyPage & { team: { id: string; name: string }[] }) {
    const [paper, setPaper] = useState<PaperRow | 'new' | null>(null);
    const waits = notices.filter((n) => !n.done).length;
    const n = lead?.numbers;
    const head = waits > 0 ? [`${waits} ${waits === 1 ? 'notice needs' : 'notices need'} an answer`, 'Please read it first. It can be about something you use today.'] : n && n.late > 0 ? [`${n.late} ${n.late === 1 ? 'step is' : 'steps are'} late`, 'Open the incident and finish it, or write why it takes longer.'] : ['Say it when something goes wrong', 'Also when it almost happened. Nobody is punished for telling us.'];
    const paperPill = (p: PaperRow) => <Pill area={({ good: 'money', soon: 'day', ended: 'support' } as Record<PaperRow['state'], Area>)[p.state]} icon={p.state === 'good' ? BadgeCheck : p.state === 'soon' ? Clock : CircleAlert}>{left(p.left)}</Pill>;
    return (
        <CentreShell at="safety" title="Safety" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{head[0]}</h2><p className="mt-1 text-lg">{head[1]}</p></div><Button icon={MessageSquareWarning} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/safety/report')}>Report something</Button></section>
            {n && <Tiles tiles={[
                { area: 'centres', icon: ShieldCheck, value: String(n.open), label: 'Open incidents' }, { area: 'support', icon: Clock, value: String(n.late), label: 'Late steps', note: n.late ? 'Finish these first' : 'All in time' },
                { area: 'day', icon: Eye, value: String(n.looks), label: 'Looks to ask about', note: 'Found each night' }, { area: 'money', icon: ScrollText, value: String(n.papers), label: 'Papers to renew', note: 'Ended, or within 60 days' },
            ]} />}
            {inspections && <div className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e8ecff] p-4"><p className="min-w-56 flex-1"><b>Inspectors.</b> Who may look, what they found, and who repairs it.{inspections.waiting > 0 && ` ${inspections.waiting} ${inspections.waiting === 1 ? 'thing waits' : 'things wait'} for you.`}</p><Button quiet onClick={() => router.visit('/centre/inspections')}>Inspections</Button></div>}
            {notices.length > 0 && <Card area="support" title="Notices" note="From vendors and from HQ" className="mt-4"><NoticeList notices={notices} /></Card>}
            {!mayHandle && <Card title="What you reported" note="Not the ones without a name" className="mt-4"><Incidents rows={mine} empty="Nothing yet." /></Card>}
            {lead && <>
                <Card title="Incidents" note="The worst first" className="mt-4"><Incidents rows={lead.incidents} empty="Nothing was reported yet. That can also mean that people do not dare: tell them it is welcome." /></Card>
                {lead.looks.length > 0 && <Card area="day" title="Ask about these looks" note="Unusual is not wrong. A colleague can be a patient too. Ask the person before you decide." className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{lead.looks.map((f) => <Look key={f.id} f={f} />)}</ul></Card>}
                <Card area="money" title="Registrations and licences" note="We remind you 60, 30 and 7 days before. Only for handing out medicine it must be there and not have ended. All else you decide." className="mt-4" action={paper === null ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setPaper('new')}>Add</Button> : undefined}>
                    {paper !== null && <PaperForm key={paper === 'new' ? 'new' : paper.id} team={team} start={paper === 'new' ? undefined : paper} onBack={() => setPaper(null)} />}
                    <List rows={lead.papers} id={(p) => p.id} caption="Registrations and licences" empty="Nothing yet. Add the registration of each doctor and nurse first." columns={[
                        { title: 'Paper', cell: (p) => <span><b className="font-head text-lg break-words">{p.title}</b><span className="block text-mute break-words">{p.who ?? 'The centre'}, number {p.number}</span></span> }, { title: 'Last day', cell: (p) => day(p.ends) }, { title: 'Left', cell: paperPill },
                        { title: '', right: true, cell: (p) => <span className="flex justify-end gap-2"><Button quiet icon={FilePlus2} className="!min-h-11" aria-label={`New one for ${p.title}, ${p.who ?? 'the centre'}`} onClick={() => setPaper(p)}>New one</Button><Button quiet className="!min-h-11 !px-3" aria-label={`Take ${p.title} of ${p.who ?? 'the centre'} off the list`} onClick={() => router.delete(`/centre/safety/papers/${p.id}`, { preserveScroll: true })}><Trash2 size={19} aria-hidden /></Button></span> },
                    ]} />
                </Card>
                {lead.incidents.length > 0 && <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <ChartCard title="Reported per month" note="Many near misses and little harm is a good sign: people tell" first="Month" labels={lead.months.labels} series={[{ name: 'No harm', values: lead.months.almost }, { name: 'With harm', values: lead.months.harm }]}><ColumnChart label="Reported per month" labels={lead.months.labels} series={[{ name: 'No harm', values: lead.months.almost }, { name: 'With harm', values: lead.months.harm }]} /></ChartCard>
                    <Card title="What it was about" note="Last 6 months"><BarList rows={lead.kinds} /></Card>
                </div>}
            </>}
        </CentreShell>
    );
}
