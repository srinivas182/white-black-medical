import { newKey } from '@bwm/domain/bill';
import type { BedRisk, StayRisksPage } from '@bwm/domain/ward-lead';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BedDouble, Check, Plus, ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const clock = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
const says = { level: 'wrote the level', on: 'wrote the risk', look: 'looked again at', off: 'ended the risk' } as const;

function Level({ p, path }: { p: StayRisksPage; path: string }) {
    const [busy, setBusy] = useState(false);
    const l = p.row.level;
    if (!p.levels) return <Card area="centres" title="How much care?"><p>Your hospital has not written the levels yet.</p></Card>;
    return (
        <Card area="centres" title="How much care?" note={l ? `${l.name}. ${l.by}, ${clock(l.at)}` : 'Nobody has said it yet'}>
            {l?.old && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>This is from before.</b> Your hospital wants somebody to look again.</p>}
            <ul className="grid gap-2.5">{p.levels.map((x) => <li key={x.key} className={`flex flex-wrap items-center gap-3 rounded-2xl border-2 p-3.5 ${l?.key === x.key ? 'border-k bg-k-tint' : 'border-line'}`}><p className="min-w-40 flex-1 break-words"><b className="font-head text-lg">{x.name}</b><span className="block">{x.words}</span></p>{p.can.grade && p.open && <Button quiet={l?.key !== x.key} icon={l?.key === x.key ? Check : undefined} className={small} disabled={busy} aria-label={`${l?.key === x.key ? 'Still' : 'Choose'}: ${x.name}`} onClick={() => router.post(`${path}/level`, { level: x.key, key: newKey() }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{l?.key === x.key ? 'Still' : 'Choose'}</Button>}</li>)}</ul>
        </Card>
    );
}

function Risk({ r, path, may }: { r: BedRisk; path: string; may: boolean }) {
    const [does, setDoes] = useState<'look' | 'off' | null>(null);
    return (
        <li data-area="store" className={`rounded-2xl border-2 p-4 ${r.late ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}><div className="flex flex-wrap items-start justify-between gap-2"><h3 className="flex min-w-32 flex-1 items-center gap-2 text-xl break-words"><ShieldAlert size={22} aria-hidden className="shrink-0" />{r.name}</h3>{r.due && <Pill area={r.late ? 'store' : 'control'}>{r.late ? 'Look again now' : `Look again ${r.due.slice(11)}`}</Pill>}</div>
            <p className="mt-1.5 text-lg break-words">{r.words}</p><p className="text-mute">{r.by}, {clock(r.at)}</p>
            <ul className="mt-2 grid list-disc gap-1 pl-6">{r.todo.map((t, i) => <li key={i} className="break-words">{t}</li>)}</ul>
            {may && (does ? <WordsForm path={`${path}/risks`} name="words" more={{ risk: r.root, kind: does, key: newKey() }} label={does === 'look' ? 'What do you see now?' : 'Why is it over?'} button={does === 'look' ? 'I have looked' : 'The risk is over'} onDone={() => setDoes(null)} /> : <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet={!r.late} className={small} aria-label={`Looked again: ${r.name}`} onClick={() => setDoes('look')}>Looked again</Button><Button quiet className={small} aria-label={`Not any more: ${r.name}`} onClick={() => setDoes('off')}>Not any more</Button></div>)}
        </li>
    );
}

function Add({ p, path, onDone }: { p: StayRisksPage; path: string; onDone: () => void }) {
    const form = useForm({ risk: '', kind: 'on', words: '', key: newKey() });
    const of = p.known.find((k) => k.root === form.data.risk);
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`${path}/risks`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Chips label="Which risk?" options={p.known.map((k) => [k.root, k.name])} value={form.data.risk} onPick={(v) => { form.setData('risk', v); form.clearErrors(); }} error={form.errors.risk} />
            {of && <ul className="grid list-disc gap-1 pl-6">{of.todo.map((t, i) => <li key={i}>{t}</li>)}</ul>}
            <Field label="What do you see?" htmlFor="risk-words" error={form.errors.words}><textarea id="risk-words" rows={2} maxLength={300} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it at the bed</Button></div>
        </form>
    );
}

/** One patient: how much care, which risks, and what the hospital says to do. */
export default function StayRisks({ page: p, ...frame }: CentreFrame & { page: StayRisksPage }) {
    const [adds, setAdds] = useState(false);
    const path = `/centre/stays/${p.row.id}`;
    const may = p.can.grade && p.open;
    return (
        <CentreShell at="beds" title="Care and risks" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/lead')}>The ward now</Button><Button quiet icon={BedDouble} onClick={() => router.visit(path)}>The stay</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.patient.name}</h2><p className="mt-1 text-lg">{p.row.place ?? (p.open ? 'No bed yet' : 'The stay is over')}</p><p>File {p.patient.number}, {p.patient.age} years, born {day(p.patient.birthDate)}</p>{p.row.allergies.length > 0 ? <p className="mt-2 text-lg break-words"><b>Allergy written down:</b> {p.row.allergies.join(', ')}</p> : <p className="mt-2">Nobody has written an allergy. Ask.</p>}</section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="store" title="Risks at this bed" note={p.row.risks.length === 0 ? 'None is written down. That does not mean that there is none' : undefined}>{p.row.risks.length > 0 && <ul className="mb-4 grid gap-3">{p.row.risks.map((r) => <Risk key={r.root} r={r} path={path} may={may} />)}</ul>}{may && (p.known.length === 0 ? <p>{p.row.risks.length > 0 ? 'Every risk of your hospital stands here already.' : 'Your hospital has not written its risks yet.'}</p> : adds ? <Add p={p} path={path} onDone={() => setAdds(false)} /> : <Button icon={Plus} className="max-sm:w-full" onClick={() => setAdds(true)}>Write a risk</Button>)}</Card>
                <div className="grid min-w-0 gap-4"><Level p={p} path={path} /><Card title="Every step">{p.steps.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-2">{p.steps.map((s) => <li key={s.id} className="border-b border-line pb-2 break-words last:border-0"><b>{s.by}</b> {says[s.kind]} "{s.what}"{s.words && `: ${s.words}`}<span className="block text-mute">{clock(s.at)}</span></li>)}</ul>}</Card></div>
            </div>
        </CentreShell>
    );
}
