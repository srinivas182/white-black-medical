import { mostRiskParts, riskKinds, riskNumber, riskPart, riskTitles, type RiskKind, type RiskPage, type RiskRule } from '@bwm/domain/stay-medicines';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil, Plus, Signature, X } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface PartTyped { kind: RiskKind | ''; points: string; from: string; words: string }

function Write({ old, onDone }: { old?: RiskRule; onDone: () => void }) {
    const form = useForm<{ replaces: string | null; name: string; source: string; first: string; parts: PartTyped[] }>({ replaces: old?.id ?? null, name: old?.name ?? '', source: old?.source ?? '', first: old ? String(old.first) : '', parts: old?.parts.map((p) => ({ kind: p.kind, points: String(p.points), from: p.from === null ? '' : String(p.from), words: p.words.join(', ') })) ?? [{ kind: '', points: '', from: '', words: '' }] });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const set = (i: number, more: Partial<PartTyped>) => { form.setData('parts', d.parts.map((p, k) => (k === i ? { ...p, ...more } : p))); form.clearErrors(); };
    const text = (k: 'name' | 'source' | 'first', label: string, unit: string, most: number) => <Field label={label} unit={unit || undefined} htmlFor={`points-${k}`} error={errors[k]}><input id={`points-${k}`} inputMode={k === 'first' ? 'numeric' : undefined} maxLength={most} autoComplete="off" value={d[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <Card area="setup" title={old ? 'New version' : 'Write the points'} note="Copy them from the paper of your hospital. Nothing comes from us, also no word of a medicine" className="mb-4">
            <form noValidate className="grid gap-5" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, parts: x.parts.map((p) => ({ ...p, from: p.from || null, words: p.words || null })) }) as never); form.post('/centre/beds/medicines/points', { onSuccess: (p) => { if (taken(p)) onDone(); }, onError: () => window.scrollTo(0, 0) }); }}>
                {Object.keys(errors).length > 0 && <p role="alert" className="rounded-2xl bg-[#fde7ea] p-3.5 font-semibold text-bad">Not saved. Look for the red words below.</p>}
                <div className="grid gap-4 md:grid-cols-2">{text('name', 'Name', '', 120)}{text('source', 'From where are the points?', 'document, version, day', 300)}</div>
                {d.parts.map((p, i) => <fieldset key={i} className="grid min-w-0 gap-3.5 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-semibold">Line {i + 1}</legend>
                    <div className="grid gap-4 sm:grid-cols-[2fr_1fr_1fr]"><Field label="What counts?" htmlFor={`part-kind-${i}`} error={errors[`parts.${i}.kind`]}><select id={`part-kind-${i}`} value={p.kind} onChange={(e) => set(i, { kind: e.target.value as RiskKind })}><option value="" disabled>Choose</option>{riskKinds.map((k) => <option key={k} value={k}>{riskTitles[k]}</option>)}</select></Field>
                        {p.kind !== '' && riskNumber(p.kind) ? <Field label="How many?" htmlFor={`part-from-${i}`} error={errors[`parts.${i}.from`]}><input id={`part-from-${i}`} inputMode="numeric" maxLength={3} autoComplete="off" value={p.from} onChange={(e) => set(i, { from: e.target.value })} /></Field> : <span className="max-sm:hidden" />}
                        <Field label="Points" htmlFor={`part-points-${i}`} error={errors[`parts.${i}.points`]}><input id={`part-points-${i}`} inputMode="numeric" maxLength={2} autoComplete="off" value={p.points} onChange={(e) => set(i, { points: e.target.value })} /></Field></div>
                    {p.kind === 'words' && <Field label="Words" unit="with a comma between them. A part of a name is enough" htmlFor={`part-words-${i}`} error={errors[`parts.${i}.words`]}><textarea id={`part-words-${i}`} rows={2} maxLength={600} value={p.words} onChange={(e) => set(i, { words: e.target.value })} /></Field>}
                    {d.parts.length > 1 && <Button quiet icon={X} className={`${small} justify-self-start`} aria-label={`Take away line ${i + 1}`} onClick={() => form.setData('parts', d.parts.filter((_, k) => k !== i))}>Take away</Button>}</fieldset>)}
                {wrong(errors.parts)}
                {d.parts.length < mostRiskParts && <Button quiet icon={Plus} className="justify-self-start" onClick={() => form.setData('parts', [...d.parts, { kind: '', points: '', from: '', words: '' }])}>One more line</Button>}
                <div className="sm:max-w-xs">{text('first', 'From how many points: look first?', '', 3)}</div>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
            </form>
        </Card>
    );
}

