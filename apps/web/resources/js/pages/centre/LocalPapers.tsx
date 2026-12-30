import { newKey } from '@bwm/domain/bill';
import { formWho, paperGaps, type LocalPapersPage } from '@bwm/domain/local-rules';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, FilePlus2, PenLine } from 'lucide-react';
import { useState } from 'react';
import { at } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Form = LocalPapersPage['forms'][number];

function Fill({ f, p, onDone }: { f: Form; p: LocalPapersPage; onDone: () => void }) {
    const form = useForm<{ form: string; answers: Record<string, string | boolean>; key: string }>({ form: f.id, answers: {}, key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    const put = (k: string, v: string | boolean) => { form.setData('answers', { ...form.data.answers, [k]: v }); form.clearErrors(`answers.${k}` as never); };
    const text = (k: string) => String(form.data.answers[k] ?? '');
    const gaps = paperGaps(f.fields, form.data.answers).length;
    return (
        <Card area="support" title={f.title} note={`${p.patient.name}, born ${day(p.patient.born)}, file ${p.patient.file}. These stand on the paper by themselves`} className="mb-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/patients/${p.patient.id}/local-papers`, { preserveScroll: true }); }}>
                {f.fields.map((x) => {
                    const [id, error] = [`a-${x.key}`, errors[`answers.${x.key}`]];
                    const label = x.must ? x.label : `${x.label} (you can leave it empty)`;
                    if (x.kind === 'tick') return <div key={x.key}><label className="flex min-h-12 cursor-pointer items-center gap-3"><input type="checkbox" className="!min-h-0 size-6 shrink-0 accent-[var(--k)]" checked={form.data.answers[x.key] === true} onChange={(e) => put(x.key, e.target.checked)} /><span>{label}</span></label>{error && <p role="alert" className="font-semibold text-bad">{error}</p>}</div>;
                    if (x.kind === 'choice') return <Chips key={x.key} label={label} options={x.options.map((o) => [o, o] as [string, string])} value={text(x.key)} onPick={(v) => put(x.key, v)} error={error} />;
                    return <Field key={x.key} label={label} htmlFor={id} error={error}>{x.kind === 'long' ? <textarea id={id} rows={3} maxLength={1000} value={text(x.key)} onChange={(e) => put(x.key, e.target.value)} /> : <input id={id} type={x.kind === 'date' ? 'date' : 'text'} inputMode={x.kind === 'number' ? 'decimal' : undefined} autoComplete="off" maxLength={x.kind === 'number' ? 14 : 1000} className={x.kind === 'date' || x.kind === 'number' ? 'sm:!w-56' : ''} value={text(x.key)} onChange={(e) => put(x.key, e.target.value)} />}</Field>;
                })}
                <p className="text-mute">Your name, your number at the council and the day stand under it. A signed paper cannot be changed.</p>
                <div className="flex flex-wrap items-center gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={PenLine} className="flex-1 sm:flex-none" disabled={form.processing}>Sign it</Button>{gaps > 0 && <span className="text-mute">{gaps === 1 ? 'One answer is missing' : `${gaps} answers are missing`}</span>}</div>
            </form>
        </Card>
    );
}

/** Papers that the country asks for, about one patient. */
export default function LocalPapers({ page: p, ...frame }: CentreFrame & { page: LocalPapersPage }) {
    const [open, setOpen] = useState('');
    const f = p.forms.find((x) => x.id === open);
    return (
        <CentreShell at="patients" title={p.patient.name} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/patients/${p.patient.id}`)}>File of the patient</Button></div>
            {f ? <Fill key={f.id} f={f} p={p} onDone={() => setOpen('')} /> : <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">Papers that {p.country} asks for</h2><p className="mt-1 text-lg">{p.patient.unchecked ? 'Look at the papers of this patient first. Then the name is right.' : p.forms.length ? 'Choose a paper. Somebody who works in your country has read each of them.' : 'There is none yet.'}</p></section>}
            {!f && <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="support" title="Write a paper">{p.forms.length === 0 ? <p>None yet. Tell us under Help which one you need.</p> : <ul className="grid gap-3">{p.forms.map((x) => <li key={x.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><b className="font-head text-lg break-words">{x.title}</b><p className="text-mute break-words">{x.source}</p>{x.may ? <Button icon={FilePlus2} className={`${small} mt-2.5`} disabled={p.patient.unchecked} aria-label={`Write: ${x.title}`} onClick={() => { setOpen(x.id); window.scrollTo({ top: 0 }); }}>Write it</Button> : <p className="mt-1">Signed by: {formWho[x.who].toLowerCase()}</p>}</li>)}</ul>}</Card>
                <Card title="Signed before">{p.papers.length === 0 ? <p>None.</p> : <ul className="grid gap-3">{p.papers.map((x) => <li key={x.id} className="flex flex-wrap items-center gap-2 border-b border-line pb-3 last:border-0 last:pb-0"><span className="min-w-0 flex-1 basis-48 break-words"><b>{x.title}</b><span className="block text-mute">Number {x.number}, {x.by}, {at(x.at)}</span></span>{x.back && <Pill area="store">Taken back</Pill>}<Button quiet className={small} aria-label={`Open number ${x.number}`} onClick={() => router.visit(`/centre/local-papers/${x.id}`)}>Open</Button></li>)}</ul>}</Card>
            </div>}
        </CentreShell>
    );
}
