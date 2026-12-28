import { land } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { pickTests } from '@bwm/domain/follow';
import { imageKinds, type ImageExam, type ImageKind } from '@bwm/domain/imaging';
import { tubes, type LabPlace, type LabTest } from '@bwm/domain/lab';
import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ask } from './ask';
import { Doubts } from './imaging';
import { chip } from './passport';
import { Chips, taken, wrong } from './special';
import { Button, Field, Notice, type Message } from './ui';

export interface OrderFile { patient: { id: string }; inApp: boolean; labs: LabPlace[]; tests: LabTest[] }
export interface PictureFile { patient: { id: string }; exams: ImageExam[]; may: { self: boolean } }
/** From inside a note. */
export interface Quiet { reason: string; onDone: (kind: 'tests' | 'picture', what: string[], number: number) => void }
interface Answered { order?: { number: number }; doubts?: string[] }

/** Orders tests. On its own page it is sent as a page. In the note it is sent quietly, so nothing that was typed gets lost. */
export function OrderForm({ f, doubts: first = [], often = [], quiet }: { f: OrderFile; doubts?: string[]; often?: string[]; quiet?: Quiet }) {
    const form = useForm({ key: newKey(), tests: [] as string[], reason: quiet?.reason ?? '', urgent: false as boolean, in_app: false as boolean, by: '' as '' | 'patient' | 'parent' | 'carer', who: '', sure: false as boolean, talked: false as boolean });
    const careful = f.tests.filter((t) => t.careful && form.data.tests.includes(t.id));
    const [find, setFind] = useState('');
    const errors = form.errors as Record<string, string | undefined>;
    const picked = f.tests.filter((t) => form.data.tests.includes(t.id));
    const out = [...new Set(picked.map((t) => f.labs.find((l) => l.id === t.labId)).filter((l) => l && !l.own).map((l) => l!.name))];
    const cups = [...new Map(picked.map((t) => [t.alone ? t.id : `${t.labId}:${t.tube}:${t.keep}`, t])).values()];
    const before = [...new Set(picked.map((t) => t.prepare).filter(Boolean))];
    const toggle = (id: string) => { form.setData((d) => ({ ...d, sure: false, tests: d.tests.includes(id) ? d.tests.filter((t) => t !== id) : [...d.tests, id] })); form.clearErrors('tests'); setDoubts([]); };
    const [doubts, setDoubts] = useState(first);
    useEffect(() => setDoubts(first), [first.join()]); // eslint-disable-line react-hooks/exhaustive-deps
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<Message | null>(null);
    const send = async (sure: boolean) => {
        if (quiet) {
            setBusy(true); setMessage(null);
            const got = await ask<Answered>('POST', `/centre/tests/patients/${f.patient.id}`, { ...form.data, sure, by: form.data.by || null });
            setBusy(false);
            if (!got.ok) { form.setError(got.errors as never); setMessage(Object.keys(got.errors).length ? null : got.message); } else if (got.data.doubts) setDoubts(got.data.doubts); else quiet.onDone('tests', picked.map((t) => (t.careful ? 'a test with rules of its own' : t.name)), got.data.order!.number);
            return;
        }
        form.transform((d) => ({ ...d, sure, by: d.by || null })); form.post(`/centre/tests/patients/${f.patient.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.reset(); window.scrollTo(0, 0); } });
    };
    return (
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); void send(false); }}>
                <Notice message={message} />
                {f.tests.length > 12 && <Field label="Find a test" htmlFor="find-test"><input id="find-test" value={find} onChange={(e) => setFind(e.target.value)} /></Field>}
                <fieldset><legend className="mb-1.5 font-semibold">Which tests?</legend><div className="flex flex-wrap gap-2">{pickTests(f.tests, often, find, form.data.tests).map((t) => <button key={t.id} type="button" aria-pressed={form.data.tests.includes(t.id)} className={chip(form.data.tests.includes(t.id))} onClick={() => toggle(t.id)}>{t.name}</button>)}</div>{wrong(errors.tests)}</fieldset>
                {picked.length > 0 && <div className="rounded-2xl bg-k-tint p-3.5"><p><b>{cups.length} {cups.length === 1 ? 'tube' : 'tubes'}:</b> {cups.map((t) => tubes[t.tube].toLowerCase()).join(', ')}</p>{before.map((b) => <p key={b}><b>Tell the patient:</b> {b}</p>)}</div>}
                <Field label="Why?" unit="the laboratory reads it" htmlFor="test-reason" error={errors.reason}><input id="test-reason" maxLength={300} autoComplete="off" value={form.data.reason} onChange={(e) => { form.setData('reason', e.target.value); form.clearErrors('reason'); }} /></Field>
                {out.length > 0 && <div className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5">
                    <p>Name, birth date and sample go to <b>{out.join(' and ')}</b>. Say what is tested and why, and ask.</p>
                    <Chips label="Who said yes?" options={[['patient', 'The patient'], ['parent', 'A parent or guardian'], ['carer', 'Somebody else who may']]} value={form.data.by} onPick={(k) => { form.setData('by', k); form.clearErrors('by'); }} error={errors.by} />
                    {form.data.by && form.data.by !== 'patient' && <Field label="Name of who said yes" htmlFor="yes-who" error={errors.who}><input id="yes-who" maxLength={80} autoComplete="off" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors('who'); }} /></Field>}
                </div>}
                {careful.length > 0 && <div className="rounded-2xl bg-[#fff1cf] p-3.5"><p><b>{careful.map((t) => t.name).join(', ')} has rules of its own.</b> Talk alone: what is tested, what each answer means, and that no is fine too. It does not go into the app.</p><label className="mt-2 flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.talked} onChange={(e) => { form.setData('talked', e.target.checked); form.clearErrors('talked'); }} className="!size-6 !min-h-0 shrink-0" />We have talked alone, and the patient said yes to this test</label>{wrong(errors.talked)}</div>}
                <div className="grid gap-1"><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.urgent} onChange={(e) => form.setData('urgent', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />Urgent. Also call the laboratory</label>
                    {f.inApp && <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.in_app} onChange={(e) => form.setData('in_app', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />Show the names of the tests in the app. Ask first who else sees the phone</label>}{wrong(errors.in_app)}</div>
                {doubts.length > 0 && <div role="alert" className="rounded-2xl bg-[#fff1cf] p-4"><ul>{doubts.map((d) => <li key={d}>{d}</li>)}</ul><Button className="mt-3" onClick={() => void send(true)} disabled={form.processing || busy}>It is needed again</Button></div>}
                <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing || busy}>{quiet ? 'Order, and write it into the note' : 'Order'}</Button>
            </form>
    );
}

/** Orders a picture. The same two ways as for tests. */
export function PictureForm({ f, doubts: first = [], quiet }: { f: PictureFile; doubts?: string[]; quiet?: Quiet }) {
    const form = useForm({ key: newKey(), kind: '' as ImageKind | '', exam: '', side: '' as '' | 'left' | 'right' | 'both', reason: quiet?.reason ?? '', urgent: false as boolean, from: '', fromNumber: '', sure: false as boolean });
    const kinds = [...new Set(f.exams.map((e) => e.kind))];
    const kind = form.data.kind || (kinds.length === 1 ? kinds[0]! : '');
    const exam = f.exams.find((e) => e.id === form.data.exam);
    const [doubts, setDoubts] = useState(first);
    useEffect(() => setDoubts(first), [first.join()]); // eslint-disable-line react-hooks/exhaustive-deps
    const [busy, setBusy] = useState(false);
    const [message, setMessage] = useState<Message | null>(null);
    const send = async (sure: boolean) => {
        if (quiet) {
            setBusy(true); setMessage(null);
            const got = await ask<Answered>('POST', `/centre/imaging/patients/${f.patient.id}`, { ...form.data, sure, side: form.data.side || null });
            setBusy(false);
            if (!got.ok) { form.setError(got.errors as never); setMessage(Object.keys(got.errors).length ? null : got.message); } else if (got.data.doubts) setDoubts(got.data.doubts); else quiet.onDone('picture', [[exam?.name, form.data.side].filter(Boolean).join(', ')], got.data.order!.number);
            return;
        }
        form.transform((d) => ({ ...d, sure, side: d.side || null })); form.post(`/centre/imaging/patients/${f.patient.id}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.setData({ key: newKey(), kind: '', exam: '', side: '', reason: '', urgent: false, from: '', fromNumber: '', sure: false }); window.scrollTo(0, 0); } });
    };
    return (
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); void send(false); }}>
                <Notice message={message} />
                {kinds.length > 1 && <fieldset><legend className="mb-1.5 font-semibold">Which machine?</legend><div className="flex flex-wrap gap-2">{kinds.map((k) => <button key={k} type="button" aria-pressed={kind === k} onClick={() => form.setData((d) => ({ ...d, kind: k, exam: '', side: '' }))} className={chip(kind === k)}>{imageKinds[k].title}</button>)}</div></fieldset>}
                {kind && <fieldset><legend className="mb-1.5 font-semibold">What?</legend><div className="flex flex-wrap gap-2">{f.exams.filter((e) => e.kind === kind).map((e) => <button key={e.id} type="button" aria-pressed={form.data.exam === e.id} onClick={() => { form.setData((d) => ({ ...d, exam: e.id, side: '' })); form.clearErrors(); }} className={chip(form.data.exam === e.id)}>{e.name}</button>)}</div></fieldset>}
                {wrong(form.errors.exam)}
                {exam?.sided && <Chips label="Which side?" options={[['left', 'Left'], ['right', 'Right'], ['both', 'Both']]} value={form.data.side} onPick={(k) => { form.setData('side', k); form.clearErrors('side'); }} error={form.errors.side} />}
                {exam?.prepare && <p className="rounded-2xl bg-k-tint p-3.5"><b>Tell the patient:</b> {exam.prepare}</p>}
                <Field label="Why, and what do you want to know?" htmlFor="picture-reason" error={form.errors.reason}><input id="picture-reason" maxLength={300} autoComplete="off" value={form.data.reason} onChange={(e) => { form.setData('reason', e.target.value); form.clearErrors('reason'); }} /></Field>
                {!f.may.self && <div className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><p>Only a doctor or another registered person may ask for a picture. Copy it from the letter.</p><div className="grid gap-3 sm:grid-cols-2">
                    <Field label="Who asks for it?" htmlFor="from" error={form.errors.from}><input id="from" maxLength={80} autoComplete="off" value={form.data.from} onChange={(e) => { form.setData('from', e.target.value); form.clearErrors('from'); }} /></Field>
                    <Field label={`Practice or ${land().offices.council.name} number`} htmlFor="number" error={form.errors.fromNumber}><input id="number" maxLength={30} autoComplete="off" value={form.data.fromNumber} onChange={(e) => { form.setData('fromNumber', e.target.value); form.clearErrors('fromNumber'); }} /></Field></div></div>}
                <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.urgent} onChange={(e) => form.setData('urgent', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />Urgent. Also call the machine room</label>
                {doubts.length > 0 && <div role="alert" className="rounded-2xl bg-[#fff1cf] p-4"><Doubts doubts={doubts} /><Button className="mt-3" onClick={() => void send(true)} disabled={form.processing || busy}>It is needed again</Button></div>}
                <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing || busy}>{quiet ? 'Order, and write it into the note' : 'Order'}</Button>
            </form>
    );
}