function One({ p, r, onNew }: { p: RiskPage; r: RiskRule; onNew: () => void }) {
    const form = useForm({ as: '', read: false as boolean });
    const [sure, setSure] = useState(false);
    return (
        <li><Card area={r.signed ? 'money' : 'day'} title={r.name} action={<Pill area={r.signed ? 'money' : 'day'} icon={r.signed ? Signature : undefined}>{r.signed ? 'In use' : 'Not signed'}</Pill>}>
            <p className="mb-3 break-words"><b>From:</b> {r.source}</p>
            <table className="w-full text-left"><thead><tr className="border-b-[1.5px] border-line text-mute"><th scope="col" className="pb-2">What counts</th><th scope="col" className="pb-2 text-right">Points</th></tr></thead><tbody>{r.parts.map((x, i) => <tr key={i} className="border-b border-line last:border-0"><td className="py-2 pr-3 break-words">{riskPart(x)}</td><td className="num py-2 text-right font-bold">{x.points}</td></tr>)}</tbody></table>
            <p className="mt-3 rounded-2xl bg-k-tint p-3"><b>Look first</b> from {r.first} {r.first === 1 ? 'point' : 'points'}</p>
            <p className="mt-3 text-mute">Written by {r.by}, {at(r.at)}. {r.signed ? `Signed by ${r.signed.by} as ${r.signed.as}, ${at(r.signed.at)}.` : 'It counts for nobody yet.'}</p>
            {!r.signed && p.can.sign && (r.mine ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Another person, a pharmacist or a doctor, has to read and sign it.</p> : <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/beds/medicines/points/${r.id}/sign`, { preserveScroll: true }); }}>
                <Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors('read'); }}>I have compared every line with the source, and I take the responsibility</Tick>{wrong(form.errors.read)}
                <Field label="You sign as" unit="for example: head of pharmacy" htmlFor={`as-${r.id}`} error={form.errors.as}><input id={`as-${r.id}`} maxLength={120} autoComplete="off" value={form.data.as} onChange={(e) => { form.setData('as', e.target.value); form.clearErrors('as'); }} /></Field>
                <Button type="submit" icon={Signature} className="justify-self-start" disabled={form.processing}>Sign the points</Button></form>)}
            {p.can.write && <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet icon={Pencil} className={small} onClick={onNew}>{r.signed ? 'Write a new version' : 'Write it again'}</Button>{sure ? <><Button quiet className={small} onClick={() => setSure(false)}>Keep it</Button><Button className={small} onClick={() => router.post(`/centre/beds/medicines/points/${r.id}/off`, {}, { preserveScroll: true })}>Yes, take it away</Button></> : <Button quiet icon={X} className={small} onClick={() => setSure(true)}>Take away</Button>}</div>}
        </Card></li>
    );
}

/** Who has to be looked at first. The hospital writes it, a second person signs. */
export default function MedicinePoints({ points: p, ...frame }: CentreFrame & { points: RiskPage }) {
    const [writes, setWrites] = useState<RiskRule | true | null>(null);
    return (
        <CentreShell at="beds" title="Who is looked at first" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/medicines')}>Medicines of the wards</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{p.rules.some((r) => r.signed) ? 'Your points are in use' : 'No points are in use'}</h2><p className="mt-1 text-lg">They only bring patients into an order. They never say that a medicine is right or wrong. The same word in a medicine and in the allergies always stands first, also without points.</p></section>
            <div className="mt-4">{writes !== null && <Write key={writes === true ? 'new' : writes.id} old={writes === true ? undefined : writes} onDone={() => setWrites(null)} />}</div>
            {p.rules.length === 0 && writes === null ? <Card title="Nothing is written yet"><p>Without points, whoever waits longest stands first.</p>{p.can.write && <Button icon={Plus} className="mt-3 max-sm:w-full" onClick={() => setWrites(true)}>Write the points</Button>}</Card> : <ul className="grid items-start gap-4 lg:grid-cols-2">{p.rules.map((r) => <One key={`${r.id}${r.signed ? 's' : ''}`} p={p} r={r} onNew={() => { setWrites(r); window.scrollTo(0, 0); }} />)}</ul>}
        </CentreShell>
    );
}
