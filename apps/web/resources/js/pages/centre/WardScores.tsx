import { agesWords, bandWords, everyList, inOrder, partKeys, partTitle, stepWords, wordsOf, type ScoreRule, type ScoresPage } from '@bwm/domain/ward-nurse';
import { measures } from '@bwm/domain/vitals';
import { urgencies, type Urgency } from '@bwm/domain/ward-round';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil, Plus, Signature, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface BandTyped { to: string; points: string }
type PartTyped = BandTyped[] | Record<string, string>;
interface StepTyped { from: string; one: string; again: string; call: Urgency | ''; words: string }
interface Typed { replaces: string | null; name: string; source: string; from: string; to: string; pregnant: boolean; parts: Record<string, PartTyped>; steps: StepTyped[] }

const comma = (n: number | null) => (n === null ? '' : String(n).replace('.', ','));
const typedOf = (r: ScoreRule): Record<string, PartTyped> => Object.fromEntries(Object.entries(r.parts).map(([k, p]) => [k, Array.isArray(p) ? p.map((b) => ({ to: comma(b.to), points: String(b.points) })) : Object.fromEntries(Object.entries(p).map(([w, n]) => [w, String(n)]))]));

/** One value: from the smallest number up. The last line is "and more", so no number falls through. */
function Bands({ k, part, onChange, error }: { k: string; part: PartTyped; onChange: (p: PartTyped) => void; error?: string }) {
    const words = wordsOf(k);
    const title = partTitle(k);
    const unit = measures.find((m) => m.key === k)?.unit;
    if (words && !Array.isArray(part)) return (
        <div className="grid gap-2">{Object.entries(words).map(([w, text]) => <div key={w} className="flex items-center gap-3"><label htmlFor={`${k}-${w}`} className="flex-1">{text}</label><input id={`${k}-${w}`} inputMode="numeric" autoComplete="off" maxLength={2} className="num !w-20" value={part[w] ?? ''} onChange={(e) => onChange({ ...part, [w]: e.target.value })} /><span className="w-14 text-mute">points</span></div>)}{wrong(error)}</div>
    );
    const rows = part as BandTyped[];
    const set = (i: number, more: Partial<BandTyped>) => onChange(rows.map((b, j) => (j === i ? { ...b, ...more } : b)));
    return (
        <div className="grid gap-2">{rows.map((b, i) => { const last = i === rows.length - 1; return <div key={i} className="flex flex-wrap items-center gap-2">
            <span className="w-14">{last ? 'Above' : 'Up to'}</span>
            {last ? <span className="w-24 text-mute">all more</span> : <input aria-label={`${title}, line ${i + 1}, up to`} inputMode="decimal" autoComplete="off" maxLength={6} className="num !w-24" value={b.to} onChange={(e) => set(i, { to: e.target.value })} />}
            <input aria-label={`${title}, line ${i + 1}, points`} inputMode="numeric" autoComplete="off" maxLength={2} className="num !w-20" value={b.points} onChange={(e) => set(i, { points: e.target.value })} /><span className="text-mute">points</span>
            {!last && rows.length > 2 && <button type="button" aria-label={`${title}: take away line ${i + 1}`} className="grid size-11 place-items-center rounded-xl border-2 border-line" onClick={() => onChange(rows.filter((_, j) => j !== i))}><X size={18} aria-hidden /></button>}
        </div>; })}
            {unit && <p className="text-mute">In {unit}</p>}{wrong(error)}
            {rows.length < 12 && <Button quiet icon={Plus} className={`${small} justify-self-start`} aria-label={`${title}: one more line`} onClick={() => onChange([...rows.slice(0, -1), { to: '', points: '' }, rows.at(-1)!])}>One more line</Button>}
        </div>
    );
}

