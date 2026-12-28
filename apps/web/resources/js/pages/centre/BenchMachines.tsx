import { machineWords, rangeWords, type Level, type MachineFull } from '@bwm/domain/lab-results';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Cable, Check, CircleX, Gauge, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { LineChart } from '@/kit/charts';
import { NothingYet, when } from '@/kit/lab';
import type { CentreFrame } from '@/kit/page';
import { small, taken, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Errors = Record<string, string | undefined>;

function CheckForm({ m, onDone }: { m: MachineFull; onDone: () => void }) {
    const form = useForm({ values: {} as Record<string, string>, words: '' });
    const errors = form.errors as Errors;
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/bench/machines/${m.id}/check`, { preserveScroll: true, onSuccess: () => onDone() }); }}>
            <p>Put the control in, and type what the machine shows. Do not type what it should show.</p>
            <div className="grid gap-3 sm:grid-cols-2">{m.levels.map((l) => <Field key={l.key} label={l.name} unit={`${l.unit ? `${l.unit}, ` : ''}${rangeWords(l)}`} htmlFor={`c-${l.key}`} error={errors[`values.${l.key}`]}><input id={`c-${l.key}`} inputMode="decimal" maxLength={12} autoComplete="off" className="font-head !text-xl !font-bold" value={form.data.values[l.key] ?? ''} onChange={(e) => { form.setData('values', { ...form.data.values, [l.key]: e.target.value }); form.clearErrors(`values.${l.key}` as 'values'); }} /></Field>)}</div>
            <Field label="What do you do about it?" unit="needed when it is outside the limits" htmlFor={`cw-${m.id}`} error={errors.words}><input id={`cw-${m.id}`} maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save the check</Button></div>
        </form>
    );
}

function MachineForm({ old, onDone }: { old: MachineFull | null; onDone: () => void }) {
    const form = useForm({ id: old?.id ?? null, name: old?.name ?? '', hours: old ? String(old.hours) : '24', active: old?.active ?? true, copied: false as boolean, levels: (old?.levels ?? [{ name: '', unit: '', low: '', high: '' }]) as Level[] });
    const errors = form.errors as Errors;
    const set = (i: number, more: Partial<Level>) => { form.setData('levels', form.data.levels.map((l, k) => (k === i ? { ...l, ...more } : l))); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/bench/machines', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Machine" htmlFor="m-name" error={errors.name}><input id="m-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
                <Field label="A good check counts for" unit="hours. Your laboratory decides" htmlFor="m-hours" error={errors.hours}><input id="m-hours" inputMode="numeric" maxLength={3} value={form.data.hours} onChange={(e) => { form.setData('hours', e.target.value.replace(/\D/g, '')); form.clearErrors('hours'); }} /></Field></div>
            <fieldset className="grid gap-3"><legend className="mb-1.5 font-semibold">What is measured in a check? Copy the limits from the paper of the control</legend>{form.data.levels.map((l, i) => (
                <div key={i} className="grid gap-2.5 rounded-2xl bg-white p-3 sm:grid-cols-[2fr_1fr_1fr_1fr_auto] sm:items-end">
                    <Field label="Name" htmlFor={`l-n-${i}`}><input id={`l-n-${i}`} maxLength={60} placeholder="Sugar, low control" value={l.name} onChange={(e) => set(i, { name: e.target.value })} /></Field><Field label="Unit" htmlFor={`l-u-${i}`}><input id={`l-u-${i}`} maxLength={20} value={l.unit} onChange={(e) => set(i, { unit: e.target.value })} /></Field>
                    <Field label="From" htmlFor={`l-l-${i}`}><input id={`l-l-${i}`} inputMode="decimal" maxLength={12} value={l.low} onChange={(e) => set(i, { low: e.target.value })} /></Field><Field label="To" htmlFor={`l-h-${i}`}><input id={`l-h-${i}`} inputMode="decimal" maxLength={12} value={l.high} onChange={(e) => set(i, { high: e.target.value })} /></Field>
                    {form.data.levels.length > 1 && <Button quiet icon={Trash2} aria-label={`Leave out line ${i + 1}`} onClick={() => form.setData('levels', form.data.levels.filter((_, k) => k !== i))}>Out</Button>}
                    {wrong(errors[`levels.${i}`] ?? errors[`levels.${i}.name`] ?? errors[`levels.${i}.low`] ?? errors[`levels.${i}.high`])}
                </div>))}<Button quiet icon={Plus} className={`${small} justify-self-start`} onClick={() => form.setData('levels', [...form.data.levels, { name: '', unit: '', low: '', high: '' }])}>One more</Button></fieldset>
            {old && <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />We use it now</label>}
            <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.copied} onChange={(e) => { form.setData('copied', e.target.checked); form.clearErrors('copied'); }} className="!size-6 !min-h-0 shrink-0" />I have compared the limits with the paper</label>{wrong(errors.copied)}</div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the machine</Button></div>
        </form>
    );
}

function Machine({ m, may, talks }: { m: MachineFull; may: { check: boolean; setUp: boolean }; talks: boolean }) {
    const [open, setOpen] = useState<'' | 'check' | 'close' | 'edit'>('');
    const [area, words] = machineWords[m.state];
    return (
        <Card area={m.state === 'ready' ? 'money' : 'day'} title={m.name} note={m.active ? `A good check counts for ${m.hours} hours` : 'Not used any more'}>
            <div className="mb-3 flex flex-wrap items-center gap-2"><Pill area={area}>{words}</Pill><span className="break-words">{m.state === 'ready' ? `Good until ${when(m.until!)}` : m.words || 'Nobody can type a result for it before a good check'}{m.waits > 0 && `. ${m.waits} ${m.waits === 1 ? 'test waits' : 'tests wait'}`}</span></div>
            {open === '' && <div className="flex flex-wrap gap-2.5">{may.check && m.active && <Button icon={Gauge} aria-label={`Check ${m.name}`} onClick={() => setOpen('check')}>Check it</Button>}{may.check && m.active && m.state === 'ready' && <Button quiet icon={CircleX} aria-label={`Close ${m.name}`} onClick={() => setOpen('close')}>Close it</Button>}{may.setUp && <Button quiet aria-label={`Change ${m.name}`} onClick={() => setOpen('edit')}>Change</Button>}{may.setUp && talks && m.active && <Button quiet icon={Cable} aria-label={`How ${m.name} sends`} onClick={() => router.visit(`/centre/bench/machines/${m.id}/link`)}>How it sends</Button>}</div>}
            {open === 'check' && <CheckForm m={m} onDone={() => setOpen('')} />}
            {open === 'close' && <WordsForm path={`/centre/bench/machines/${m.id}/close`} label="What is wrong with it?" button="Close it" onDone={() => setOpen('')} />}
            {open === 'edit' && <MachineForm old={m} onDone={() => setOpen('')} />}
            {m.trend.filter((t) => t.values.length > 1).map((t) => { const l = m.levels.find((x) => x.key === t.key)!; const low = Number(l.low); return <div key={t.key} className="mt-4"><h3 className="text-lg">{l.name}</h3><p className="text-mute">Last {t.values.length} checks{l.unit && `, ${l.unit}`}. Limits {rangeWords(l)}</p><LineChart label={`${l.name}, last checks`} labels={t.labels} series={[{ name: l.name, values: t.values }]} target={{ value: Number(l.high), name: 'Upper limit' }} from={Math.min(low, ...t.values)} /></div>; })}
            {m.checks.length > 0 && <details className="mt-3"><summary className="min-h-11 cursor-pointer py-2 font-semibold">Last checks</summary><ul className="grid gap-2">{m.checks.map((c) => <li key={c.id} className="border-b border-line pb-2 break-words last:border-0"><b>{c.kind === 'closed' ? 'Closed' : c.ok ? 'Good' : 'Failed'}</b>{c.values.length > 0 && `: ${c.values.map((v) => `${v.name} ${v.value}${v.ok ? '' : ' (outside)'}`).join(', ')}`}{c.words && `. ${c.words}`}<span className="block text-mute">{when(c.at)}, {c.by}</span></li>)}</ul></details>}
        </Card>
    );
}

export default function BenchMachines({ page: p, ...frame }: CentreFrame & { page: { machines: MachineFull[]; may: { check: boolean; setUp: boolean } } }) {
    const [add, setAdd] = useState(false);
    const shut = p.machines.filter((m) => m.active && m.state !== 'ready').length;
    return (
        <CentreShell at="bench" title="Machines" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(p.may.check ? '/centre/bench' : '/centre/tests/setup')}>{p.may.check ? 'Laboratory' : 'Back'}</Button></div>
            <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{shut ? `${shut} ${shut === 1 ? 'machine needs' : 'machines need'} a check` : p.machines.length ? 'Every machine is right' : 'No machine yet'}</h2><p className="mt-1 text-lg">When a check fails, the machine closes. What it measured since the last good check is looked at again.</p></div>{p.may.setUp && !add && <Button icon={Plus} className="max-sm:w-full" onClick={() => setAdd(true)}>Add a machine</Button>}</section>
            {add && <Card title="New machine" className="mb-4"><MachineForm old={null} onDone={() => setAdd(false)} /></Card>}
            {p.machines.length ? <div className="grid items-start gap-4 lg:grid-cols-2">{p.machines.map((m) => <Machine key={m.id} m={m} may={p.may} talks={frame.new.includes('lab-machines')} />)}</div> : <NothingYet>Tests by hand need no machine. Add one, and choose it at each test that it does.</NothingYet>}
        </CentreShell>
    );
}
