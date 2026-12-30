import type { CountryFormsPage, FieldKind, FormWho } from '@bwm/domain/local-rules';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, FilePlus2, FileText, Lock, Plus, Trash2, UserRoundCheck } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Row = CountryFormsPage['forms'][number];
interface Line { label: string; kind: FieldKind; must: boolean; options: string }

function Write({ p, from, onDone }: { p: CountryFormsPage; from: Row | null; onDone: () => void }) {
    const form = useForm<{ title: string; who: FormWho; source: string; fields: Line[]; replaces: string | null }>({ title: from?.title ?? '', who: from?.who ?? 'doctor', source: from?.source ?? '', replaces: from?.id ?? null, fields: from ? from.fields.map((f) => ({ label: f.label, kind: f.kind, must: f.must, options: f.options.join(', ') })) : [{ label: '', kind: 'text', must: true, options: '' }] });
    const errors = form.errors as Record<string, string | undefined>;
    const put = (i: number, part: Partial<Line>) => { form.setData('fields', form.data.fields.map((f, n) => (n === i ? { ...f, ...part } : f))); form.clearErrors(); };
    return (
        <Card area="support" title={from ? 'A new version' : 'A new paper'} note="Only what the country really asks for. The name, the birth date, the file and the signature stand on it by themselves" className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/countries/${p.code}/forms`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
                <Field label="Name of the paper" htmlFor="f-title" error={errors.title}><input id="f-title" maxLength={100} autoComplete="off" value={form.data.title} onChange={(e) => { form.setData('title', e.target.value); form.clearErrors('title'); }} /></Field>
                <Field label="Where does it stand that it is needed?" unit="law, page or letter" htmlFor="f-source" error={errors.source}><input id="f-source" maxLength={300} autoComplete="off" value={form.data.source} onChange={(e) => { form.setData('source', e.target.value); form.clearErrors('source'); }} /></Field>
                <Chips label="Who signs it?" options={Object.entries(p.who) as [FormWho, string][]} value={form.data.who} onPick={(who) => form.setData('who', who)} />
                <ol className="grid gap-3">{form.data.fields.map((f, i) => (
                    <li key={i} className="grid gap-3 rounded-2xl bg-k-tint p-3.5">
                        <Field label={`Question ${i + 1}`} htmlFor={`q-${i}`} error={errors[`fields.${i}.label`]}><input id={`q-${i}`} maxLength={200} autoComplete="off" value={f.label} onChange={(e) => put(i, { label: e.target.value })} /></Field>
                        <div className="grid items-end gap-3 sm:grid-cols-2"><Field label="Kind of answer" htmlFor={`k-${i}`}><select id={`k-${i}`} value={f.kind} onChange={(e) => put(i, { kind: e.target.value as FieldKind })}>{Object.entries(p.kinds).map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></Field>
                            <label className="flex min-h-12 cursor-pointer items-center gap-3"><input type="checkbox" className="!min-h-0 size-6 shrink-0 accent-[var(--k)]" checked={f.must} onChange={(e) => put(i, { must: e.target.checked })} /><span>It has to be answered</span></label></div>
                        {f.kind === 'choice' && <Field label="Answers to choose from" unit="with a comma between them" htmlFor={`o-${i}`} error={errors[`fields.${i}.options`]}><input id={`o-${i}`} maxLength={600} autoComplete="off" value={f.options} onChange={(e) => put(i, { options: e.target.value })} /></Field>}
                        {form.data.fields.length > 1 && <Button quiet icon={Trash2} className={`${small} justify-self-start`} aria-label={`Take out question ${i + 1}`} onClick={() => form.setData('fields', form.data.fields.filter((_, n) => n !== i))}>Take out</Button>}
                    </li>))}</ol>
                {wrong(errors.fields)}
                {form.data.fields.length < p.mostFields && <Button quiet icon={Plus} className="justify-self-start" onClick={() => form.setData('fields', [...form.data.fields, { label: '', kind: 'text', must: true, options: '' }])}>One more question</Button>}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>Write the paper</Button></div>
            </form>
        </Card>
    );
}

function Read({ f, p, onDone }: { f: Row; p: CountryFormsPage; onDone: () => void }) {
    const form = useForm({ expert: '', is: '', on: p.today });
    const put = (k: 'expert' | 'is' | 'on', v: string) => { form.setData(k, v); form.clearErrors(k); };
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/countries/${p.code}/forms/${f.id}/check`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <p>Somebody who works there has compared it with the official paper, and says that it is right.</p>
            <Field label="Who has read it?" htmlFor={`e-${f.id}`} error={form.errors.expert}><input id={`e-${f.id}`} maxLength={120} autoComplete="off" value={form.data.expert} onChange={(e) => put('expert', e.target.value)} /></Field>
            <Field label="What does this person do there?" htmlFor={`i-${f.id}`} error={form.errors.is}><input id={`i-${f.id}`} maxLength={120} autoComplete="off" value={form.data.is} onChange={(e) => put('is', e.target.value)} /></Field>
            <Field label="On which day?" htmlFor={`d-${f.id}`} error={form.errors.on}><input id={`d-${f.id}`} type="date" max={p.today} className="sm:!w-56" value={form.data.on} onChange={(e) => put('on', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Centres may use it</Button></div>
        </form>
    );
}

const says = { waits: ['day', 'Waits for a reader'], used: ['money', 'In use'], off: ['setup', 'Not used any more'] } as const;

export default function CountryForms({ page: p, ...frame }: HqFrame & { page: CountryFormsPage }) {
    const [write, setWrite] = useState<{ from: Row | null } | null>(null);
    const [read, setRead] = useState('');
    const [pick, setPick] = useState('');
    const [busy, setBusy] = useState(false);
    const lock = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
    const count = (s: Row['state']) => p.forms.filter((f) => f.state === s).length;
    const waits = count('waits');
    return (
        <HqShell at="countries" title={`Papers of ${p.title}`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/hq/countries/${p.code}`)}>{p.title}</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{p.forms.length === 0 ? 'No paper is written yet' : waits ? (waits === 1 ? 'One paper waits for a reader' : `${waits} papers wait for a reader`) : 'Every paper was read by somebody there'}</h2><p className="mt-1 max-w-[62ch] text-lg">We never invent a paper. Take it from the official one, and write where it stands.</p></div>{!write && <Button icon={FilePlus2} className="min-h-14 max-sm:w-full" onClick={() => setWrite({ from: null })}>A new paper</Button>}</section>
            {write && <Write key={write.from?.id ?? 'new'} p={p} from={write.from} onDone={() => setWrite(null)} />}
            <Tiles tiles={[
                { area: 'money', icon: Check, value: String(count('used')), label: 'In use' }, { area: 'day', icon: UserRoundCheck, value: String(waits), label: 'Wait for a reader' }, { area: 'store', icon: Lock, value: p.built ? String(p.shut.length) : 'All', label: 'Functions closed', note: 'Rules are missing' }, { area: 'centres', icon: FileText, value: p.pilot ? 'Chosen' : 'Not yet', label: 'First practice' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.6fr_1fr]">
                <Card title="Papers">{p.forms.length === 0 ? <p>None.</p> : <ul className="grid gap-3">{p.forms.map((f) => (
                    <li key={f.id} data-testid="paper" className="rounded-2xl border-[1.5px] border-line p-3.5">
                        <div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 basis-48 font-head text-lg break-words">{f.title}</b><Pill area={says[f.state][0]}>{says[f.state][1]}</Pill></div>
                        <p className="text-mute break-words">{f.source}. Written by {f.by}. {p.who[f.who]} signs{f.replaces && f.state === 'waits' && '. It takes the place of the one in use'}</p>
                        {f.checked && <p className="break-words">Read by {f.checked.expert}, {f.checked.is}, {day(f.checked.on)}. Typed by {f.checked.by}</p>}
                        <details className="mt-1"><summary className="flex min-h-11 cursor-pointer items-center font-semibold">{f.fields.length} {f.fields.length === 1 ? 'question' : 'questions'}</summary><ol className="grid list-decimal gap-1 pl-6">{f.fields.map((x) => <li key={x.key} className="break-words">{x.label} <span className="text-mute">({p.kinds[x.kind].toLowerCase()}{x.options.length > 0 && `: ${x.options.join(', ')}`}{!x.must && ', can stay empty'})</span></li>)}</ol></details>
                        {read === f.id ? <Read f={f} p={p} onDone={() => setRead('')} /> : f.state !== 'off' && <div className="mt-2 flex flex-wrap gap-2">
                            {f.state === 'waits' && (f.mine ? <p className="w-full text-mute">You have written it. Another person of HQ types who has read it.</p> : <Button icon={UserRoundCheck} className={small} aria-label={`Somebody has read it: ${f.title}`} onClick={() => setRead(f.id)}>Somebody has read it</Button>)}
                            {f.state === 'used' && <Button quiet className={small} aria-label={`New version: ${f.title}`} onClick={() => { setWrite({ from: f }); window.scrollTo({ top: 0 }); }}>New version</Button>}
                            <Button quiet className={small} disabled={busy} aria-label={`Do not use it any more: ${f.title}`} onClick={() => router.post(`/hq/countries/${p.code}/forms/${f.id}/off`, {}, lock)}>Do not use it any more</Button></div>}
                    </li>))}</ul>}</Card>
                <div className="grid min-w-0 gap-4">
                    <Card area="centres" title="First practice" note="Where we begin in this country. Choosing it opens nothing">{p.pilot ? <><p className="font-head text-lg font-bold break-words">{p.pilot.name}</p><p className="text-mute">Chosen by {p.pilot.by}</p><div className="mt-2.5 flex flex-wrap gap-2">{frame.mayHelp && <Button quiet className={small} onClick={() => router.visit(`/hq/hospitals/${p.pilot!.id}`)}>Who cares for it</Button>}<Button quiet className={small} disabled={busy} onClick={() => router.post(`/hq/countries/${p.code}/forms/pilot`, { centre: null }, lock)}>Not the first any more</Button></div></>
                        : p.centres.length ? <form className="grid gap-3" onSubmit={(e) => { e.preventDefault(); if (pick) router.post(`/hq/countries/${p.code}/forms/pilot`, { centre: pick }, lock); }}><Field label="Practice" htmlFor="f-pilot"><select id="f-pilot" value={pick} onChange={(e) => setPick(e.target.value)}><option value="">Choose</option>{p.centres.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></Field><Button type="submit" className="justify-self-start" disabled={!pick || busy}>This one begins</Button></form> : <p>{p.built ? 'No practice of this country is on this server.' : 'The country is not in the program yet.'}</p>}</Card>
                    <Card area="store" title="Closed there" note="Until somebody writes the rules">{p.built ? (p.shut.length ? <p className="break-words">{p.shut.join(', ')}</p> : <p>None.</p>) : <p>Everything. The country is not in the program yet.</p>}</Card>
                </div>
            </div>
        </HqShell>
    );
}