function Write({ old, onDone }: { old?: ScoreRule; onDone: () => void }) {
    const form = useForm<Typed>({
        replaces: old?.id ?? null, name: old?.name ?? '', source: old?.source ?? '', from: old ? String(old.from) : '', to: old?.to == null ? '' : String(old.to), pregnant: old?.pregnant ?? false, parts: old ? typedOf(old) : {},
        steps: old?.steps.map((s) => ({ from: String(s.from), one: s.one === null ? '' : String(s.one), again: String(s.again), call: s.call, words: s.words })) ?? [{ from: '0', one: '', again: '', call: '', words: '' }],
    });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const set = (more: Partial<Typed>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    const flip = (k: string) => { const parts = { ...d.parts }; if (parts[k]) delete parts[k]; else parts[k] = wordsOf(k) ? {} : [{ to: '', points: '' }, { to: '', points: '' }]; set({ parts }); };
    const step = (i: number, more: Partial<StepTyped>) => set({ steps: d.steps.map((s, j) => (j === i ? { ...s, ...more } : s)) });
    const shown = partKeys.filter((k) => d.parts[k]);
    return (
        <Card area="setup" title={old ? `New version: ${old.name}` : 'Write a score'} note="Copy it from the document of your hospital. Nothing comes from us" className="mb-4">
            <form noValidate className="grid gap-5" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, to: x.to || null, steps: x.steps.map((s) => ({ ...s, one: s.one || null, call: s.call || null })) }) as never); form.post('/centre/beds/scores', { onSuccess: (p) => { if (taken(p)) onDone(); }, onError: () => window.scrollTo(0, 0) }); }}>
                {Object.keys(errors).length > 0 && <p role="alert" className="rounded-2xl bg-[#fde7ea] p-3.5 font-semibold text-bad">Not saved. Look for the red words below.</p>}
                <div className="grid gap-4 md:grid-cols-2"><Field label="Name" htmlFor="score-name" error={errors.name}><input id="score-name" maxLength={120} autoComplete="off" value={d.name} onChange={(e) => set({ name: e.target.value })} /></Field><Field label="From where are the numbers?" unit="document, version, day" htmlFor="score-source" error={errors.source}><input id="score-source" maxLength={300} autoComplete="off" value={d.source} onChange={(e) => set({ source: e.target.value })} /></Field></div>
                <div className="grid gap-4 md:grid-cols-3"><Field label="From which age?" unit="years" htmlFor="score-from" error={errors.from}><input id="score-from" inputMode="numeric" maxLength={3} autoComplete="off" value={d.from} onChange={(e) => set({ from: e.target.value })} /></Field><Field label="To which age?" unit="empty: no end" htmlFor="score-to" error={errors.to}><input id="score-to" inputMode="numeric" maxLength={3} autoComplete="off" value={d.to} onChange={(e) => set({ to: e.target.value })} /></Field>
                    <Chips label="For pregnancy?" options={[['no', 'Not in pregnancy'], ['yes', 'Only in pregnancy']]} value={d.pregnant ? 'yes' : 'no'} onPick={(v) => set({ pregnant: v === 'yes' })} /></div>
                <fieldset><legend className="mb-1.5 font-semibold">Which values count? <span className="font-normal text-mute">All of them have to be measured, or there is no score</span></legend><div className="flex flex-wrap gap-2">{partKeys.map((k) => <button key={k} type="button" aria-pressed={!!d.parts[k]} onClick={() => flip(k)} className={`inline-flex min-h-11 items-center rounded-full border-2 px-4 font-semibold ${d.parts[k] ? 'border-k bg-k text-white' : 'border-line'}`}>{partTitle(k)}</button>)}</div>{wrong(errors.parts)}</fieldset>
                {shown.length > 0 && <div className="grid items-start gap-4 lg:grid-cols-2">{shown.map((k) => <fieldset key={k} className="min-w-0 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-semibold">{partTitle(k)}</legend><Bands k={k} part={d.parts[k]!} onChange={(p) => set({ parts: { ...d.parts, [k]: p } })} error={errors[`parts.${k}`]} /></fieldset>)}</div>}
                <div className="grid gap-4"><h3 className="text-xl">What follows?</h3><p>The first line starts at 0. Each line counts until the next one starts.</p>{wrong(errors.steps)}
                    {d.steps.map((s, i) => <fieldset key={i} className="grid gap-3.5 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-semibold">Line {i + 1}</legend>
                        <div className="grid gap-4 sm:grid-cols-2"><Field label="From how many points?" htmlFor={`step-from-${i}`} error={errors[`steps.${i}.from`]}><input id={`step-from-${i}`} inputMode="numeric" maxLength={2} autoComplete="off" value={s.from} onChange={(e) => step(i, { from: e.target.value })} /></Field><Field label="Or points of one value alone" unit="can stay empty" htmlFor={`step-one-${i}`} error={errors[`steps.${i}.one`]}><input id={`step-one-${i}`} inputMode="numeric" maxLength={2} autoComplete="off" value={s.one} onChange={(e) => step(i, { one: e.target.value })} /></Field></div>
                        <Chips label="How often to measure?" about={`Line ${i + 1}`} options={everyList} value={s.again} onPick={(again) => step(i, { again })} error={errors[`steps.${i}.again`]} />
                        <Chips label="Call a doctor?" about={`Line ${i + 1}, doctor`} options={[['', 'No'], ...(Object.keys(urgencies) as Urgency[]).map((u) => [u, urgencies[u].title] as [Urgency, string])] as [Urgency | '', string][]} value={s.call} onPick={(call) => step(i, { call })} error={errors[`steps.${i}.call`]} />
                        <Field label="What has the nurse to do?" htmlFor={`step-words-${i}`} error={errors[`steps.${i}.words`]}><input id={`step-words-${i}`} maxLength={300} autoComplete="off" value={s.words} onChange={(e) => step(i, { words: e.target.value })} /></Field>
                        {i > 0 && <Button quiet icon={X} className={`${small} justify-self-start`} aria-label={`Take away line ${i + 1}`} onClick={() => set({ steps: d.steps.filter((_, j) => j !== i) })}>Take away</Button>}</fieldset>)}
                    {d.steps.length < 8 && <Button quiet icon={Plus} className="justify-self-start" onClick={() => set({ steps: [...d.steps, { from: '', one: '', again: '', call: '', words: '' }] })}>One more line</Button>}</div>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
            </form>
        </Card>
    );
}

