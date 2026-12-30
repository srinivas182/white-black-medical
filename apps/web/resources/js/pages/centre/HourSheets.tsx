import { everyWords, lineKinds, type CareSheet, type CareSheetsPage, type HourSheetBody, type LineKind } from '@bwm/domain/close-care';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { SheetCard } from '@/kit/caresheets';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { taken } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

type Sheet = CareSheet<HourSheetBody>;

function Write({ old, onDone }: { old: Sheet | null; onDone: () => void }) {
    const empty = { title: '', kind: 'number' as LineKind, unit: '' };
    const form = useForm({ replaces: old ? (old.signed ? old.id : old.replaces) : null, name: old?.name ?? '', every: String(old?.body.every ?? ''), lines: old?.body.lines.map((l) => ({ title: l.title, kind: l.kind, unit: l.unit })) ?? [empty] });
    const [e, d] = [form.errors as Record<string, string | undefined>, form.data];
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    const line = (i: number, more: Partial<typeof empty>) => set({ lines: d.lines.map((l, j) => (j === i ? { ...l, ...more } : l)) });
    return (
        <Card area="setup" title={old ? 'Change the sheet' : 'A new sheet'} note="We propose no line and no limit" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/centre/beds/hours/sheets', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-4 sm:grid-cols-2"><Field label="Name" htmlFor="s-name" error={e.name}><input id="s-name" maxLength={80} autoComplete="off" value={d.name} onChange={(x) => set({ name: x.target.value })} /></Field><Field label="How often?" htmlFor="s-every" error={e.every}><select id="s-every" value={d.every} onChange={(x) => set({ every: x.target.value })}><option value="">Choose</option>{Object.entries(everyWords).map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></Field></div>
            {d.lines.map((l, i) => <div key={i} className="grid items-end gap-3 rounded-2xl border-[1.5px] border-line p-3.5 sm:grid-cols-[1fr_11rem_7rem_auto]"><Field label={`Line ${i + 1}`} htmlFor={`s-l${i}`} error={e[`lines.${i}.title`]}><input id={`s-l${i}`} maxLength={60} autoComplete="off" value={l.title} onChange={(x) => line(i, { title: x.target.value })} /></Field><Field label="What is it?" htmlFor={`s-k${i}`} error={e[`lines.${i}.kind`]}><select id={`s-k${i}`} value={l.kind} onChange={(x) => line(i, { kind: x.target.value as LineKind })}>{Object.entries(lineKinds).map(([k, w]) => <option key={k} value={k}>{w}</option>)}</select></Field>{l.kind === 'words' ? <span /> : <Field label="Unit" htmlFor={`s-u${i}`} error={e[`lines.${i}.unit`]}><input id={`s-u${i}`} maxLength={20} autoComplete="off" value={l.unit} onChange={(x) => line(i, { unit: x.target.value })} /></Field>}{d.lines.length > 1 && <Button quiet icon={X} aria-label={`Take out line ${i + 1}`} onClick={() => set({ lines: d.lines.filter((_, j) => j !== i) })}>{''}</Button>}</div>)}
            <Button quiet icon={Plus} onClick={() => set({ lines: [...d.lines, empty] })}>One more line</Button>
            <p className="text-mute">Pulse, blood pressure, breaths, temperature and oxygen are not needed here. They come from what is measured on the ward.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
        </form></Card>
    );
}

export default function HourSheets({ page: p, ...frame }: CentreFrame & { page: CareSheetsPage<HourSheetBody> }) {
    const [write, setWrite] = useState<Sheet | 'new' | null>(null);
    const begin = (x: Sheet | 'new') => { setWrite(x); window.scrollTo(0, 0); };
    return (
        <CentreShell at="beds" title="Sheets by the hour" frame={frame}>
            <Button quiet icon={ArrowLeft} className="mb-4" onClick={() => router.visit('/centre/beds/hours')}>By the hour</Button>
            {write ? <Write old={write === 'new' ? null : write} onDone={() => setWrite(null)} /> : <section data-area={p.sheets.some((s) => s.signed) ? 'money' : 'day'} className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{p.sheets.some((s) => s.signed) ? 'What your hospital looks at by the hour' : 'No sheet is signed yet'}</h2><p className="mt-1 text-lg">Your hospital writes every line, and a doctor who did not write it signs.</p>{p.can.write && <Button icon={Plus} className="mt-4 max-sm:w-full" onClick={() => begin('new')}>A new sheet</Button>}</section>}
            <div className="grid items-start gap-4 lg:grid-cols-2">{p.sheets.map((s) => <SheetCard key={s.id} p={p} s={s} onChange={() => begin(s)}><p className="mb-2 font-semibold">{everyWords[String(s.body.every)]}</p><ul className="grid gap-1.5">{s.body.lines.map((l) => <li key={l.key} className="flex flex-wrap justify-between gap-x-4 border-b border-line pb-1.5 last:border-0"><b className="break-words">{l.title}</b><span className="text-mute">{lineKinds[l.kind]}{l.unit && `, ${l.unit}`}</span></li>)}</ul></SheetCard>)}</div>
        </CentreShell>
    );
}
