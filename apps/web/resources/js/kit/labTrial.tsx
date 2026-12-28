import { apart, labTrialRules, limitWords, missingWords, offWords, pairSays, reasonsFor, testSays, type LabTrialPage, type NameAsk, type PairReason, type PairRow, type TrialDay, type TrialTest, type LabTrialHead, type LimitKind } from '@bwm/domain/lab-trial';
import type { AskColumns } from '@bwm/domain/matching';
import { shownSample } from '@bwm/domain/lab';
import { router, useForm } from '@inertiajs/react';
import { FileUp, PenLine, ShieldAlert } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { ChartCard, ColumnChart } from './charts';
import { when } from './lab';
import { ColumnPick } from './matching';
import { day } from './money';
import { Chips, small, taken, wrong } from './special';
import { Button, Card, Field, Pill } from './ui';


type Errors = Record<string, string | undefined>;
const Tick = ({ on, set, error, children }: { on: boolean; set: (v: boolean) => void; error?: string; children: ReactNode }) => <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={on} onChange={(e) => set(e.target.checked)} className="!size-6 !min-h-0 shrink-0" />{children}</label>{wrong(error)}</div>;

/** Which tests, from when, and how many results of each. The numbers are those of the laboratory. */
export function Begin({ p, onDone }: { p: LabTrialPage; onDone?: () => void }) {
    const form = useForm({ system: '', from: p.today, tests: [] as string[], least: '', leads: false as boolean });
    const e = form.errors as Errors;
    if (p.choice.length === 0) return <p>First write down what the results of your tests look like, under Tests, Laboratories and tests.</p>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/centre/lab-trial', { preserveScroll: 'errors', onSuccess: (r) => { if (taken(r)) onDone?.(); } }); }}>
            <div className="grid gap-4 sm:grid-cols-3">
                <Field label="Name of the other system" htmlFor="t-system" error={e.system}><input id="t-system" maxLength={80} autoComplete="off" value={form.data.system} onChange={(x) => { form.setData('system', x.target.value); form.clearErrors('system'); }} /></Field>
                <Field label="First day" unit="then 14 days" htmlFor="t-from" error={e.from}><input id="t-from" type="date" min={p.today} value={form.data.from} onChange={(x) => { form.setData('from', x.target.value); form.clearErrors('from'); }} /></Field>
                <Field label="Results of each test" unit="at least" htmlFor="t-least" error={e.least}><input id="t-least" inputMode="numeric" maxLength={4} autoComplete="off" value={form.data.least} onChange={(x) => { form.setData('least', x.target.value); form.clearErrors('least'); }} /></Field>
            </div>
            <fieldset><legend className="font-semibold">Which tests?</legend><div className="mt-1 grid gap-x-4 sm:grid-cols-2 lg:grid-cols-3">{p.choice.map((t) => <label key={t.id} className="flex min-h-12 items-center gap-3 break-words"><input type="checkbox" checked={form.data.tests.includes(t.id)} onChange={(x) => { form.setData('tests', x.target.checked ? [...form.data.tests, t.id] : form.data.tests.filter((i) => i !== t.id)); form.clearErrors('tests'); }} className="!size-6 !min-h-0 shrink-0" />{t.name}</label>)}</div>{wrong(e.tests)}</fieldset>
            <Tick on={form.data.leads} set={(v) => { form.setData('leads', v); form.clearErrors('leads'); }} error={e.leads}>The other system leads. No doctor and no patient gets a result of these tests from here until quality has signed</Tick>
            <div className="flex flex-wrap gap-2.5">{onDone && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" className="min-h-14 max-sm:w-full" disabled={form.processing}>Begin</Button></div>
        </form>
    );
}

const titles = Object.fromEntries(Object.entries(labTrialRules.columns).map(([k, v]) => [k, v.title]));

