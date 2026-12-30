import { wakeWords, type ScorePart, type SleepQuestion, type SleepRulesPage } from '@bwm/domain/sleep';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil, Plus, Printer, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Rule = SleepRulesPage['rules'][number];
type Errors = Record<string, string | undefined>;
const only = (v: string) => v.replace(/\D/g, '');

function WriteLook({ old, onDone }: { old?: SleepQuestion[]; onDone: () => void }) {
    const form = useForm({ kind: 'look', questions: (old ?? [{ key: '', words: '', look: '' }]) as SleepQuestion[] });
    const [e, qs] = [form.errors as Errors, form.data.questions];
    const set = (v: SleepQuestion[]) => { form.setData('questions', v); form.clearErrors(); };
    return (
        <Card area="setup" title="Questions before an anaesthesia" note="Each has the answers yes, no, and nobody knows" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/centre/sleep/rules', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {qs.map((q, i) => <div key={i} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex items-end gap-2"><div className="min-w-0 flex-1"><Field label={`Question ${i + 1}`} htmlFor={`q-${i}`} error={e[`questions.${i}.words`]}><input id={`q-${i}`} maxLength={200} autoComplete="off" value={q.words} onChange={(x) => set(qs.map((y, j) => (j === i ? { ...y, words: x.target.value } : y)))} /></Field></div>{qs.length > 1 && <Button quiet icon={X} aria-label={`Take out question ${i + 1}`} onClick={() => set(qs.filter((_, j) => j !== i))}>{''}</Button>}</div>
                <Chips label="Which answer needs words?" about={`Question ${i + 1} needs words after`} options={[['', 'None'], ['yes', 'Yes'], ['no', 'No']] as ['' | 'yes' | 'no', string][]} value={q.look} onPick={(look) => set(qs.map((y, j) => (j === i ? { ...y, look } : y)))} /></div>)}
            <Button quiet icon={Plus} onClick={() => set([...qs, { key: '', words: '', look: '' }])}>One more question</Button>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
        </form></Card>
    );
}

interface Part { words: string; least: string; options: { words: string; points: string }[] }
function WriteWake({ old, onDone }: { old?: Extract<Rule, { kind: 'wake' }>['body']; onDone: () => void }) {
    const empty: Part = { words: '', least: '', options: [{ words: '', points: '' }, { words: '', points: '' }] };
    const form = useForm({ kind: 'wake', name: old?.name ?? '', source: old?.source ?? '', enough: String(old?.enough ?? ''), times: String(old?.times ?? 1), again: String(old?.again ?? ''), parts: (old?.parts.map((p: ScorePart): Part => ({ words: p.words, least: p.least === null ? '' : String(p.least), options: p.options.map((o) => ({ words: o.words, points: String(o.points) })) })) ?? [empty]) });
    const [e, d] = [form.errors as Errors, form.data];
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    const part = (i: number, more: Partial<Part>) => set({ parts: d.parts.map((p, j) => (j === i ? { ...p, ...more } : p)) });
    return (
        <Card area="setup" title="The recovery score" note="We propose no score, no points and no limit" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/centre/sleep/rules', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Known scores can belong to somebody.</b> Ask first if your hospital may use one.</p>
            <div className="grid gap-4 sm:grid-cols-2"><Field label="Name of the score" htmlFor="w-name" error={e.name}><input id="w-name" maxLength={80} autoComplete="off" value={d.name} onChange={(x) => set({ name: x.target.value })} /></Field><Field label="Where is it from?" unit="and may you use it" htmlFor="w-source" error={e.source}><input id="w-source" maxLength={200} autoComplete="off" value={d.source} onChange={(x) => set({ source: x.target.value })} /></Field></div>
            {d.parts.map((p, i) => <fieldset key={i} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-head text-lg font-bold">Line {i + 1}</legend><Field label="What does somebody look at?" htmlFor={`w-p${i}`} error={e[`parts.${i}.words`]}><input id={`w-p${i}`} maxLength={120} autoComplete="off" value={p.words} onChange={(x) => part(i, { words: x.target.value })} /></Field>
                {p.options.map((o, k) => <div key={k} className="grid grid-cols-[1fr_5rem_auto] items-end gap-2"><Field label={`Answer ${k + 1}`} htmlFor={`w-p${i}o${k}`} error={e[`parts.${i}.options.${k}.words`]}><input id={`w-p${i}o${k}`} maxLength={160} autoComplete="off" value={o.words} onChange={(x) => part(i, { options: p.options.map((y, j) => (j === k ? { ...y, words: x.target.value } : y)) })} /></Field><Field label="Points" htmlFor={`w-p${i}n${k}`} error={e[`parts.${i}.options.${k}.points`]}><input id={`w-p${i}n${k}`} inputMode="numeric" maxLength={3} value={o.points} onChange={(x) => part(i, { options: p.options.map((y, j) => (j === k ? { ...y, points: only(x.target.value) } : y)) })} /></Field>{p.options.length > 2 ? <Button quiet icon={X} aria-label={`Take out answer ${k + 1} of line ${i + 1}`} onClick={() => part(i, { options: p.options.filter((_, j) => j !== k) })}>{''}</Button> : <span />}</div>)}
                <div className="flex flex-wrap items-end gap-3"><Button quiet icon={Plus} className={small} onClick={() => part(i, { options: [...p.options, { words: '', points: '' }] })}>One more answer</Button>{d.parts.length > 1 && <Button quiet icon={X} className={small} onClick={() => set({ parts: d.parts.filter((_, j) => j !== i) })}>Take out line {i + 1}</Button>}</div>
                <Field label="At least so many points here" unit="can stay empty" htmlFor={`w-p${i}l`} error={e[`parts.${i}.least`]}><input id={`w-p${i}l`} inputMode="numeric" maxLength={3} className="!w-28" value={p.least} onChange={(x) => part(i, { least: only(x.target.value) })} /></Field></fieldset>)}
            <Button quiet icon={Plus} onClick={() => set({ parts: [...d.parts, empty] })}>One more line</Button>
            <div className="grid gap-4 sm:grid-cols-3"><Field label="Enough to leave" unit="points" htmlFor="w-enough" error={e.enough}><input id="w-enough" inputMode="numeric" maxLength={4} value={d.enough} onChange={(x) => set({ enough: only(x.target.value) })} /></Field><Field label="Times in a row" htmlFor="w-times" error={e.times}><input id="w-times" inputMode="numeric" maxLength={1} value={d.times} onChange={(x) => set({ times: only(x.target.value) })} /></Field><Field label="Again after" unit="minutes" htmlFor="w-again" error={e.again}><input id="w-again" inputMode="numeric" maxLength={3} value={d.again} onChange={(x) => set({ again: only(x.target.value) })} /></Field></div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
        </form></Card>
    );
}

