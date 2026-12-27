import { pasted } from '@bwm/domain/checks';
import { everyWords, hands, lineMost, startLists, type CheckListFull } from '@bwm/domain/quality';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, ClipboardPaste, Hand, ListChecks, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Choice, Field } from '@/kit/ui';

export default function QualityList({ old, ...frame }: CentreFrame & { old: CheckListFull | null }) {
    const form = useForm({ name: old?.name ?? '', kind: old?.kind ?? ('ticks' as 'ticks' | 'hands'), lines: old && old.kind === 'ticks' ? old.lines.map((l) => l.text) : [''], every: String(old?.every ?? 7), active: old?.active ?? true });
    const [paste, setPaste] = useState<string | null>(null);
    const [left, setLeft] = useState(0);
    const e = form.errors as Record<string, string | undefined>;
    const line = (i: number, text: string) => { form.setData('lines', form.data.lines.map((l, k) => (k === i ? text : l))); form.clearErrors(); };
    const save = () => (old ? form.put(`/centre/quality/lists/${old.id}`) : form.post('/centre/quality/lists'));
    return (
        <CentreShell at="quality" title={old ? 'Change a list' : 'New list'} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/quality')}>Quality</Button></div>
            <form noValidate className="grid max-w-4xl gap-4" onSubmit={(ev) => { ev.preventDefault(); save(); }}>
                {!old && <Card title="What do you count?"><div className="grid gap-2.5 sm:grid-cols-2">
                    <Choice on={form.data.kind === 'ticks'} onPick={() => form.setData('kind', 'ticks')} icon={ListChecks} title="Things in a room" note="Yes, no, or not here" />
                    <Choice on={form.data.kind === 'hands'} onPick={() => form.setData((d) => ({ ...d, kind: 'hands', name: d.name || startLists.hands.name, every: String(startLists.hands.every) }))} icon={Hand} title="Clean hands" note="How often, at the five moments" />
                </div></Card>}
                <Card title="The list" note={old ? 'Walks that were done stay as they were' : undefined}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Name" htmlFor="q-name" error={e.name}><input id="q-name" autoComplete="off" maxLength={80} value={form.data.name} onChange={(ev) => { form.setData('name', ev.target.value); form.clearErrors(); }} /></Field>
                        <Field label="How often" htmlFor="q-every" error={e.every}><select id="q-every" value={form.data.every} onChange={(ev) => form.setData('every', ev.target.value)}>{Object.entries(everyWords).sort((a, b) => Number(a[0]) - Number(b[0])).map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select></Field>
                    </div>
                    {form.data.kind === 'hands' ? <><p className="mt-4 font-semibold">The five moments of the World Health Organization, in our words:</p><ol className="mt-1.5 grid list-inside list-decimal gap-1">{hands.map((h) => <li key={h.key}>{h.text}</li>)}</ol></> : (
                        <fieldset className="mt-4"><legend className="mb-1.5 font-semibold">Lines, so that yes is always good</legend>
                            {!old && form.data.lines.join('') === '' && <div className="mb-3 flex flex-wrap items-center gap-2.5"><span className="text-mute">Begin with an example and change it:</span>{[startLists.room, startLists.tools].map((s) => <Button key={s.name} quiet className="!min-h-11" onClick={() => form.setData((d) => ({ ...d, name: d.name || s.name, lines: s.lines, every: String(s.every) }))}>{s.name}</Button>)}</div>}
                            <ul className="grid gap-2">{form.data.lines.map((l, i) => <li key={i} className="flex gap-2"><label htmlFor={`q-${i}`} className="sr-only">Line {i + 1}</label><input id={`q-${i}`} autoComplete="off" maxLength={160} value={l} onChange={(ev) => line(i, ev.target.value)} />{form.data.lines.length > 1 && <Button quiet className="!px-3" aria-label={`Take out line ${i + 1}`} onClick={() => form.setData('lines', form.data.lines.filter((_, k) => k !== i))}><Trash2 size={19} aria-hidden /></Button>}</li>)}</ul>
                            {(e.lines ?? Object.entries(e).find(([k]) => k.startsWith('lines.'))?.[1]) && <p role="alert" className="mt-1.5 font-semibold text-bad">{e.lines ?? Object.entries(e).find(([k]) => k.startsWith('lines.'))?.[1]}</p>}
                            {form.data.lines.length < lineMost && <Button quiet icon={Plus} className="mt-3 mr-2.5 !min-h-11" onClick={() => form.setData('lines', [...form.data.lines, ''])}>One more line</Button>}
                            {paste === null ? <Button quiet icon={ClipboardPaste} className="mt-3 !min-h-11" onClick={() => setPaste('')}>Paste a list</Button> : <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5"><Field label="Your own list" unit="one point in each line" htmlFor="q-paste"><textarea id="q-paste" rows={6} value={paste} onChange={(ev) => setPaste(ev.target.value)} /></Field><p className="text-mute">Numbers and dots in front go away. Paste only what you may use: a standard can belong to somebody.</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setPaste(null)}>Back</Button><Button icon={Check} onClick={() => { const had = form.data.lines.filter((x) => x.trim() !== ''); const made = pasted(paste, lineMost - had.length); form.setData('lines', made.lines.length ? [...had, ...made.lines] : form.data.lines); form.clearErrors(); setLeft(made.left); setPaste(null); }}>Make lines of it</Button></div></div>}
                            {left > 0 && <p aria-live="polite" className="mt-2 font-semibold">{left} {left === 1 ? 'line' : 'lines'} did not fit. Make a second list for them.</p>}
                        </fieldset>
                    )}
                    {old && <label className="mt-4 flex min-h-12 cursor-pointer items-center gap-3"><input type="checkbox" className="!min-h-0 size-6 shrink-0 accent-[var(--k)]" checked={form.data.active} onChange={(ev) => form.setData('active', ev.target.checked)} /><span>We use this list</span></label>}
                </Card>
                <p className="text-mute">These examples are ours. They are not an inspection list of the Office of Health Standards Compliance.</p>
                <div className="flex flex-wrap gap-2.5 max-sm:*:flex-auto"><Button quiet onClick={() => router.visit('/centre/quality')}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save the list</Button></div>
            </form>
        </CentreShell>
    );
}
