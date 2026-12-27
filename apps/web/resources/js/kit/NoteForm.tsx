import { addPrompt, putInto } from '@bwm/domain/ai-note';
import { newKey } from '@bwm/domain/bill';
import { longestPart, noteParts, valuesInWords, type NoteBody, type NotePart, type StoryPage } from '@bwm/domain/note';
import type { Entry } from '@bwm/domain/passport';
import { useForm } from '@inertiajs/react';
import { Check, HeartPulse, Lock, Signature } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { NoteHelper } from './NoteHelp';
import { OrderHere } from './OrderHere';
import { chip } from './passport';
import { Button, Card, Field } from './ui';

const token = (): string => decodeURIComponent(/XSRF-TOKEN=([^;]+)/.exec(document.cookie)?.[1] ?? '');

/** Keeps what is typed on the server, a moment after the last key. A lost page or battery costs a second of work. */
export function useDraft(path: string, at: string | null) {
    const [state, setState] = useState(at ? `Kept as a draft, ${at.slice(8, 10)}/${at.slice(5, 7)} ${at.slice(11)}` : '');
    const waits = useRef<{ timer: number; body: NoteBody } | null>(null);
    const last = useRef<Promise<void>>(Promise.resolve());
    const send = (body: NoteBody) => {
        last.current = last.current.then(async () => {
            try {
                const answer = await fetch(path, { method: 'PUT', keepalive: true, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token() }, body: JSON.stringify({ body }) });
                setState(answer.ok ? `Kept as a draft, ${new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })}` : 'Not kept. Sign in again in another tab, then type on.');
            } catch { setState('Not kept: no internet. Leave this page open.'); }
        });
    };
    const flush = () => { if (!waits.current) return; window.clearTimeout(waits.current.timer); send(waits.current.body); waits.current = null; };
    const keep = (body: NoteBody) => { if (waits.current) window.clearTimeout(waits.current.timer); waits.current = { body, timer: window.setTimeout(flush, 1200) }; setState('Typing'); };
    /** Before signing: nothing may arrive after it and come back as a draft. */
    const settle = async () => { if (waits.current) window.clearTimeout(waits.current.timer); waits.current = null; await last.current; setState(''); };
    // eslint-disable-next-line react-hooks/exhaustive-deps
    useEffect(() => { window.addEventListener('pagehide', flush); return () => { window.removeEventListener('pagehide', flush); flush(); }; }, []);
    return { state, keep, settle };
}

