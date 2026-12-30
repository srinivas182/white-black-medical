import { leadRoles, type LeadRuleRow, type LeadRulesPage } from '@bwm/domain/ward-lead';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil, Plus, Signature, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface L { key: string; name: string; words: string; per: Record<string, string> }
const again = (n: number | null) => (n === null ? 'Nobody is reminded to look again.' : `Somebody looks again after ${n} ${n === 1 ? 'hour' : 'hours'}.`);

function Care({ p, roles, old, onDone }: { p: LeadRulesPage; roles: string[]; old?: LeadRuleRow; onDone: () => void }) {
    const form = useForm<{ levels: L[]; roles: string[]; again: string }>({ levels: old?.body.levels?.map((l) => ({ ...l, per: Object.fromEntries(p.shifts.map((s) => [s.id, l.per[s.id] ? String(l.per[s.id]) : ''])) })) ?? [{ key: '', name: '', words: '', per: {} }], roles: old?.body.roles ?? [], again: old?.body.again ? String(old.body.again) : '' });
    const errors = form.errors as Record<string, string | undefined>;
    const d = form.data;
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    const level = (i: number, more: Partial<L>) => set({ levels: d.levels.map((l, j) => (j === i ? { ...l, ...more } : l)) });
    return (
        <Card area="setup" title="Levels of care" note="From the level that needs least to the one that needs most" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, again: x.again || null }) as never); form.post('/centre/beds/lead/rules/care', { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Your own levels and numbers.</b> Do not copy a scale that belongs to somebody else without the right to use it. We propose none.</p>
            {d.levels.map((l, i) => <fieldset key={i} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-semibold">Level {i + 1}</legend>
                <Field label="Short name" htmlFor={`ln-${i}`} error={errors[`levels.${i}.name`]}><input id={`ln-${i}`} maxLength={60} autoComplete="off" value={l.name} onChange={(e) => level(i, { name: e.target.value })} /></Field><Field label="How does somebody know it?" htmlFor={`lw-${i}`} error={errors[`levels.${i}.words`]}><textarea id={`lw-${i}`} rows={2} maxLength={300} value={l.words} onChange={(e) => level(i, { words: e.target.value })} /></Field>
                <div className="grid gap-3 sm:grid-cols-2">{p.shifts.map((s) => <Field key={s.id} label={`${s.name}: people for one nurse`} htmlFor={`lp-${i}-${s.id}`} error={errors[`levels.${i}.per.${s.id}`]}><input id={`lp-${i}-${s.id}`} inputMode="numeric" maxLength={2} autoComplete="off" className="num" value={l.per[s.id] ?? ''} onChange={(e) => level(i, { per: { ...l.per, [s.id]: e.target.value } })} /></Field>)}</div>
                {d.levels.length > 1 && <Button quiet icon={X} className={`${small} justify-self-start`} aria-label={`Take away: level ${i + 1}`} onClick={() => set({ levels: d.levels.filter((_, j) => j !== i) })}>Take away</Button>}</fieldset>)}
            {wrong(errors.levels)}{d.levels.length < p.most.levels && <Button quiet icon={Plus} className="justify-self-start" onClick={() => set({ levels: [...d.levels, { key: '', name: '', words: '', per: {} }] })}>One more level</Button>}
            <fieldset className="grid gap-2"><legend className="mb-1.5 font-semibold">Who counts as a nurse in these numbers?</legend>{roles.map((r) => <Tick key={r} on={d.roles.includes(r)} onFlip={() => set({ roles: d.roles.includes(r) ? d.roles.filter((x) => x !== r) : [...d.roles, r] })}>{leadRoles[r]}</Tick>)}{wrong(errors.roles)}</fieldset>
            <Field label="Look again after so many hours" unit="empty: never reminded" htmlFor="la" error={errors.again}><input id="la" inputMode="numeric" maxLength={3} autoComplete="off" className="num" value={d.again} onChange={(e) => set({ again: e.target.value })} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
        </form></Card>
    );
}

function Risk({ p, old, onDone }: { p: LeadRulesPage; old?: LeadRuleRow; onDone: () => void }) {
    const form = useForm<{ replaces: string | null; name: string; todo: string[]; again: string }>({ replaces: old?.signed ? old.id : null, name: old?.body.name ?? '', todo: old?.body.todo ?? [''], again: old?.body.again ? String(old.body.again) : '' });
    const errors = form.errors as Record<string, string | undefined>;
    const d = form.data;
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    return (
        <Card area="setup" title={old ? `New version: ${old.body.name}` : 'A risk'} note="What it is, and what somebody does at the bed" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, again: x.again || null }) as never); form.post('/centre/beds/lead/rules/risk', { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="Short name" unit="it stands at the bed" htmlFor="rn" error={errors.name}><input id="rn" maxLength={60} autoComplete="off" value={d.name} onChange={(e) => set({ name: e.target.value })} /></Field>
            {d.todo.map((t, i) => <div key={i} className="grid gap-2"><Field label={`What to do, line ${i + 1}`} htmlFor={`rt-${i}`} error={errors[`todo.${i}`]}><input id={`rt-${i}`} maxLength={160} autoComplete="off" value={t} onChange={(e) => set({ todo: d.todo.map((x, j) => (j === i ? e.target.value : x)) })} /></Field>{d.todo.length > 1 && <Button quiet icon={X} className={`${small} justify-self-start`} aria-label={`Take away: line ${i + 1}`} onClick={() => set({ todo: d.todo.filter((_, j) => j !== i) })}>Take away</Button>}</div>)}
            {wrong(errors.todo)}{d.todo.length < p.most.todo && <Button quiet icon={Plus} className="justify-self-start" onClick={() => set({ todo: [...d.todo, ''] })}>One more line</Button>}
            <Field label="Look again after so many hours" unit="empty: never reminded" htmlFor="ra" error={errors.again}><input id="ra" inputMode="numeric" maxLength={3} autoComplete="off" className="num" value={d.again} onChange={(e) => set({ again: e.target.value })} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
        </form></Card>
    );
}