function Shown({ p, r }: { p: SleepRulesPage; r: Rule }) {
    const form = useForm({ read: false as boolean });
    return (
        <Card area={r.signed ? 'money' : 'day'} title={r.kind === 'look' ? 'Questions before' : r.body.name} note={`Written by ${r.by}, ${day(r.at.slice(0, 10))}.${r.signed ? ` Signed by ${r.signed.by}, ${day(r.signed.at.slice(0, 10))}` : ' Nobody can use it yet'}`} action={<Pill area={r.signed ? 'money' : 'day'}>{r.signed ? 'Counts now' : 'Not signed'}</Pill>}>
            {r.kind === 'look' ? <ol className="grid list-decimal gap-1.5 pl-6">{r.body.questions.map((q) => <li key={q.key} className="break-words">{q.words}{q.look && <span className="text-mute"> (words after "{q.look}")</span>}</li>)}</ol>
                : <><p className="mb-2"><b>{wakeWords(r.body)}</b> Source: {r.body.source}</p><ul className="grid gap-2.5">{r.body.parts.map((x) => <li key={x.key} className="break-words"><b>{x.words}</b>{x.least !== null && `, at least ${x.least}`}<span className="block">{x.options.map((o) => `${o.words}: ${o.points}`).join(' / ')}</span></li>)}</ul></>}
            {!r.signed && p.can.sign && (r.byId === p.me ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Another doctor has to read and sign it.</p> : <form noValidate className="mt-3 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/sleep/rules/${r.id}/sign`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every line, and I agree</Tick>{wrong(form.errors.read)}<Button type="submit" disabled={form.processing}>Sign it</Button></form>)}
        </Card>
    );
}

/** The hospital writes its questions and its score. Another doctor signs. */
export default function SleepRules({ page: p, ...frame }: CentreFrame & { page: SleepRulesPage }) {
    const [write, setWrite] = useState<'look' | 'wake' | null>(null);
    const of = (k: 'look' | 'wake') => p.rules.find((r) => r.kind === k);
    const [look, wake] = [of('look'), of('wake')];
    const signed = p.rules.filter((r) => r.signed).length;
    return (
        <CentreShell at="theatre" title="Questions and score" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/sleep')}>Sleep and recovery</Button><Button quiet icon={Printer} onClick={() => window.print()}>Print for the wall</Button></div>
            {write === 'look' ? <WriteLook old={look?.kind === 'look' ? look.body.questions : undefined} onDone={() => setWrite(null)} /> : write === 'wake' ? <WriteWake old={wake?.kind === 'wake' ? wake.body : undefined} onDone={() => setWrite(null)} />
                : <section data-area={signed === 2 ? 'money' : 'day'} className="hero rounded-3xl p-5 lg:p-7 print:hidden"><h2 className="text-3xl">{signed === 2 ? 'Both count' : signed === 1 ? 'One of two counts' : 'Nothing is signed yet'}</h2><p className="mt-1 text-lg">Your hospital writes every line, and another doctor signs. Nothing comes from us.</p>{p.can.write && <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet={!!look} icon={Pencil} onClick={() => setWrite('look')}>{look ? 'Change the questions' : 'Write the questions'}</Button><Button quiet={!!wake} icon={Pencil} onClick={() => setWrite('wake')}>{wake ? 'Change the score' : 'Write the score'}</Button></div>}</section>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">{p.rules.map((r) => <Shown key={r.id} p={p} r={r} />)}</div>
        </CentreShell>
    );
}
