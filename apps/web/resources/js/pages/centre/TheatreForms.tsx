import { theatreMoments, type MomentKey, type TheatreForm, type TheatreForms as Page } from '@bwm/domain/theatre';
import { router, useForm } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowUp, Languages, ListChecks, Pencil, Printer, Signature, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const keys = Object.keys(theatreMoments) as MomentKey[];
interface L { words: string; want: boolean; na: boolean }

function WriteCheck({ p, old, onDone }: { p: Page; old?: TheatreForm; onDone: () => void }) {
    const form = useForm({ kind: 'check', moments: Object.fromEntries(keys.map((k) => [k, old?.moments?.[k].map(({ words, want, na }) => ({ words, want, na })) ?? [{ words: '', want: true, na: false }]])) as Record<MomentKey, L[]> });
    const errors = form.errors as Record<string, string | undefined>;
    const put = (k: MomentKey, lines: L[]) => { form.setData('moments', { ...form.data.moments, [k]: lines }); form.clearErrors(); };
    return (
        <Card area="setup" title="The safety check of your hospital" note="Short questions that can be read aloud. Nothing comes from us" className="mb-4">
            <form noValidate className="grid gap-5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/theatre/forms', { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
                {keys.map((k) => { const lines = form.data.moments[k]; const change = (i: number, more: Partial<L>) => put(k, lines.map((l, j) => (j === i ? { ...l, ...more } : l))); const move = (i: number, by: number) => { const n = [...lines]; [n[i], n[i + by]] = [n[i + by]!, n[i]!]; put(k, n); }; return (
                    <section key={k} className="grid gap-3"><h3 className="text-xl">{theatreMoments[k].title}</h3>{wrong(errors[`moments.${k}`])}
                        {lines.map((l, i) => { const name = `${theatreMoments[k].title}, line ${i + 1}`; return <div key={i} className="grid gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><Field label={`Line ${i + 1}`} htmlFor={`l-${k}-${i}`} error={errors[`moments.${k}.${i}.words`]}><input id={`l-${k}-${i}`} aria-label={name} maxLength={200} autoComplete="off" value={l.words} onChange={(e) => change(i, { words: e.target.value })} /></Field>
                            <Tick on={l.want} onFlip={() => change(i, { want: !l.want })}>"No" means that something is wrong</Tick><Tick on={l.na} onFlip={() => change(i, { na: !l.na })}>"Does not apply" is allowed</Tick>
                            <div className="flex flex-wrap gap-2">{i > 0 && <Button quiet icon={ArrowUp} className={small} aria-label={`Up: ${name}`} onClick={() => move(i, -1)}>Up</Button>}{i < lines.length - 1 && <Button quiet icon={ArrowDown} className={small} aria-label={`Down: ${name}`} onClick={() => move(i, 1)}>Down</Button>}{lines.length > 1 && <Button quiet icon={X} className={small} aria-label={`Take away: ${name}`} onClick={() => put(k, lines.filter((_, j) => j !== i))}>Take away</Button>}</div></div>; })}
                        {lines.length < p.most && <Button quiet className="justify-self-start" aria-label={`One more line: ${theatreMoments[k].title}`} onClick={() => put(k, [...lines, { words: '', want: true, na: false }])}>One more line</Button>}</section>); })}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
            </form>
        </Card>
    );
}

