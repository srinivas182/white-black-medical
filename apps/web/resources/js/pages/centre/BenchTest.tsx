import type { Part, PartKind, Range } from '@bwm/domain/lab-results';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BookOpenCheck, Plus, Trash2 } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, wrong } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

const range = (): Range => ({ sex: 'any', from: null, to: null, low: '', high: '', callLow: '', callHigh: '' });
const part = (): Part => ({ name: '', unit: '', kind: 'number', words: [], ranges: [range()], least: '', most: '', jump: '' });
const signs: ['' | 'odd' | 'call', string][] = [['', 'As usual'], ['odd', 'Not as usual'], ['call', 'Call now']];

/** The laboratory writes down once what comes out of a test. Every number is its own: we have none. */
export default function BenchTest({ test, choices, ...frame }: CentreFrame & { test: { id: string; name: string; careful: boolean; /** Of another laboratory. */ outside: boolean; parts: Part[]; machine: string | null; minutes: number | null; /** Null: the page for signing is not here. */ signing: { signer: 'any' | 'pathologist'; grouped: boolean } | null }; choices: { id: string; name: string }[] }) {
    const form = useForm({ parts: test.parts.length ? test.parts : [part()], machine: test.machine, minutes: test.minutes === null ? '' : String(test.minutes), copied: false as boolean, signer: test.signing?.signer ?? 'any', grouped: test.signing?.grouped ?? false });
    const errors = form.errors as Record<string, string | undefined>;
    const set = (i: number, more: Partial<Part>) => { form.setData('parts', form.data.parts.map((p, k) => (k === i ? { ...p, ...more } : p))); form.clearErrors(); };
    const error = (path: string) => errors[path] ?? Object.entries(errors).find(([k]) => k.startsWith(`${path}.`))?.[1];
    return (
        <CentreShell at="tests" title="What a result looks like" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/tests/setup')}>Laboratories and tests</Button></div>
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{test.name}</h2><p className="mt-1 flex items-start gap-2 text-lg"><BookOpenCheck aria-hidden className="mt-1 shrink-0" />{test.outside ? 'Copy names, units and ranges from a report of this laboratory. Ranges of another one can be wrong here.' : 'Copy the ranges from the papers of your own laboratory. Ranges of another one can be wrong here.'}</p></section>
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, minutes: d.minutes || null, machine: d.machine || null })); form.post(`/centre/bench/tests/${test.id}`, { preserveScroll: 'errors' }); }}>
                {form.data.parts.map((p, i) => { const about = p.name || `Value ${i + 1}`; return (
                    <Card key={i} title={about} area="setup">
                        <div className="grid gap-4">
                            <div className="grid gap-3 sm:grid-cols-[2fr_1fr]"><Field label="Name" htmlFor={`p-n-${i}`} error={errors[`parts.${i}.name`]}><input id={`p-n-${i}`} maxLength={80} autoComplete="off" value={p.name} onChange={(e) => set(i, { name: e.target.value })} /></Field><Field label="Unit" htmlFor={`p-u-${i}`}><input id={`p-u-${i}`} maxLength={20} placeholder="mmol/l" value={p.unit} onChange={(e) => set(i, { unit: e.target.value })} /></Field></div>
                            <Chips label="What comes out?" about={about} options={[['number', 'A number'], ['pick', 'One of a few words'], ['words', 'Free words']] as [PartKind, string][]} value={p.kind} onPick={(kind) => set(i, { kind, ranges: kind === 'number' && !p.ranges.length ? [range()] : p.ranges, words: kind === 'pick' && !p.words.length ? [{ word: '', flag: '' }, { word: '', flag: '' }] : p.words })} />
                            {p.kind === 'number' && <>
                                <ul className="grid gap-3">{p.ranges.map((r, k) => { const put = (more: Partial<Range>) => set(i, { ranges: p.ranges.map((x, n) => (n === k ? { ...x, ...more } : x)) }); const box = (key: 'callLow' | 'low' | 'high' | 'callHigh', label: string) => <Field label={label} htmlFor={`r-${i}-${k}-${key}`}><input id={`r-${i}-${k}-${key}`} inputMode="decimal" maxLength={12} value={r[key]} onChange={(e) => put({ [key]: e.target.value })} /></Field>; return (
                                    <li key={k} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5">
                                        <div className="grid items-end gap-3 sm:grid-cols-[auto_1fr_1fr]"><Chips label="For" about={`${about}, range ${k + 1}`} options={[['any', 'Everybody'], ['female', 'Women'], ['male', 'Men']]} value={r.sex} onPick={(sex) => put({ sex })} />
                                            <Field label="From age" unit="years" htmlFor={`r-${i}-${k}-from`}><input id={`r-${i}-${k}-from`} inputMode="numeric" maxLength={3} value={r.from ?? ''} onChange={(e) => put({ from: e.target.value === '' ? null : Number(e.target.value.replace(/\D/g, '')) })} /></Field><Field label="To age" unit="empty: no end" htmlFor={`r-${i}-${k}-to`}><input id={`r-${i}-${k}-to`} inputMode="numeric" maxLength={3} value={r.to ?? ''} onChange={(e) => put({ to: e.target.value === '' ? null : Number(e.target.value.replace(/\D/g, '')) })} /></Field></div>
                                        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">{box('callLow', 'Call if below')}{box('low', 'Range from')}{box('high', 'Range to')}{box('callHigh', 'Call if above')}</div>
                                        {wrong(error(`parts.${i}.ranges.${k}`))}{p.ranges.length > 1 && <Button quiet icon={Trash2} className={`${small} justify-self-start`} onClick={() => set(i, { ranges: p.ranges.filter((_, n) => n !== k) })}>Leave this range out</Button>}
                                    </li>); })}</ul>
                                <Button quiet icon={Plus} className={`${small} justify-self-start`} onClick={() => set(i, { ranges: [...p.ranges, range()] })}>Another range</Button>
                                <div className="grid gap-3 sm:grid-cols-2"><Field label="Hardly possible below" unit="against slips, can be empty" htmlFor={`p-l-${i}`}><input id={`p-l-${i}`} inputMode="decimal" maxLength={12} value={p.least} onChange={(e) => set(i, { least: e.target.value })} /></Field><Field label="Hardly possible above" unit="can be empty" htmlFor={`p-m-${i}`}><input id={`p-m-${i}`} inputMode="decimal" maxLength={12} value={p.most} onChange={(e) => set(i, { most: e.target.value })} /></Field></div>
                                {test.signing && <Field label="Look alone when it is this far from the last one" unit="percent, can be empty. Your laboratory decides" htmlFor={`p-j-${i}`} error={errors[`parts.${i}.jump`]}><input id={`p-j-${i}`} inputMode="numeric" maxLength={4} className="sm:!w-52" value={p.jump ?? ''} onChange={(e) => set(i, { jump: e.target.value.replace(/\D/g, '') })} /></Field>}
                            </>}
                            {p.kind === 'pick' && <><ul className="grid gap-3">{p.words.map((w, k) => <li key={k} className="grid items-end gap-3 rounded-2xl border-[1.5px] border-line p-3.5 sm:grid-cols-2"><Field label="Word" htmlFor={`w-${i}-${k}`}><input id={`w-${i}-${k}`} maxLength={60} value={w.word} onChange={(e) => set(i, { words: p.words.map((x, n) => (n === k ? { ...x, word: e.target.value } : x)) })} /></Field><Chips label="It is" about={w.word || `Word ${k + 1}`} options={signs.map(([s, t]) => [s || 'usual', t])} value={w.flag || 'usual'} onPick={(s) => set(i, { words: p.words.map((x, n) => (n === k ? { ...x, flag: s === 'usual' ? '' : s as 'odd' | 'call' } : x)) })} /></li>)}</ul>{wrong(error(`parts.${i}.words`))}<Button quiet icon={Plus} className={`${small} justify-self-start`} onClick={() => set(i, { words: [...p.words, { word: '', flag: '' }] })}>Another word</Button></>}
                            {form.data.parts.length > 1 && <Button quiet icon={Trash2} className={`${small} justify-self-start`} aria-label={`Leave out ${about}`} onClick={() => form.setData('parts', form.data.parts.filter((_, k) => k !== i))}>Leave this value out</Button>}
                        </div>
                    </Card>); })}
                <Button quiet icon={Plus} className="justify-self-start" onClick={() => form.setData('parts', [...form.data.parts, part()])}>Another value</Button>
                <Card title={test.outside ? 'Time' : 'Machine and time'}><div className="grid gap-4">{test.outside ? null : choices.length > 0 ? <Chips label="Which machine does it?" options={[['', 'By hand'], ...choices.map((m) => [m.id, m.name] as [string, string])]} value={form.data.machine ?? ''} onPick={(k) => form.setData('machine', k || null)} error={errors.machine} /> : <p>No machine is written down yet. Add it under Laboratory, Machines and checks.</p>}
                    <Field label="Promised within" unit={test.outside ? 'minutes after the laboratory has it. One day is 1440. Empty: no promise' : 'minutes after it came in. Empty: no promise'} htmlFor="minutes" error={errors.minutes}><input id="minutes" inputMode="numeric" maxLength={5} className="sm:!w-52" value={form.data.minutes} onChange={(e) => { form.setData('minutes', e.target.value.replace(/\D/g, '')); form.clearErrors('minutes'); }} /></Field></div></Card>
                {test.signing && <Card title="Who signs" area="money" note="Your laboratory decides. We have no list"><div className="grid gap-4">
                    <Chips label="Who may release it?" options={[['any', 'Every second person'], ['pathologist', 'Only a pathologist']] as ['any' | 'pathologist', string][]} value={form.data.signer} onPick={(k) => { form.setData('signer', k); form.clearErrors('signer'); }} error={errors.signer} />
                    {form.data.signer === 'pathologist' && <p className="rounded-2xl bg-k-tint p-3.5">A result that cannot wait goes out before that. The pathologist signs it later, and the doctor sees that.</p>}
                    <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.grouped} onChange={(e) => form.setData('grouped', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />Usual results may be signed together</label>
                </div></Card>}
                <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.copied} onChange={(e) => { form.setData('copied', e.target.checked); form.clearErrors('copied'); }} className="!size-6 !min-h-0 shrink-0" />I have compared every number with the papers of {test.outside ? 'this' : 'our'} laboratory</label>{wrong(errors.copied)}{wrong(errors.parts)}</div>
                <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing}>Save it</Button>
            </form>
        </CentreShell>
    );
}