/** The list of the other system. Columns, names and words are asked once and kept. */
export function ReadList({ p, columns, ask, onDone }: { p: LabTrialPage; columns: AskColumns | null; ask: NameAsk[] | null; onDone: () => void }) {
    const form = useForm({ file: null as File | null, mark: '', chosen: {} as Record<string, string>, names: {} as Record<string, string> });
    const e = form.errors as Errors;
    const ours = p.tests.flatMap((t) => t.parts.map((x): [string, string] => [`${t.id}:${x.key}`, t.parts.length > 1 ? `${t.name}: ${x.name}` : t.name]));
    return (
        <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.transform((d) => ({ ...d, mark: columns?.mark ?? '', chosen: columns ? d.chosen : {}, names: Object.entries(d.names).map(([said, to]) => ({ said, to })) } as never)); form.post('/centre/lab-trial/read', { preserveScroll: true, forceFormData: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Field label="Results of the other system" unit="CSV, for example one day" htmlFor="t-file" error={e.file}><input id="t-file" type="file" accept=".csv,.txt" onChange={(x) => { form.setData('file', x.target.files?.[0] ?? null); form.clearErrors(); }} /></Field>
            {columns && <ColumnPick ask={columns} titles={titles} value={form.data.chosen} onChange={(c) => { form.setData('chosen', c); form.clearErrors(); }} error={e.columns} />}
            {ask && <fieldset className="rounded-2xl bg-[#fff1cf] p-4"><legend className="sr-only">What is what?</legend><p role="alert" className="font-semibold">The other system uses names that are new to us. What are they? We ask only once.</p>
                <div className="mt-3 grid gap-3 sm:grid-cols-2">{ask.map((a) => <label key={a.key} className="grid gap-1"><span className="font-semibold break-words">{a.said}<span className="font-normal text-mute">, {a.kind === 'test' ? `for example ${a.example}` : a.example}</span></span><select value={form.data.names[a.key] ?? ''} onChange={(x) => form.setData('names', { ...form.data.names, [a.key]: x.target.value })}><option value="">Choose</option>{a.kind === 'test' ? <>{ours.map(([k, w]) => <option key={k} value={k}>{w}</option>)}<option value="skip">Not one of these tests</option></> : a.options.map((w) => <option key={w} value={w}>{w}</option>)}</select></label>)}</div></fieldset>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={FileUp} className="min-h-14 max-sm:flex-1" disabled={form.processing || !form.data.file}>Read the list</Button></div>
            <p className="text-mute">We match by the number on the tube and the test, never by a name. We read the file once and do not keep it.</p>
        </form>
    );
}

function Say({ r, system, onDone }: { r: PairRow; system: string; onDone: () => void }) {
    const form = useForm({ values: Object.fromEntries(r.parts.map((x) => [x.key, ''])) as Record<string, string> });
    const e = form.errors as Errors;
    const set = (k: string, v: string) => { form.setData('values', { ...form.data.values, [k]: v }); form.clearErrors(`values.${k}` as 'values'); };
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/lab-trial/results/${r.id}/say`, { preserveScroll: true, onSuccess: (m) => { if (taken(m)) onDone(); } }); }}>
            <p className="font-semibold break-words">What does {system} say? You see ours after that.</p>
            {r.parts.map((x) => x.kind === 'pick' ? <Chips key={x.key} label={x.name} options={x.words.map((w): [string, string] => [w, w])} value={form.data.values[x.key] ?? ''} onPick={(w) => set(x.key, w)} error={e[`values.${x.key}`]} />
                : <Field key={x.key} label={x.name} unit={x.unit || undefined} htmlFor={`s-${x.key}`} error={e[`values.${x.key}`]}><input id={`s-${x.key}`} inputMode={x.kind === 'number' ? 'decimal' : undefined} maxLength={x.kind === 'number' ? 12 : 500} autoComplete="off" value={form.data.values[x.key] ?? ''} onChange={(v) => set(x.key, v.target.value)} /></Field>)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Compare</Button></div>
        </form>
    );
}

function Why({ r, onDone }: { r: PairRow; onDone: () => void }) {
    const form = useForm({ reason: '' as PairReason | '', words: '', told: false as boolean, seen: r.seen });
    const e = form.errors as Errors;
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/lab-trial/results/${r.id}/answer`, { preserveScroll: true, onSuccess: (m) => { if (taken(m)) onDone(); } }); }}>
            <Chips label="Why?" options={reasonsFor(r.state)} value={form.data.reason} onPick={(reason) => { form.setData('reason', reason); form.clearErrors(); }} error={e.reason} />
            <Field label="In a few words" unit={r.care ? undefined : 'if it helps'} htmlFor="why-words" error={e.words}><input id="why-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(x) => { form.setData('words', x.target.value); form.clearErrors('words'); }} /></Field>
            {r.care && form.data.reason === 'theirs' && <Tick on={form.data.told} set={(v) => { form.setData('told', v); form.clearErrors('told'); }} error={e.told}>It is corrected in the other system, and the doctor knows it</Tick>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

export function Pair({ r, p, open, onOpen }: { r: PairRow; p: LabTrialPage; open: boolean; onOpen: (id: string) => void }) {
    const live = p.trial !== null && !p.trial.ended && !p.trial.stopped;
    const can = live && (r.state === 'ours' ? p.may.work : p.may.answer) && (r.care || !['same', 'round'].includes(r.state));
    const name = `${r.test}, tube ${r.code}`;
    return (
        <li data-testid="pair" className={`min-w-0 rounded-2xl border-[1.5px] p-3.5 ${r.open && r.care ? 'border-bad bg-[#fff5f6]' : r.open ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-0 flex-1"><div className="flex flex-wrap gap-1.5">{r.care && r.open && <Pill area="support" icon={ShieldAlert}>Could change the care</Pill>}<Pill area={pairSays[r.state].area}>{pairSays[r.state].words}</Pill></div><b className="mt-1.5 block font-head text-lg break-words">{r.test}</b><span className="block text-mute">Tube {shownSample(r.code, true)}, {day(r.day)}{r.typedBy && `, typed by ${r.typedBy}`}</span></div>
                {!open && can && <Button quiet={!r.open} className={small} aria-label={`${r.state === 'ours' ? 'Compare' : 'Say why'}: ${name}`} onClick={() => onOpen(r.id)}>{r.state === 'ours' ? 'Compare' : r.answer ? 'Again' : 'Say why'}</Button>}</div>
            {r.values.length > 0 && <ul className="mt-2 grid gap-2">{r.values.map((v) => <li key={v.key} className={`grid grid-cols-2 gap-2 rounded-xl p-2.5 ${['differs', 'unit', 'missing'].includes(v.off) ? 'bg-[#fff1cf]' : 'bg-k-tint'}`}>
                <span className="col-span-2 flex flex-wrap justify-between gap-x-3"><b className="break-words">{v.name}</b>{v.off && v.off !== 'same' && <span className="font-semibold">{offWords[v.off]}{apart(v) && `, ${apart(v)}`}</span>}</span>
                <span className="min-w-0 break-words"><span className="block text-mute">Other system</span><b className="font-head text-xl">{v.theirs || 'Nothing'}</b> {v.theirs && (v.theirUnit || v.unit)}</span><span className="min-w-0 break-words"><span className="block text-mute">Ours</span><b className="font-head text-xl">{v.ours || 'Nothing'}</b> {v.ours && v.unit}</span></li>)}</ul>}
            {r.care && r.open && r.state === 'ours' && <p className="mt-2 font-semibold">This value cannot wait. Look if it stands in the other system, and if somebody has called.</p>}
            {r.answer && <p className="mt-2 break-words"><b>{reasonsFor(r.state).find(([k]) => k === r.answer?.reason)?.[1]}.</b> {r.answer.words} <span className="block text-mute">{r.answer.by}, {when(r.answer.at)}</span></p>}
            {open && (r.state === 'ours' && !r.answer && p.may.work ? <SayOrWhy r={r} p={p} onDone={() => onOpen('')} /> : <Why r={r} onDone={() => onOpen('')} />)}
        </li>
    );
}

/** Ours is there. Mostly somebody types the other one, and sometimes there is none. */
function SayOrWhy({ r, p, onDone }: { r: PairRow; p: LabTrialPage; onDone: () => void }) {
    const [none, setNone] = useState(false);
    return none ? <Why r={r} onDone={onDone} /> : <><Say r={r} system={p.trial?.system ?? 'the other system'} onDone={onDone} />{p.may.answer && <Button quiet className={`${small} mt-2`} onClick={() => setNone(true)}>It is not in the other system</Button>}</>;
}

function Limits({ t, onDone }: { t: TrialTest; onDone: () => void }) {
    const form = useForm({ limits: t.limits.map((l) => ({ part: l.part, kind: l.kind, amount: l.amount })), source: t.limits.find((l) => l.source)?.source ?? '' });
    const e = form.errors as Errors;
    const set = (i: number, more: Partial<{ kind: LimitKind; amount: string }>) => { form.setData('limits', form.data.limits.map((l, k) => k === i ? { ...l, ...more } : l)); form.clearErrors(); };
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/lab-trial/tests/${t.id}/limits`, { preserveScroll: true, onSuccess: (m) => { if (taken(m)) onDone(); } }); }}>
            {t.limits.map((l, i) => { const now = form.data.limits[i]!; return <div key={l.part} className="grid gap-2"><Chips label={l.name} about={l.name} options={[['same', 'Exactly the same'], ['plain', l.unit ? `In ${l.unit}` : 'As a number'], ['share', 'In percent']]} value={now.kind} onPick={(kind) => set(i, { kind })} />
                {now.kind !== 'same' && <Field label={`${l.name}: at most so much apart`} unit={now.kind === 'share' ? '%' : l.unit || undefined} htmlFor={`l-${l.part}`} error={e[`limits.${l.part}`]}><input id={`l-${l.part}`} inputMode="decimal" maxLength={8} autoComplete="off" className="sm:!w-52" value={now.amount} onChange={(x) => set(i, { amount: x.target.value })} /></Field>}</div>; })}
            <Field label="Where do these numbers come from?" htmlFor={`src-${t.id}`} error={e.source}><input id={`src-${t.id}`} maxLength={200} autoComplete="off" value={form.data.source} onChange={(x) => { form.setData('source', x.target.value); form.clearErrors('source'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function SignIt({ t, h, onDone }: { t: TrialTest; h: LabTrialHead; onDone: () => void }) {
    const form = useForm({ print: t.print, words: '', looked: false as boolean });
    const e = form.errors as Errors;
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/lab-trial/tests/${t.id}/sign`, { preserveScroll: true, onSuccess: (m) => { if (taken(m)) onDone(); } }); }}>
            <Field label={h.ended ? 'How did you check the change?' : 'Your words'} unit={h.ended ? undefined : 'if you like'} htmlFor={`sw-${t.id}`} error={e.words}><input id={`sw-${t.id}`} maxLength={300} autoComplete="off" value={form.data.words} onChange={(x) => { form.setData('words', x.target.value); form.clearErrors('words'); }} /></Field>
            <Tick on={form.data.looked} set={(v) => { form.setData('looked', v); form.clearErrors('looked'); }} error={e.looked}>I looked at the results and at every difference</Tick>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={PenLine} disabled={form.processing}>Sign with my name</Button></div>
        </form>
    );
}

export function OneTest({ t, p, h }: { t: TrialTest; p: LabTrialPage; h: LabTrialHead }) {
    const [open, setOpen] = useState<'' | 'limits' | 'sign'>('');
    const live = !h.ended && !h.stopped;
    const signs = !h.stopped && (t.state === 'doctor' ? p.may.doctor : (t.state === 'ready' || t.state === 'changed') && p.may.sign);
    const sameLimit = new Set(t.limits.map((l) => limitWords(l))).size === 1;
    const from = [...new Set(t.limits.filter((l) => l.source).map((l) => `${l.source}, ${l.by}`))];
    const numbers: [string, number][] = [['The same', t.same + t.round], ['Allowed', t.within], ['Different', t.differs], ['Only in one', t.ours + t.theirs]];
    return (
        <li className={`min-w-0 rounded-2xl border-[1.5px] p-3.5 ${t.care ? 'border-bad' : 'border-line'}`} data-testid="trial-test">
            <div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-0 font-head text-lg break-words">{t.name}</b><Pill area={testSays[t.state].area}>{testSays[t.state].words}</Pill></div>
            <dl className="mt-2 grid grid-cols-4 gap-2 text-center">{numbers.map(([k, v]) => <div key={k} className="flex flex-col-reverse rounded-xl bg-k-tint p-1.5"><dt className="text-sm">{k}</dt><dd className="num text-xl font-bold">{v}</dd></div>)}</dl>
            {t.missing.length > 0 && live && t.state === 'running' && <p className="mt-2 break-words"><b>Before somebody can sign:</b> {missingWords(t, h).join('. ')}.</p>}
            {t.gone && t.state !== 'signed' && <p className="mt-2 rounded-xl bg-[#fff1cf] p-2.5"><b>Changed after it was signed.</b> {h.ended ? 'Results go on. Quality checks the change and signs again.' : 'The signature is gone, and the other system leads again.'}</p>}
            {t.pathologist && t.state !== 'signed' && <p className="mt-1 text-mute">Quality signs, and then a pathologist.</p>}
            {t.limits.length > 0 && <p className="mt-1 break-words text-mute">{sameLimit ? limitWords(t.limits[0]!) : t.limits.map((l) => `${l.name}: ${limitWords(l).toLowerCase()}`).join('. ')}.{from.length > 0 && ` From: ${from.join('; ')}.`}</p>}
            {t.signs.filter((s) => s.counts).map((s) => <p key={s.kind} className="mt-2 flex items-start gap-2 rounded-xl bg-[#e2f5ec] p-2.5 break-words"><PenLine size={18} aria-hidden className="mt-1 shrink-0" /><span><b>{s.name}</b>, {s.kind === 'quality' ? 'for quality' : 'pathologist'}, {when(s.at)}. {s.many} results compared.{s.words && ` ${s.words}`}</span></p>)}
            {open === '' && <div className="mt-3 flex flex-wrap gap-2">{signs && <Button icon={PenLine} className={small} aria-label={`Sign ${t.name}`} onClick={() => setOpen('sign')}>Sign</Button>}{live && p.may.keep && t.limits.length > 0 && <Button quiet className={small} aria-label={`What may differ for ${t.name}`} onClick={() => setOpen('limits')}>What may differ</Button>}{live && p.may.keep && t.both + t.ours + t.theirs === 0 && p.tests.length > 1 && <Button quiet className={small} aria-label={`Take out ${t.name}`} onClick={() => router.post(`/centre/lab-trial/tests/${t.id}/leave`, {}, { preserveScroll: true })}>Take out</Button>}</div>}
            {open === 'limits' && <Limits t={t} onDone={() => setOpen('')} />}
            {open === 'sign' && <SignIt t={t} h={h} onDone={() => setOpen('')} />}
        </li>
    );
}

/** What was compared each day. The same chart on both pages. */
export function DaysChart({ days }: { days: TrialDay[] }) {
    const labels = days.map((d) => day(d.day).replace(/ \d{4}$/, ''));
    const series = [{ name: 'The same', values: days.map((d) => d.same) }, { name: 'Different', values: days.map((d) => d.differs) }, { name: 'Only in one', values: days.map((d) => d.one) }];
    return <ChartCard title="Day by day" note="Results in both systems" labels={labels} series={series}>{days.length ? <ColumnChart label="Results compared, day by day" labels={labels} series={series} /> : <p>Nothing was compared yet.</p>}</ChartCard>;
}

export function EndIt() {
    const form = useForm({ off: false as boolean });
    return <Card area="money" title="Every test is signed" note="Now the other system can be switched off" className="mt-4"><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/centre/lab-trial/end', { preserveScroll: 'errors' }); }}><Tick on={form.data.off} set={(v) => { form.setData('off', v); form.clearErrors('off'); }} error={form.errors.off}>Nobody types results into the other system any more, and its old results are kept as the law asks</Tick><Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing}>Finish</Button></form></Card>;
}