/** Writes a new note, or a new version of a signed one. */
export function NoteForm({ page, old, onBack }: { page: StoryPage; old?: Entry; onBack: () => void }) {
    const base = `/centre/patients/${page.patient.id}`;
    const draft = useDraft(`${base}/note/draft`, old ? null : (page.draft?.at ?? null));
    const form = useForm({ body: (old ? Object.fromEntries((old.parts ?? []).map((p) => [p.key, p.text])) : (page.draft?.body ?? {})) as Record<string, string>, closed: page.closedFirst, open: false, day: page.today, late: '', why: '', key: newKey(), help: page.help?.mine?.id ?? '', doctor: page.second?.doctors.length === 1 ? page.second.doctors[0]!.id : '', question: '', urgent: false });
    const [template, setTemplate] = useState('');
    const prompts = page.templates?.find((t) => t.key === template)?.prompts;
    const errors = form.errors as Record<string, string | undefined>;
    const [busy, setBusy] = useState(false);
    const today = valuesInWords(page.entries, page.today);
    const type = (key: NotePart, text: string) => { const body = { ...form.data.body, [key]: text }; form.setData('body', body); form.clearErrors(); if (!old) draft.keep(body); };
    const sign = async () => {
        setBusy(true);
        if (!old) await draft.settle();
        form.post(old ? `${base}/notes/${old.id}/correct` : `${base}/notes`, { onSuccess: () => { onBack(); window.scrollTo(0, 0); }, onError: () => { if (!old) draft.keep(form.data.body); }, onFinish: () => setBusy(false) });
    };
    return (
        <Card area="day" title={old ? 'Correct a signed note' : 'Note'} note={old ? 'The old version stays and can be read.' : 'Fill in only what you need. Nobody else sees it before you sign.'}>
            {!old && page.help && <NoteHelper base={base} offer={page.help} template={template} onTake={(taken, id) => { const body = putInto(form.data.body, taken); form.setData((d) => ({ ...d, body: body as Record<string, string>, help: id })); draft.keep(body); }} />}
            {!old && !!page.templates?.length && <div role="group" aria-label="Kind of visit" className="my-4 flex flex-wrap gap-2">{page.templates.map((t) => <button key={t.key} type="button" aria-pressed={template === t.key} onClick={() => setTemplate(template === t.key ? '' : t.key)} className={chip(template === t.key)}>{t.title}</button>)}</div>}
            <form id="the-note" noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); void sign(); }}>
                {noteParts.map((p) => (
                    <div key={p.key} className={p.key === 'advice' ? 'rounded-3xl bg-k-tint p-3.5' : ''}>
                        <Field label={p.title} htmlFor={`note-${p.key}`} error={errors[`body.${p.key}`]}><textarea id={`note-${p.key}`} rows={p.key === 'reason' ? 1 : 2} maxLength={longestPart} value={form.data.body[p.key] ?? ''} placeholder={p.hint} className="field-sizing-content" onChange={(e) => type(p.key, e.target.value)} /></Field>
                        {!!prompts?.[p.key]?.length && <div role="group" aria-label={`Think of: ${p.title}`} className="mt-2 flex flex-wrap gap-2">{prompts[p.key]!.filter((x) => !form.data.body[p.key]?.includes(`${x}:`)).map((x) => <button key={x} type="button" aria-label={`Add ${x}`} onClick={() => { type(p.key, addPrompt(form.data.body[p.key] ?? '', x)); document.getElementById(`note-${p.key}`)?.focus(); }} className="min-h-11 rounded-full border-[1.5px] border-dashed border-k px-3.5 text-k-ink">+ {x}</button>)}</div>}
                        {p.key === 'found' && today && !form.data.body.found?.includes(today) && <Button quiet icon={HeartPulse} className="mt-2 !min-h-11 !px-3.5 !text-base" onClick={() => type('found', [form.data.body.found, today].filter(Boolean).join('\n'))}>Add the values of today</Button>}
                    </div>
                ))}
            </form>
            {/* Forms cannot stand inside each other. The rest belongs to the note by its name. */}
            {!old && page.orders && <div className="mt-4"><OrderHere patient={page.patient.id} o={page.orders} reason={form.data.closed ? '' : (form.data.body.reason ?? '')} plan={form.data.body.plan ?? ''} onPlan={(text) => type('plan', text)} today={page.today} /></div>}
            <div className="mt-4 grid gap-4">
                {!old && (
                    <details className="rounded-2xl border-[1.5px] border-line px-3.5 open:pb-3.5"><summary className="flex min-h-12 cursor-pointer items-center gap-2 font-semibold"><Lock size={18} aria-hidden />Who can read it, and which day</summary>
                        <div className="grid gap-3">
                            <label className="flex min-h-11 items-start gap-3 font-normal"><input type="checkbox" checked={form.data.open && !form.data.closed} disabled={form.data.closed} onChange={(e) => form.setData('open', e.target.checked)} className="mt-1 !size-5 shrink-0" /><span><b>The patient can read all of it</b><span className="block text-mute">Without this, only the part for the patient.</span></span></label>
                            <label className="flex min-h-11 items-start gap-3 font-normal"><input type="checkbox" checked={form.data.closed} onChange={(e) => form.setData((d) => ({ ...d, closed: e.target.checked, open: false }))} className="mt-1 !size-5 shrink-0" /><span><b>Private: only I can read it</b><span className="block text-mute">Colleagues see that a private note exists, and nothing else. Do not hide what they need for safe care.</span></span></label>
                            <Field label="Day of care" htmlFor="note-day" error={errors.day}><input id="note-day" type="date" max={page.today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field>
                        </div>
                    </details>
                )}
                {!old && form.data.day !== page.today && <Field label="Why do you write it later?" htmlFor="note-late" error={errors.late}><input id="note-late" autoComplete="off" maxLength={300} value={form.data.late} onChange={(e) => { form.setData('late', e.target.value); form.clearErrors(); }} placeholder="For example: no electricity" /></Field>}
                {!old && page.second && (
                    <fieldset data-area="support" className="grid gap-3 rounded-3xl bg-k-tint p-3.5"><legend className="sr-only">The doctor signs too</legend>
                        <p><b className="font-head text-lg">A doctor signs this too</b><span className="block">It stands on the first page of the doctor. Need an answer now? Call.</span></p>
                        {page.second.doctors.length === 0 ? <p role="alert" className="font-semibold text-bad">No doctor works here now. Ask the owner.</p> : <Field label="Which doctor works with you today?" htmlFor="note-doctor" error={errors.doctor}><select id="note-doctor" value={form.data.doctor} onChange={(e) => { form.setData('doctor', e.target.value); form.clearErrors(); }}><option value="">Choose</option>{page.second.doctors.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}</select></Field>}
                        <Field label="Your question" unit="if you have one" htmlFor="note-question" error={errors.question}><input id="note-question" autoComplete="off" maxLength={500} value={form.data.question} onChange={(e) => form.setData('question', e.target.value)} /></Field>
                        <label className="flex min-h-11 items-center gap-3 font-normal"><input type="checkbox" checked={form.data.urgent} onChange={(e) => form.setData('urgent', e.target.checked)} className="!size-6 shrink-0" /><span><b>It cannot wait.</b> Send the doctor a message now</span></label>
                    </fieldset>
                )}
                {old && <Field label="What was wrong?" htmlFor="note-why" error={errors.why}><input id="note-why" autoComplete="off" maxLength={300} value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors(); }} /></Field>}
                {errors.body && <p role="alert" className="font-semibold text-bad">{errors.body}</p>}
                <div className="flex flex-wrap items-center gap-2.5"><Button type="submit" form="the-note" icon={old ? Check : Signature} className="min-h-14 flex-1 max-sm:w-full" disabled={busy || form.processing}>{old ? 'Sign the new version' : 'Sign the note'}</Button><Button quiet className="min-h-14 max-sm:w-full" onClick={onBack}>{old ? 'Back' : 'Close'}</Button></div>
                {!old && <p aria-live="polite" className="text-mute empty:hidden">{draft.state}</p>}
            </div>
        </Card>
    );
}