function One({ p, r, onNew }: { p: LeadRulesPage; r: LeadRuleRow; onNew: () => void }) {
    const form = useForm({ read: false as boolean });
    const name = r.kind === 'care' ? 'Levels of care' : r.body.name!;
    return (
        <Card area={r.signed ? 'money' : 'day'} title={name} note={`Written by ${r.by}, ${day(r.at.slice(0, 10))}.${r.signed ? ` Signed by ${r.signed.by}, ${day(r.signed.at.slice(0, 10))}` : ' It does not count yet'}`} action={<Pill area={r.signed ? 'money' : 'day'}>{r.signed ? 'Signed' : 'Not signed'}</Pill>}>
            {r.body.levels && <ul className="grid gap-2.5">{r.body.levels.map((l) => <li key={l.key} className="border-b border-line pb-2.5 break-words last:border-0"><b className="font-head text-lg">{l.name}</b><span className="block">{l.words}</span><span className="block text-mute">People for one nurse: {p.shifts.map((s) => `${s.name} ${l.per[s.id] ?? 'no number'}`).join(', ')}</span></li>)}</ul>}
            {r.body.roles && <p className="mt-2"><b>Counted as nurses:</b> {r.body.roles.map((x) => leadRoles[x]).join(', ')}</p>}
            {r.body.todo && <ul className="grid list-disc gap-1 pl-6">{r.body.todo.map((t, i) => <li key={i} className="break-words">{t}</li>)}</ul>}<p className="mt-2">{again(r.body.again)}</p>
            {!r.signed && p.can.sign && (r.byId === p.me ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Somebody else has to read and sign it.</p> : <form noValidate className="mt-3 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/beds/lead/rules/${r.id}/sign`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every line and every number, and I agree</Tick>{wrong(form.errors.read)}<Button type="submit" icon={Signature} aria-label={`Sign it: ${name}`} disabled={form.processing}>Sign it</Button></form>)}
            {p.can.write && <div className="mt-4 flex flex-wrap gap-2.5">{r.signed && <Button quiet icon={Pencil} className={small} aria-label={`New version of ${name}`} onClick={onNew}>New version</Button>}<Button quiet icon={X} className={small} aria-label={`Take away ${name}`} onClick={() => router.post(`/centre/beds/lead/rules/${r.id}/off`, {}, { preserveScroll: true })}>Take away</Button></div>}
        </Card>
    );
}

/** Levels of care, numbers and risks: written by the hospital, signed by somebody else. */
export default function LeadRules({ page: p, roles, ...frame }: CentreFrame & { page: LeadRulesPage; roles: string[] }) {
    const [does, setDoes] = useState<{ kind: 'care' | 'risk'; old?: LeadRuleRow } | null>(null);
    const begin = (kind: 'care' | 'risk', old?: LeadRuleRow) => { setDoes({ kind, old }); window.scrollTo(0, 0); };
    const signed = p.rules.filter((r) => r.signed);
    const care = signed.find((r) => r.kind === 'care');
    return (
        <CentreShell at="beds" title="Levels, numbers and risks" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/lead')}>The ward now</Button></div>
            {does ? does.kind === 'care' ? <Care p={p} roles={roles} old={does.old} onDone={() => setDoes(null)} /> : <Risk p={p} old={does.old} onDone={() => setDoes(null)} /> : <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{signed.length === 0 ? 'Nothing is signed yet' : `${signed.length} of ${p.rules.length} count`}</h2><p className="mt-1 text-lg">One person writes, somebody else reads and signs. Nothing comes from us.</p>{p.can.write && <div className="mt-4 flex flex-wrap gap-2.5"><Button icon={care ? Pencil : Plus} className="min-h-14 max-sm:w-full" onClick={() => begin('care', care)}>{care ? 'Change the levels of care' : 'Write the levels of care'}</Button><Button quiet icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => begin('risk')}>Write a risk</Button></div>}</section>}
            <div className="grid items-start gap-4 lg:grid-cols-2">{p.rules.map((r) => <One key={r.id} p={p} r={r} onNew={() => begin(r.kind, r)} />)}</div>
        </CentreShell>
    );
}
