import { newKey } from '@bwm/domain/bill';
import { labRules, tubes, type LabPlace, type LabTest, type SampleRow } from '@bwm/domain/lab';
import type { WorkRow } from '@bwm/domain/lab-results';
import type { SpecialPatient } from '@bwm/domain/specialists';
import { router, useForm } from '@inertiajs/react';
import { CircleAlert, Syringe } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Letters } from '@/kit/results';
import { NothingYet, StatePill, TubeWords, when } from '@/kit/lab';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { Chips, PatientHero, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Order { id: string; number: number; at: string; reason: string; urgent: boolean; samples: SampleRow[] }
interface File { patient: SpecialPatient; unchecked: boolean; may: { order: boolean; take: boolean }; orders: Order[]; labs: LabPlace[]; tests: LabTest[] }

function OrderForm({ f, doubts }: { f: File; doubts: string[] }) {
    const form = useForm({ key: newKey(), tests: [] as string[], reason: '', urgent: false as boolean, in_app: false as boolean, by: '' as '' | 'patient' | 'parent' | 'carer', who: '', sure: false as boolean, talked: false as boolean });
    const careful = f.tests.filter((t) => t.careful && form.data.tests.includes(t.id));
    const [find, setFind] = useState('');
    const errors = form.errors as Record<string, string | undefined>;
    const picked = f.tests.filter((t) => form.data.tests.includes(t.id));
    const out = [...new Set(picked.map((t) => f.labs.find((l) => l.id === t.labId)).filter((l) => l && !l.own).map((l) => l!.name))];
    const cups = [...new Map(picked.map((t) => [t.alone ? t.id : `${t.labId}:${t.tube}:${t.keep}`, t])).values()];
    const before = [...new Set(picked.map((t) => t.prepare).filter(Boolean))];
    const toggle = (id: string) => { form.setData((d) => ({ ...d, sure: false, tests: d.tests.includes(id) ? d.tests.filter((t) => t !== id) : [...d.tests, id] })); form.clearErrors('tests'); };
    const send = (sure: boolean) => { form.transform((d) => ({ ...d, sure, by: d.by || null })); form.post(`/centre/tests/patients/${f.patient.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.reset(); window.scrollTo(0, 0); } }); };
    return (
        <Card area="money" title="Order tests" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); send(false); }}>
                {f.tests.length > 12 && <Field label="Find a test" htmlFor="find-test"><input id="find-test" value={find} onChange={(e) => setFind(e.target.value)} /></Field>}
                <fieldset><legend className="mb-1.5 font-semibold">Which tests?</legend><div className="flex flex-wrap gap-2">{f.tests.filter((t) => t.name.toLowerCase().includes(find.trim().toLowerCase()) || form.data.tests.includes(t.id)).map((t) => <button key={t.id} type="button" aria-pressed={form.data.tests.includes(t.id)} className={chip(form.data.tests.includes(t.id))} onClick={() => toggle(t.id)}>{t.name}</button>)}</div>{wrong(errors.tests)}</fieldset>
                {picked.length > 0 && <div className="rounded-2xl bg-k-tint p-3.5"><p><b>{cups.length} {cups.length === 1 ? 'tube' : 'tubes'}:</b> {cups.map((t) => tubes[t.tube].toLowerCase()).join(', ')}</p>{before.map((b) => <p key={b}><b>Tell the patient:</b> {b}</p>)}</div>}
                <Field label="Why?" unit="the laboratory reads it" htmlFor="reason" error={errors.reason}><input id="reason" maxLength={300} autoComplete="off" value={form.data.reason} onChange={(e) => { form.setData('reason', e.target.value); form.clearErrors('reason'); }} /></Field>
                {out.length > 0 && <div className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5">
                    <p>Name, birth date and sample go to <b>{out.join(' and ')}</b>. Say what is tested and why, and ask.</p>
                    <Chips label="Who said yes?" options={[['patient', 'The patient'], ['parent', 'A parent or guardian'], ['carer', 'Somebody else who may']]} value={form.data.by} onPick={(k) => { form.setData('by', k); form.clearErrors('by'); }} error={errors.by} />
                    {form.data.by && form.data.by !== 'patient' && <Field label="Name of who said yes" htmlFor="yes-who" error={errors.who}><input id="yes-who" maxLength={80} autoComplete="off" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors('who'); }} /></Field>}
                </div>}
                {careful.length > 0 && <div className="rounded-2xl bg-[#fff1cf] p-3.5"><p><b>{careful.map((t) => t.name).join(', ')} has rules of its own.</b> Talk alone: what is tested, what each answer means, and that no is fine too. It does not go into the app.</p><label className="mt-2 flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.talked} onChange={(e) => { form.setData('talked', e.target.checked); form.clearErrors('talked'); }} className="!size-6 !min-h-0 shrink-0" />We have talked alone, and the patient said yes to this test</label>{wrong(errors.talked)}</div>}
                <div className="grid gap-1"><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.urgent} onChange={(e) => form.setData('urgent', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />Urgent. Also call the laboratory</label>
                    {f.patient.inApp && <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.in_app} onChange={(e) => form.setData('in_app', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />Show the names of the tests in the app. Ask first who else sees the phone</label>}{wrong(errors.in_app)}</div>
                {doubts.length > 0 && <div role="alert" className="rounded-2xl bg-[#fff1cf] p-4"><ul>{doubts.map((d) => <li key={d}>{d}</li>)}</ul><Button className="mt-3" onClick={() => send(true)} disabled={form.processing}>It is needed again</Button></div>}
                <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing}>Order</Button>
            </form>
        </Card>
    );
}

export default function TestsPatient({ file: f, doubts, results, ...frame }: CentreFrame & { file: File; doubts: string[]; results: WorkRow[] }) {
    const all = f.orders.flatMap((o) => o.samples);
    const wait = all.filter((s) => s.state === 'wait' || s.state === 'label').length;
    return (
        <CentreShell at="tests" title="Tests" frame={frame}>
            <PatientHero p={f.patient} text={wait ? `${wait} ${wait === 1 ? 'tube has' : 'tubes have'} to be taken.` : 'Nothing has to be taken now.'}>{wait > 0 && f.may.take && <Button icon={Syringe} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/tests/take/${f.patient.id}`)}>Take the samples</Button>}</PatientHero>
            {results.length > 0 && <Card area="money" title="Results" note="New ones first" className="mt-4"><Letters rows={results} name={false} /></Card>}
            {f.may.order && (f.unchecked ? <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>First check who this is.</b> The label carries this name. Open the file of the patient.</p> : f.tests.length ? <OrderForm f={f} doubts={doubts} /> : <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>The list of tests is empty.</b> The owner, a practice manager or the laboratory fills it in under Tests.</p>)}
            <Card title="Orders" note={`A test within ${labRules.repeatDays} days asks for a second look`} className="mt-4">{f.orders.length ? <ul className="grid gap-3">{f.orders.map((o) => <li key={o.id} className="rounded-2xl border-[1.5px] border-line p-3.5">
                <p><b className="font-head text-lg">Order {o.number}</b> {o.urgent && <Pill area="support" icon={CircleAlert}>Urgent</Pill>}<span className="block text-mute break-words">{when(o.at)}, {o.samples[0]?.by}. {o.reason}</span></p>
                <ul className="mt-3 grid gap-2.5">{o.samples.map((s) => <li key={s.id} className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-2.5"><TubeWords s={s} /><span className="flex items-center gap-2.5"><StatePill s={s} /><Button quiet className={small} aria-label={`Open ${s.tests.join(', ')}`} onClick={() => router.visit(`/centre/tests/samples/${s.id}`)}>Open</Button></span></li>)}</ul>
            </li>)}</ul> : <NothingYet>No tests yet.</NothingYet>}</Card>
        </CentreShell>
    );
}
