import { hourKinds, type HourForm, type HourForms as Page, type HourKind } from '@bwm/domain/first-hour';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil, Plus, Signature, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Kind = 'set' | 'handover';
interface Line { kind: HourKind; words: string; minutes: string; help: string; must: boolean }
const empty = (): Line => ({ kind: 'task', words: '', minutes: '', help: '', must: false });

function Write({ p, kind, old, onDone }: { p: Page; kind: Kind; old?: HourForm; onDone: () => void }) {
    const set = kind === 'set';
    const form = useForm<{ name: string; lines: Line[] }>({ name: old && set ? old.name : '', lines: old?.lines.map((l) => ({ kind: (set ? l.kind : 'task') as HourKind, words: l.words, minutes: l.minutes === null ? '' : String(l.minutes), help: l.help, must: l.must })) ?? [empty()] });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const change = (i: number, more: Partial<Line>) => { form.setData('lines', d.lines.map((l, j) => (j === i ? { ...l, ...more } : l))); form.clearErrors(); };
    return (
        <Card area="setup" title={set ? (old ? `New version: ${old.name}` : 'Write a set') : 'Write the order of the handover'} note="Your hospital decides what stands here. Nothing comes from us" className="mb-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ kind, replaces: set ? (old?.id ?? null) : null, name: set ? x.name : null, lines: x.lines.map((l) => ({ words: l.words, ...(set ? { kind: l.kind, minutes: l.minutes === '' ? null : l.minutes } : { help: l.help, must: l.must }) })) }) as never); form.post('/centre/first-hour/forms', { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
                {set && <Field label="Name of the set" unit="as your team calls it" htmlFor="form-name" error={errors.name}><input id="form-name" maxLength={120} autoComplete="off" value={d.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>}
                <p className="rounded-2xl bg-[#fff1cf] p-3.5">{set ? <><b>No medicines and no doses.</b> They need the signature of a doctor for this patient. Minutes count from the door. Leave them empty if nothing has to be late.</> : <><b>In this order everybody writes and reads.</b> Use your own words. Copy no form that belongs to somebody else.</>}</p>
                {d.lines.map((l, i) => <fieldset key={i} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-semibold">{set ? 'Line' : 'Part'} {i + 1}</legend>
                    {set && <Chips label="What is it?" about={`Line ${i + 1}`} options={Object.entries(hourKinds) as [HourKind, string][]} value={l.kind} onPick={(v) => change(i, { kind: v })} />}
                    <Field label={set ? 'Words' : 'Name of this part'} htmlFor={`words-${i}`} error={errors[`lines.${i}.words`]}><input id={`words-${i}`} maxLength={200} autoComplete="off" value={l.words} onChange={(e) => change(i, { words: e.target.value })} /></Field>
                    {set ? <Field label="At the latest, minutes after the door" unit="can stay empty" htmlFor={`minutes-${i}`} error={errors[`lines.${i}.minutes`]}><input id={`minutes-${i}`} inputMode="numeric" maxLength={4} autoComplete="off" className="num" value={l.minutes} onChange={(e) => change(i, { minutes: e.target.value })} /></Field>
                        : <><Field label="Help for the writer" unit="can stay empty" htmlFor={`help-${i}`} error={errors[`lines.${i}.help`]}><input id={`help-${i}`} maxLength={200} autoComplete="off" value={l.help} onChange={(e) => change(i, { help: e.target.value })} /></Field><Tick on={l.must} onFlip={() => change(i, { must: !l.must })}>Part {i + 1} cannot stay empty</Tick></>}
                    {d.lines.length > 1 && <Button quiet icon={X} className={`${small} justify-self-start`} aria-label={`Take away ${set ? 'line' : 'part'} ${i + 1}`} onClick={() => form.setData('lines', d.lines.filter((_, j) => j !== i))}>Take away</Button>}
                </fieldset>)}
                {wrong(errors.lines)}
                {d.lines.length < p.most[kind] && <Button quiet icon={Plus} className="justify-self-start" onClick={() => form.setData('lines', [...d.lines, empty()])}>{set ? 'One more line' : 'One more part'}</Button>}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
            </form>
        </Card>
    );
}

function One({ p, f, onNew }: { p: Page; f: HourForm; onNew: () => void }) {
    const form = useForm({ read: false as boolean });
    return (
        <li data-area={f.signed ? 'money' : 'day'} className="grid content-start gap-3 rounded-3xl border-[1.5px] border-line bg-white p-4">
            <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{f.name}</h3><Pill area={f.signed ? 'money' : 'day'} icon={f.signed ? Signature : undefined}>{f.signed ? 'Signed' : f.replaces ? 'New version, not signed' : 'Not signed'}</Pill></div>
            <ol className="grid gap-1.5">{f.lines.map((l) => <li key={l.key} className="border-b border-line pb-1.5 break-words last:border-0"><b>{l.words}</b><span className="block text-mute">{f.kind === 'set' ? `${hourKinds[l.kind as HourKind]}. ${l.minutes === null ? 'No time' : `At the latest ${l.minutes} min after the door`}` : [l.must ? 'Cannot stay empty' : 'Can stay empty', l.help].filter(Boolean).join('. ')}</span></li>)}</ol>
            <p className="text-mute">Written by {f.by}, {day(f.at.slice(0, 10))}. {f.signed ? `Signed by ${f.signed.by}, ${day(f.signed.at.slice(0, 10))}.${f.kind === 'set' ? ` Used for ${f.used} ${f.used === 1 ? 'patient' : 'patients'}.` : ''}` : 'Nobody can use it yet.'}</p>
            {!f.signed && p.can.sign && (f.byId === p.me ? <p className="rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Another doctor has to read and sign it.</p> : <form noValidate className="grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/first-hour/forms/${f.id}/sign`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every line and every time, and I agree</Tick>{wrong(form.errors.read)}<Button type="submit" icon={Signature} aria-label={`Sign it: ${f.name}`} disabled={form.processing}>Sign it</Button></form>)}
            {p.can.write && <div className="flex flex-wrap gap-2.5">{f.signed && <Button quiet icon={Pencil} className={small} aria-label={`New version of ${f.name}`} onClick={onNew}>New version</Button>}<Button quiet icon={X} className={small} aria-label={`Take away ${f.name}`} onClick={() => router.post(`/centre/first-hour/forms/${f.id}/off`, {}, { preserveScroll: true })}>Take away</Button></div>}
        </li>
    );
}

/** Sets for the first hour, and the order in which everybody hands over. Signed, they stay as they are. */
export default function HourForms({ page: p, ...frame }: CentreFrame & { page: Page }) {
    const [writes, setWrites] = useState<{ kind: Kind; old?: HourForm } | null>(null);
    const begin = (kind: Kind, old?: HourForm) => { setWrites({ kind, old }); window.scrollTo(0, 0); };
    const of = (kind: Kind) => p.forms.filter((f) => f.kind === kind);
    const signed = p.forms.filter((f) => f.signed).length;
    return (
        <CentreShell at="firstHour" title="Sets and handover" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/first-hour')}>First hour</Button></div>
            {writes ? <Write key={writes.old?.id ?? writes.kind} p={p} kind={writes.kind} old={writes.old} onDone={() => setWrites(null)} /> : <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{p.forms.length === 0 ? 'Nothing is written yet' : `${signed} of ${p.forms.length} can be used`}</h2><p className="mt-1 text-lg">One person writes, a doctor reads and signs. A change is a new version.</p></div>{p.can.write && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => begin('set')}>Write a set</Button>}</section>}
            {(['set', 'handover'] as Kind[]).map((k) => <Card key={k} area={k === 'set' ? 'centres' : 'support'} title={k === 'set' ? 'Sets' : 'Order of the handover'} note={k === 'set' ? 'Opened with one tap for a patient' : 'One for the whole department'} className="mt-4" action={k === 'handover' && p.can.write && !writes ? <Button quiet icon={Pencil} className={small} onClick={() => begin('handover', of('handover').find((f) => f.signed) ?? of('handover')[0])}>{of(k).length ? 'Write a new order' : 'Write the order'}</Button> : undefined}>
                {of(k).length === 0 ? <p>{k === 'set' ? 'No set yet. Until then everybody writes single lines.' : 'No order yet. Until then a handover is one free text.'}</p> : <ul className="grid gap-4 lg:grid-cols-2">{of(k).map((f) => <One key={f.id} p={p} f={f} onNew={() => begin(k, f)} />)}</ul>}</Card>)}
        </CentreShell>
    );
}
