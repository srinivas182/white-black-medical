import { dues, type Due, type SetsPage, type WardSet } from '@bwm/domain/ward-round';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil, Plus, Signature, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Kind = 'test' | 'task' | 'think';
interface Line { kind: Kind; words: string; test: string; due: Due | '' }
const kinds: [Kind, string][] = [['task', 'Task for the ward'], ['test', 'Test'], ['think', 'Something to think of']];
const dueList = Object.entries(dues) as [Due, string][];

function Write({ p, old, onDone }: { p: SetsPage; old?: WardSet; onDone: () => void }) {
    const form = useForm<{ name: string; lines: Line[] }>({ name: old?.name ?? '', lines: old?.lines.filter((l) => !l.gone).map((l) => ({ kind: l.kind, words: l.words, test: l.test ?? '', due: l.due })) ?? [{ kind: 'task', words: '', test: '', due: 'today' }] });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const set = (i: number, more: Partial<Line>) => { form.setData('lines', d.lines.map((l, j) => (j === i ? { ...l, ...more } : l))); form.clearErrors(); };
    return (
        <Card area="setup" title={old ? `New version: ${old.name}` : 'Write a set'} note="Your hospital decides what stands in it. Nothing comes from us" className="mb-4">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ replaces: old?.id ?? null, name: x.name, lines: x.lines.map((l) => ({ ...l, words: l.kind === 'test' ? null : l.words, test: l.kind === 'test' ? l.test || null : null, due: l.kind === 'task' ? l.due : null })) }) as never); form.post('/centre/beds/sets', { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
                <Field label="Name of the set" unit="for example: first day on Ward A" htmlFor="set-name" error={errors.name}><input id="set-name" maxLength={120} autoComplete="off" value={d.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
                <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>No medicines and no doses.</b> They need a prescription, with its own checks. Tests that need a talk first cannot stand here either.</p>
                {d.lines.map((l, i) => <fieldset key={i} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-semibold">Line {i + 1}</legend>
                    <Chips label="What is it?" about={`Line ${i + 1}`} options={p.tests.length ? kinds : kinds.filter(([k]) => k !== 'test')} value={l.kind} onPick={(v) => set(i, { kind: v, due: v === 'task' ? l.due || 'today' : '' })} />
                    {l.kind === 'test' ? <Field label="Which test?" htmlFor={`test-${i}`} error={errors[`lines.${i}.test`]}><select id={`test-${i}`} value={l.test} onChange={(e) => set(i, { test: e.target.value })}><option value="">Choose a test</option>{p.tests.map((t) => <option key={t.id} value={t.id}>{t.name}, {t.lab}</option>)}</select></Field>
                        : <Field label="Words" htmlFor={`words-${i}`} error={errors[`lines.${i}.words`]}><input id={`words-${i}`} maxLength={200} autoComplete="off" value={l.words} onChange={(e) => set(i, { words: e.target.value })} /></Field>}
                    {l.kind === 'task' && <Chips label="When?" about={`Line ${i + 1}, when`} options={dueList} value={l.due} onPick={(v) => set(i, { due: v })} error={errors[`lines.${i}.due`]} />}
                    {d.lines.length > 1 && <Button quiet icon={X} className={`${small} justify-self-start`} aria-label={`Take away line ${i + 1}`} onClick={() => form.setData('lines', d.lines.filter((_, j) => j !== i))}>Take away</Button>}
                </fieldset>)}
                {wrong(errors.lines)}
                {d.lines.length < p.most && <Button quiet icon={Plus} className="justify-self-start" onClick={() => form.setData('lines', [...d.lines, { kind: 'task', words: '', test: '', due: 'today' }])}>One more line</Button>}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
            </form>
        </Card>
    );
}

function One({ p, s, onNew }: { p: SetsPage; s: WardSet; onNew: () => void }) {
    const form = useForm({ read: false as boolean });
    return (
        <li data-area={s.signed ? 'money' : 'day'} className="grid content-start gap-3 rounded-3xl border-[1.5px] border-line bg-white p-4">
            <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{s.name}</h3><Pill area={s.signed ? 'money' : 'day'} icon={s.signed ? Signature : undefined}>{s.signed ? 'Signed' : s.replaces ? 'New version, not signed' : 'Not signed'}</Pill></div>
            <ul className="grid gap-1.5">{s.lines.map((l) => <li key={l.key} className="border-b border-line pb-1.5 break-words last:border-0"><b>{l.words}</b><span className="block text-mute">{l.gone ? 'Not on the list of tests any more' : l.kind === 'test' ? 'Test' : l.kind === 'think' ? 'To think of' : dues[l.due as Due]}</span></li>)}</ul>
            <p className="text-mute">Written by {s.by}, {day(s.at)}. {s.signed ? `Signed by ${s.signed.by}, ${day(s.signed.at)}. Used ${s.used === 1 ? 'once' : `${s.used} times`}` : 'Nobody can use it yet'}</p>
            {!s.signed && p.can.sign && (s.byId === p.me ? <p className="rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Another doctor has to read and sign it.</p> : <form noValidate className="grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/beds/sets/${s.id}/sign`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every line, and I agree</Tick>{wrong(form.errors.read)}<Button type="submit" icon={Signature} aria-label={`Sign ${s.name}`} disabled={form.processing}>Sign it</Button></form>)}
            {p.can.write && <div className="flex flex-wrap gap-2.5">{s.signed && <Button quiet icon={Pencil} className={small} aria-label={`New version of ${s.name}`} onClick={onNew}>New version</Button>}<Button quiet icon={X} className={small} aria-label={`Take away ${s.name}`} onClick={() => router.post(`/centre/beds/sets/${s.id}/off`, {}, { preserveScroll: true })}>Take away</Button></div>}
        </li>
    );
}

/** What belongs together, written by the hospital. Signed, it stays as it is. */
export default function WardSets({ page: p, ...frame }: CentreFrame & { page: SetsPage }) {
    const [writes, setWrites] = useState<'' | 'new' | WardSet>('');
    const begin = (x: 'new' | WardSet) => { setWrites(x); window.scrollTo(0, 0); };
    const signed = p.sets.filter((s) => s.signed).length;
    return (
        <CentreShell at="beds" title="Sets of orders" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/round')}>The round</Button></div>
            {writes ? <Write key={writes === 'new' ? 'new' : writes.id} p={p} old={writes === 'new' ? undefined : writes} onDone={() => setWrites('')} /> : (
                <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{p.sets.length === 0 ? 'No sets yet' : `${signed} of ${p.sets.length} can be used`}</h2><p className="mt-1 text-lg">A set only fills in. On the round the doctor ticks each line.</p></div>{p.can.write && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => begin('new')}>Write a set</Button>}</section>)}
            {p.sets.length > 0 && <ul className="grid gap-4 lg:grid-cols-2">{p.sets.map((s) => <One key={s.id} p={p} s={s} onNew={() => begin(s)} />)}</ul>}
        </CentreShell>
    );
}