function One({ p, r, onNew }: { p: ScoresPage; r: ScoreRule; onNew: () => void }) {
    const form = useForm({ read: false as boolean, as: '' });
    const [sure, setSure] = useState(false);
    return (
        <li><Card area={r.signed ? 'money' : 'day'} title={r.name} note={agesWords(r)} action={<Pill area={r.signed ? 'money' : 'day'} icon={r.signed ? Signature : undefined}>{r.signed ? 'In use' : r.replaces ? 'New version, not signed' : 'Not signed'}</Pill>}>
            <p className="mb-3 break-words"><b>From:</b> {r.source}</p>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">{inOrder(Object.keys(r.parts)).map((k) => <table key={k} className="w-full self-start text-left"><caption className="mb-1 text-left font-semibold">{partTitle(k)}{measures.find((m) => m.key === k)?.unit && <span className="font-normal text-mute"> {measures.find((m) => m.key === k)!.unit}</span>}</caption><thead className="sr-only"><tr><th scope="col">Value</th><th scope="col">Points</th></tr></thead><tbody>{bandWords(k, r.parts[k]!).map((b) => <tr key={b.text} className="border-t border-line"><td className="py-1.5 pr-2">{b.text}</td><td className="num py-1.5 text-right">{b.points}</td></tr>)}</tbody></table>)}</div>
            <h3 className="mt-4 mb-2 text-lg">What follows</h3>
            <ol className="grid gap-2">{r.steps.map((s) => <li key={s.from} className="rounded-2xl bg-k-tint p-3 break-words"><b>{s.words}</b><span className="block text-mute">{stepWords(s)}</span></li>)}</ol>
            <p className="mt-3 text-mute">Written by {r.by}, {day(r.at)}. {r.signed ? `Signed by ${r.signed.by} as ${r.signed.as}, ${day(r.signed.at)}. Counted ${r.used === 1 ? 'once' : `${r.used} times`} in 7 days.` : 'It counts for nobody yet.'}</p>
            {!r.signed && p.can.sign && (r.byId === p.me ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Another person, a doctor, has to read and sign it.</p> : <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/beds/scores/${r.id}/sign`, { preserveScroll: true }); }}>
                <Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors('read'); }}>I have compared every number with the source, and I take the responsibility</Tick>{wrong(form.errors.read)}
                <Field label="You sign as" unit="for example: clinical lead" htmlFor={`as-${r.id}`} error={form.errors.as}><input id={`as-${r.id}`} maxLength={200} autoComplete="off" value={form.data.as} onChange={(e) => { form.setData('as', e.target.value); form.clearErrors('as'); }} /></Field>
                <Button type="submit" icon={Signature} aria-label={`Sign ${r.name}`} disabled={form.processing}>Sign it</Button></form>)}
            {p.can.write && <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet icon={Pencil} className={small} aria-label={`New version of ${r.name}`} onClick={onNew}>{r.signed ? 'New version' : 'Change'}</Button>
                {sure ? <Button icon={X} className={small} aria-label={`Yes, take away ${r.name}`} onClick={() => router.post(`/centre/beds/scores/${r.id}/off`, {}, { preserveScroll: true })}>Yes, take it away</Button> : <Button quiet icon={X} className={small} aria-label={`Take away ${r.name}`} onClick={() => (r.signed ? setSure(true) : router.post(`/centre/beds/scores/${r.id}/off`, {}, { preserveScroll: true }))}>Take away</Button>}</div>}
            {sure && <p role="alert" className="mt-2 font-semibold">Then nobody of this age gets a score any more, from now on.</p>}
        </Card></li>
    );
}

/** The warning score of the hospital: written by one, signed by the clinical lead. */
export default function WardScores({ page: p, ...frame }: CentreFrame & { page: ScoresPage }) {
    const [writes, setWrites] = useState<'' | 'new' | ScoreRule>('');
    const begin = (x: 'new' | ScoreRule) => { setWrites(x); window.scrollTo(0, 0); };
    const signed = p.rules.filter((r) => r.signed).length;
    const wait = p.rules.length - signed;
    return (
        <CentreShell at="beds" title="Warning score" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/shift')}>Tasks by the hour</Button></div>
            {writes ? <Write key={writes === 'new' ? 'new' : writes.id} old={writes === 'new' ? undefined : writes} onDone={() => setWrites('')} /> : (
                <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{p.rules.length === 0 ? 'No warning score yet' : signed === 0 ? 'Nothing is signed yet' : `${signed} in use${wait ? `, ${wait} waits for a signature` : ''}`}</h2><p className="mt-1 text-lg">It tells a nurse when to measure again and when to call. It never replaces looking at the patient.</p></div>{p.can.write && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => begin('new')}>Write a score</Button>}</section>)}
            <p className="mb-4 rounded-2xl bg-[#fff1cf] p-3.5"><b>We deliver no numbers.</b> Which score is right decides your clinical lead. One that many hospitals use is <a className="inline-flex min-h-11 items-center font-semibold underline" href="https://www.rcplondon.ac.uk/projects/outputs/national-early-warning-score-news-2" target="_blank" rel="noreferrer">NEWS2 of the Royal College of Physicians</a>. It is not made for children or for pregnancy.</p>
            {p.rules.length > 0 && <ul className="grid items-start gap-4">{p.rules.map((r) => <One key={r.id} p={p} r={r} onNew={() => begin(r)} />)}</ul>}
        </CentreShell>
    );
}
