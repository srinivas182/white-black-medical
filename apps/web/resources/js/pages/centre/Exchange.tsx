import { land } from '@bwm/domain/place';
import { kinds as allKinds, kindWords, systemSays, whatWords, whyOf, type ExchangeBoard, type ExchangeKind } from '@bwm/domain/exchange';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BookOpen, CircleAlert, Eye, Plus, ShieldCheck, Waypoints } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { Kinds } from '@/kit/exchange';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

/** Lets a system in. The words "why" are what each patient reads before the yes. */
function New({ today, onBack }: { today: string; onBack: () => void }) {
    const form = useForm({ name: '', company: '', why: '', contact: '', kinds: ['measured', 'allergies'] as ExchangeKind[], until: '', agreed_on: '', here: false });
    const errors = form.errors as Record<string, string | undefined>;
    const text = (k: 'name' | 'company' | 'why' | 'contact', label: string, unit: string, max: number) => <Field label={label} unit={unit} htmlFor={`new-${k}`} error={errors[k]}><input id={`new-${k}`} maxLength={max} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <Card area="setup" title="Let a system in" note="First sign an agreement with them. We do not make it for you" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/exchange', { onSuccess: (p) => { if (taken(p)) onBack(); } }); }}>
                <div className="grid gap-4 sm:grid-cols-2">{text('name', 'Name of the system', 'as patients know it', 80)}{text('company', 'Who runs it', 'company or hospital', 120)}</div>
                {text('why', 'Why do they need it?', 'one sentence, patients read it', 200)}
                <Kinds label="What may they read at most?" offers={allKinds} value={form.data.kinds} onChange={(k) => { form.setData('kinds', k); form.clearErrors(); }} />
                {wrong(errors.kinds ?? errors['kinds.0'])}
                <div className="grid gap-4 sm:grid-cols-3"><Field label="Agreement signed on" htmlFor="new-agreed" error={errors.agreed_on}><input id="new-agreed" type="date" max={today} value={form.data.agreed_on} onChange={(e) => { form.setData('agreed_on', e.target.value); form.clearErrors('agreed_on'); }} /></Field>
                    <Field label="Last day" unit="at most 12 months" htmlFor="new-until" error={errors.until}><input id="new-until" type="date" min={today} value={form.data.until} onChange={(e) => { form.setData('until', e.target.value); form.clearErrors('until'); }} /></Field>
                    {text('contact', 'Whom do you call?', 'name and phone', 160)}</div>
                <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className="mt-0.5 !size-6 !min-h-0 shrink-0" checked={form.data.here} onChange={(e) => { form.setData('here', e.target.checked); form.clearErrors('here'); }} /><span>They keep the data in {land().title}. The agreement says so</span></label>
                {wrong(errors.here)}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button type="submit" className="min-h-14 max-sm:flex-1" disabled={form.processing}>Let it in</Button></div>
            </form>
        </Card>
    );
}

/** Which other systems read here, how much, and what they did not get. */
export default function Exchange({ board: b, ...frame }: CentreFrame & { board: ExchangeBoard }) {
    const [add, setAdd] = useState(false);
    const open = b.systems.filter((s) => s.state === 'on').length;
    const n = b.numbers;
    const series = [{ name: 'Read', values: b.days.read }, { name: 'Refused', values: b.days.refused }];
    return (
        <CentreShell at="settings" title="Other systems" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/integrations')}>Integrations</Button><Button quiet icon={BookOpen} onClick={() => router.visit('/centre/exchange/example')}>See what goes out</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{open === 0 ? 'No other system reads here' : `${open} ${open === 1 ? 'system' : 'systems'} can read here`}</h2><p className="mt-1 text-lg">Only patients who said yes, only what they ticked, only until the last day. They can read, never write.</p></div>
                {!add && <Button icon={Plus} className="max-sm:w-full" onClick={() => setAdd(true)}>Let a system in</Button>}
            </section>
            {add && <New today={b.today} onBack={() => setAdd(false)} />}
            <Tiles tiles={[{ area: 'setup', icon: Waypoints, value: String(open), label: 'Systems' }, { area: 'money', icon: ShieldCheck, value: String(n.people), label: 'Patients who said yes' }, { area: 'centres', icon: Eye, value: String(n.read), label: 'Times read', note: '14 days' }, { area: 'support', icon: CircleAlert, value: String(n.refused), label: 'Refused', note: n.slow ? `14 days. ${n.slow} answers were slow` : '14 days' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">{b.systems.map((s) => { const says = systemSays(s); return (
                <section key={s.id} aria-label={s.name} className="grid gap-2.5 rounded-3xl border-[1.5px] border-line bg-white p-4 sm:p-5"><div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><h2 className="text-2xl break-words">{s.name}</h2><p className="text-mute break-words">{s.company}</p></div><Pill area={says.area}>{says.words}</Pill></div>
                    <p>{s.kinds.map((k) => kindWords[k].title).join(', ')}</p><p><b>{s.people}</b> {s.people === 1 ? 'patient' : 'patients'} said yes. {s.readAt ? `Last read ${when(s.readAt)}` : 'Never read'}. {s.state === 'on' && `Until ${day(s.until)}.`}</p>
                    <Button quiet className="sm:justify-self-start" aria-label={`Open ${s.name}`} onClick={() => router.visit(`/centre/exchange/${s.id}`)}>Open</Button></section>); })}</div>
            {b.systems.length > 0 && <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Read and refused" note="Last 14 days" first="Day" labels={b.days.labels} series={series}><ColumnChart label="Read and refused" labels={b.days.labels} series={series} /></ChartCard>
                <Card title="What they read" note="14 days">{b.kinds.length ? <BarList rows={b.kinds.map((k) => ({ name: whatWords[k.what], value: k.many }))} /> : <p>Nothing yet.</p>}</Card>
                <Card title="Why they got nothing" note="14 days, with what to do">{b.why.length ? <ul className="grid gap-2.5">{b.why.map((w) => <li key={w.why} className="border-b border-line pb-2 last:border-0"><b>{w.many} × {whyOf(w.why).title}</b><span className="block text-mute">{whyOf(w.why).todo}</span></li>)}</ul> : <p>Every question got an answer.</p>}</Card>
                <Card title="What never goes out" note="Also not with a yes"><ul className="grid gap-1.5"><li>HIV tests and other tests with rules of their own</li><li>Results that no doctor has shown to the patient</li><li>Notes that are closed, and counselling</li><li>Anything about a patient from 12 to 17 years</li><li>ID numbers, addresses, phone numbers and money</li></ul></Card>
            </div>}
        </CentreShell>
    );
}
