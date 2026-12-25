import { newKey } from '@bwm/domain/bill';
import { longestPart, noteParts, valuesInWords, type NoteBody, type NotePart, type StoryPage } from '@bwm/domain/note';
import type { Entry } from '@bwm/domain/passport';
import { useForm } from '@inertiajs/react';
import { Check, HeartPulse, Lock, Signature } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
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
    const form = useForm({ body: (old ? Object.fromEntries((old.parts ?? []).map((p) => [p.key, p.text])) : (page.draft?.body ?? {})) as Record<string, string>, closed: page.closedFirst, open: false, day: page.today, late: '', why: '', key: newKey() });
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
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); void sign(); }}>
                {noteParts.map((p) => (
                    <div key={p.key} className={p.key === 'advice' ? 'rounded-3xl bg-k-tint p-3.5' : ''}>
                        <Field label={p.title} htmlFor={`note-${p.key}`} error={errors[`body.${p.key}`]}><textarea id={`note-${p.key}`} rows={p.key === 'reason' ? 1 : 2} maxLength={longestPart} value={form.data.body[p.key] ?? ''} placeholder={p.hint} className="field-sizing-content" onChange={(e) => type(p.key, e.target.value)} /></Field>
                        {p.key === 'found' && today && !form.data.body.found?.includes(today) && <Button quiet icon={HeartPulse} className="mt-2 !min-h-11 !px-3.5 !text-base" onClick={() => type('found', [form.data.body.found, today].filter(Boolean).join('\n'))}>Add the values of today</Button>}
                    </div>
                ))}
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
                {old && <Field label="What was wrong?" htmlFor="note-why" error={errors.why}><input id="note-why" autoComplete="off" maxLength={300} value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors(); }} /></Field>}
                {errors.body && <p role="alert" className="font-semibold text-bad">{errors.body}</p>}
                <div className="flex flex-wrap items-center gap-2.5"><Button type="submit" icon={old ? Check : Signature} className="min-h-14 flex-1 max-sm:w-full" disabled={busy || form.processing}>{old ? 'Sign the new version' : 'Sign the note'}</Button><Button quiet className="min-h-14 max-sm:w-full" onClick={onBack}>{old ? 'Back' : 'Close'}</Button></div>
                {!old && <p aria-live="polite" className="text-mute empty:hidden">{draft.state}</p>}
            </form>
        </Card>
    );
}