function WriteConsent({ p, old, onDone }: { p: Page; old?: TheatreForm; onDone: () => void }) {
    const form = useForm({ kind: 'consent', lang: old?.lang ?? 'en', words: old?.words ?? '' });
    const english = p.forms.find((f) => f.kind === 'consent' && f.lang === 'en' && f.signed);
    return (
        <Card area="setup" title="What somebody signs" note="The operation and the side stand above it by themselves" className="mb-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/theatre/forms', { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
                <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>A health lawyer reads it first.</b> Another language is written by somebody who speaks it, and signed by a doctor who speaks it too.</p>
                <Field label="Language" htmlFor="f-lang" error={form.errors.lang}><select id="f-lang" value={form.data.lang} onChange={(e) => { form.setData('lang', e.target.value); form.clearErrors(); }}>{Object.entries(p.languages).map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select></Field>
                {form.data.lang !== 'en' && english && <div className="rounded-2xl bg-[#f3f5fa] p-3.5"><p className="text-mute">English</p><p className="break-words whitespace-pre-line">{english.words}</p></div>}
                <Field label="Words" unit="short sentences" htmlFor="f-words" error={form.errors.words}><textarea id="f-words" rows={8} maxLength={6000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
            </form>
        </Card>
    );
}

function One({ p, f, onNew }: { p: Page; f: TheatreForm; onNew: () => void }) {
    const form = useForm({ read: false as boolean });
    return (
        <Card area={f.signed ? 'money' : 'day'} title={f.title} note={`Written by ${f.by}, ${day(f.at.slice(0, 10))}.${f.signed ? ` Signed by ${f.signed.by}, ${day(f.signed.at.slice(0, 10))}` : ' Nobody can use it yet'}`} action={<Pill area={f.signed ? 'money' : 'day'}>{f.signed ? 'Counts now' : 'Not signed'}</Pill>}>
            {f.moments ? keys.map((k) => <section key={k} className="mb-3"><h3 className="text-lg">{theatreMoments[k].title}</h3><ol className="grid list-decimal gap-1 pl-6">{f.moments![k].map((l) => <li key={l.key} className="break-words">{l.words}{l.na && <span className="text-mute"> (may not apply)</span>}</li>)}</ol></section>) : <p lang={f.lang} className="break-words whitespace-pre-line">{f.words}</p>}
            {!f.signed && p.can.sign && (f.byId === p.me ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Another doctor has to read and sign it.</p> : <form noValidate className="mt-3 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/theatre/forms/${f.id}/sign`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>{f.lang === 'en' ? 'I have read every line, and I agree' : `I speak ${p.languages[f.lang]}, have read every line, and it says the same as the English`}</Tick>{wrong(form.errors.read)}<Button type="submit" icon={Signature} aria-label={`Sign it: ${f.title}`} disabled={form.processing}>Sign it</Button></form>)}
            {p.can.write && <div className="mt-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={Pencil} className={small} aria-label={`New version: ${f.title}`} onClick={onNew}>New version</Button><Button quiet icon={X} className={small} aria-label={`Take away: ${f.title}`} onClick={() => router.post(`/centre/theatre/forms/${f.id}/off`, {}, { preserveScroll: true })}>Take away</Button></div>}
        </Card>
    );
}

/** The words of a consent and the check. The hospital writes both, and another doctor signs. */
export default function TheatreForms({ page: p, ...frame }: CentreFrame & { page: Page }) {
    const [does, setDoes] = useState<{ kind: 'consent' | 'check'; old?: TheatreForm } | null>(null);
    const begin = (kind: 'consent' | 'check', old?: TheatreForm) => { setDoes({ kind, old }); window.scrollTo(0, 0); };
    const check = p.forms.find((f) => f.kind === 'check' && f.signed);
    const langs = p.forms.filter((f) => f.kind === 'consent' && f.signed).length;
    return (
        <CentreShell at="theatre" title="Consent and check" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/theatre')}>Theatre</Button><Button quiet icon={Printer} onClick={() => window.print()}>Print for the wall</Button></div>
            {does?.kind === 'check' ? <WriteCheck p={p} old={does.old} onDone={() => setDoes(null)} /> : does ? <WriteConsent p={p} old={does.old} onDone={() => setDoes(null)} /> : <section className="hero mb-4 rounded-3xl p-5 lg:p-7 print:hidden"><h2 className="text-3xl">{check ? 'Your check counts' : 'Your check is missing'}</h2><p className="mt-1 text-lg">{langs === 0 ? 'No words of a consent are signed yet: yes only on your paper.' : `Consent in ${langs} ${langs === 1 ? 'language' : 'languages'}.`}</p>{p.can.write && <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet={!!check} icon={ListChecks} className="max-sm:w-full" onClick={() => begin('check', check)}>Write the check</Button><Button quiet icon={Languages} className="max-sm:w-full" onClick={() => begin('consent')}>Write a consent</Button></div>}</section>}
            <div className="grid items-start gap-4 lg:grid-cols-2">{p.forms.map((f) => <One key={f.id} p={p} f={f} onNew={() => begin(f.kind, f)} />)}</div>
        </CentreShell>
    );
}
