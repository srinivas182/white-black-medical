import type { CareSheetsPage, LastSheetBody } from '@bwm/domain/close-care';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, FileText, Pencil, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { SheetCard } from '@/kit/caresheets';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { taken } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

function Write({ old, onDone }: { old?: LastSheetBody; onDone: () => void }) {
    const empty = { words: '', who: '', paper: false };
    const form = useForm({ steps: old?.steps.map((s) => ({ words: s.words, who: s.who, paper: s.paper })) ?? [empty] });
    const [e, steps] = [form.errors as Record<string, string | undefined>, form.data.steps];
    const set = (v: typeof steps) => { form.setData('steps', v); form.clearErrors(); };
    const one = (i: number, more: Partial<typeof empty>) => set(steps.map((s, j) => (j === i ? { ...s, ...more } : s)));
    return (
        <Card area="setup" title="Steps and papers" note="In the order of your hospital. We propose none" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/centre/beds/last/sheets', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {steps.map((s, i) => <div key={i} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="grid items-end gap-3 sm:grid-cols-[1fr_14rem_auto]"><Field label={`Step ${i + 1}`} htmlFor={`l-${i}`} error={e[`steps.${i}.words`]}><input id={`l-${i}`} maxLength={200} autoComplete="off" value={s.words} onChange={(x) => one(i, { words: x.target.value })} /></Field><Field label="Who does it?" unit="can stay empty" htmlFor={`l-w${i}`} error={e[`steps.${i}.who`]}><input id={`l-w${i}`} maxLength={80} autoComplete="off" value={s.who} onChange={(x) => one(i, { who: x.target.value })} /></Field>{steps.length > 1 && <Button quiet icon={X} aria-label={`Take out step ${i + 1}`} onClick={() => set(steps.filter((_, j) => j !== i))}>{''}</Button>}</div><Tick on={s.paper} onFlip={() => one(i, { paper: !s.paper })}>It is a paper that somebody fills in</Tick></div>)}
            <Button quiet icon={Plus} onClick={() => set([...steps, empty])}>One more step</Button>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div></form></Card>
    );
}

export default function LastSheets({ page: p, ...frame }: CentreFrame & { page: CareSheetsPage<LastSheetBody> }) {
    const [write, setWrite] = useState(false);
    return (
        <CentreShell at="beds" title="Steps and papers" frame={frame}>
            <Button quiet icon={ArrowLeft} className="mb-4" onClick={() => router.visit('/centre/beds/last')}>When somebody has died</Button>
            {write ? <Write old={p.sheets[0]?.body} onDone={() => setWrite(false)} /> : <section data-area="setup" className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">What your hospital does</h2><p className="mt-1 text-lg">Which steps, which papers, and who. A health lawyer knows which papers the law wants. This page replaces none of them.</p>{p.can.write && <Button quiet={p.sheets.length > 0} icon={Pencil} className="mt-4" onClick={() => setWrite(true)}>{p.sheets.length > 0 ? 'Change it' : 'Write the steps'}</Button>}</section>}
            <div className="grid items-start gap-4 lg:grid-cols-2">{p.sheets.map((s) => <SheetCard key={s.id} p={p} s={s} onChange={() => { setWrite(true); window.scrollTo(0, 0); }}><ol className="grid list-decimal gap-2 pl-6">{s.body.steps.map((x) => <li key={x.key} className="break-words">{x.paper && <FileText size={18} aria-label="Paper" className="mr-1.5 inline align-text-bottom" />}{x.words}{x.who && <span className="text-mute"> ({x.who})</span>}</li>)}</ol></SheetCard>)}</div>
        </CentreShell>
    );
}
