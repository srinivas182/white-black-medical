import { newKey } from '@bwm/domain/bill';
import { imageKinds, imageRules, type ImageExam, type ImageKind, type ImageRow } from '@bwm/domain/imaging';
import type { SpecialPatient } from '@bwm/domain/specialists';
import { router, useForm } from '@inertiajs/react';
import { CentreShell } from '@/kit/CentreShell';
import { Doubts, ImageStatePill, when } from '@/kit/imaging';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { Chips, PatientHero, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

interface File { patient: SpecialPatient; unchecked: boolean; exams: ImageExam[]; may: { order: boolean; self: boolean }; orders: ImageRow[] }

function Order({ f, doubts }: { f: File; doubts: string[] }) {
    const form = useForm({ key: newKey(), kind: '' as ImageKind | '', exam: '', side: '' as '' | 'left' | 'right' | 'both', reason: '', urgent: false as boolean, from: '', fromNumber: '', sure: false as boolean });
    const kinds = [...new Set(f.exams.map((e) => e.kind))];
    const kind = form.data.kind || (kinds.length === 1 ? kinds[0]! : '');
    const exam = f.exams.find((e) => e.id === form.data.exam);
    const send = (sure: boolean) => { form.transform((d) => ({ ...d, sure, side: d.side || null })); form.post(`/centre/imaging/patients/${f.patient.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.setData({ key: newKey(), kind: '', exam: '', side: '', reason: '', urgent: false, from: '', fromNumber: '', sure: false }); window.scrollTo(0, 0); } }); };
    return (
        <Card area="money" title="Order a picture" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); send(false); }}>
                {kinds.length > 1 && <fieldset><legend className="mb-1.5 font-semibold">Which machine?</legend><div className="flex flex-wrap gap-2">{kinds.map((k) => <button key={k} type="button" aria-pressed={kind === k} onClick={() => form.setData((d) => ({ ...d, kind: k, exam: '', side: '' }))} className={chip(kind === k)}>{imageKinds[k].title}</button>)}</div></fieldset>}
                {kind && <fieldset><legend className="mb-1.5 font-semibold">What?</legend><div className="flex flex-wrap gap-2">{f.exams.filter((e) => e.kind === kind).map((e) => <button key={e.id} type="button" aria-pressed={form.data.exam === e.id} onClick={() => { form.setData((d) => ({ ...d, exam: e.id, side: '' })); form.clearErrors(); }} className={chip(form.data.exam === e.id)}>{e.name}</button>)}</div></fieldset>}
                {wrong(form.errors.exam)}
                {exam?.sided && <Chips label="Which side?" options={[['left', 'Left'], ['right', 'Right'], ['both', 'Both']]} value={form.data.side} onPick={(k) => { form.setData('side', k); form.clearErrors('side'); }} error={form.errors.side} />}
                {exam?.prepare && <p className="rounded-2xl bg-k-tint p-3.5"><b>Tell the patient:</b> {exam.prepare}</p>}
                <Field label="Why, and what do you want to know?" htmlFor="reason" error={form.errors.reason}><input id="reason" maxLength={300} autoComplete="off" value={form.data.reason} onChange={(e) => { form.setData('reason', e.target.value); form.clearErrors('reason'); }} /></Field>
                {!f.may.self && <div className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><p>Only a doctor or another registered person may ask for a picture. Copy it from the letter.</p><div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Who asks for it?" htmlFor="from" error={form.errors.from}><input id="from" maxLength={80} autoComplete="off" value={form.data.from} onChange={(e) => { form.setData('from', e.target.value); form.clearErrors('from'); }} /></Field>
                    <Field label="Practice or HPCSA number" htmlFor="number" error={form.errors.fromNumber}><input id="number" maxLength={30} autoComplete="off" value={form.data.fromNumber} onChange={(e) => { form.setData('fromNumber', e.target.value); form.clearErrors('fromNumber'); }} /></Field></div></div>}
                <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.urgent} onChange={(e) => form.setData('urgent', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />Urgent. Also call the machine room</label>
                {doubts.length > 0 && <div role="alert" className="rounded-2xl bg-[#fff1cf] p-4"><Doubts doubts={doubts} /><Button className="mt-3" onClick={() => send(true)} disabled={form.processing}>It is needed again</Button></div>}
                <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing}>Order</Button>
            </form>
        </Card>
    );
}

export default function ImagingPatient({ file: f, doubts, ...frame }: CentreFrame & { file: File; doubts: string[] }) {
    const open = f.orders.filter((o) => !['done', 'off'].includes(o.state)).length;
    return (
        <CentreShell at="imaging" title="Pictures" frame={frame}>
            <PatientHero p={f.patient} text={open ? `${open} ${open === 1 ? 'picture has' : 'pictures have'} to be made.` : 'No picture has to be made now.'} />
            {f.may.order && (f.unchecked ? <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>First check who this is.</b> The picture carries this name. Open the file of the patient.</p> : f.exams.length ? <Order f={f} doubts={doubts} /> : <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>The list of pictures is empty.</b> Somebody has to write down first what your machines can do.</p>)}
            <Card title="Orders" note={`The same picture within ${imageRules.repeatDays} days asks for a second look`} className="mt-4">{f.orders.length ? <ul className="grid gap-2.5">{f.orders.map((o) => <li key={o.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-0"><b className="block font-head text-lg break-words">{o.exam}{o.side && `, ${o.side}`}</b><span className="text-mute">Order {o.number}, {o.at && o.state !== 'off' ? when(o.at) : `asked ${when(o.since)}`}</span></span><span className="flex flex-wrap items-center gap-2.5"><ImageStatePill r={o} /><Button quiet className={small} aria-label={`Open order ${o.number}`} onClick={() => router.visit(`/centre/imaging/orders/${o.id}`)}>Open</Button></span></li>)}</ul> : <p>No X-ray or scan yet.</p>}</Card>
        </CentreShell>
    );
}
