import { newKey } from '@bwm/domain/bill';
import { sleepTo, sleepWays, wakeSum, wantsNote, type SleepFile, type SleepTo, type SleepWay } from '@bwm/domain/sleep';
import { useForm } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { Tick } from './calls';
import { Chips, taken, wrong } from './special';
import { Button, Field } from './ui';

type Errors = Record<string, string | undefined>;
interface Props { f: SleepFile; onDone: () => void }

/** Now, or earlier with a time. */
function When({ early, at, error, onChange }: { early: boolean; at: string; error?: string; onChange: (early: boolean, at: string) => void }) {
    return (
        <div className="grid gap-3"><Chips label="When?" about="When" options={[['now', 'Now'], ['early', 'Earlier']]} value={early ? 'early' : 'now'} onPick={(v) => onChange(v === 'early', at)} error={early ? undefined : error} />
            {early && <Field label="Day and time" htmlFor="s-at" error={error}><input id="s-at" type="datetime-local" value={at.replace(' ', 'T')} onChange={(e) => onChange(true, e.target.value.replace('T', ' '))} /></Field>}</div>
    );
}

const Foot = ({ onDone, busy, children }: { onDone: () => void; busy: boolean; children: ReactNode }) => <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={busy}>{children}</Button></div>;

/** The questions of the hospital, what the anaesthetist found and plans, and if it can go ahead. */
export function LookForm({ f, onDone }: Props) {
    const old = f.last?.kind === 'look' ? f.last : null;
    const form = useForm({ version: f.version, rule: f.questions?.id ?? null, answers: {} as Record<string, string>, notes: {} as Record<string, string>, found: old?.found ?? '', plan: old?.plan ?? '', told: '', go: null as boolean | null, why: '', key: newKey() });
    const [d, e] = [form.data, form.errors as Errors];
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-5" onSubmit={(ev) => { ev.preventDefault(); form.post(`/centre/sleep/${f.id}/look`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {f.questions ? <ol className="grid gap-4">{f.questions.list.map((q) => <li key={q.key} className="rounded-2xl border-[1.5px] border-line p-3.5"><Chips label={q.words} about={q.words} options={[['yes', 'Yes'], ['no', 'No'], ['unknown', 'Nobody knows']]} value={d.answers[q.key] ?? ''} onPick={(v) => set({ answers: { ...d.answers, [q.key]: v } })} error={e[`answers.${q.key}`]} />
                {(wantsNote(q, d.answers[q.key] ?? '') || d.notes[q.key]) && <div className="mt-3"><Field label="What do you know?" htmlFor={`l-${q.key}`} error={e[`notes.${q.key}`]}><input id={`l-${q.key}`} maxLength={300} autoComplete="off" value={d.notes[q.key] ?? ''} onChange={(ev) => set({ notes: { ...d.notes, [q.key]: ev.target.value } })} /></Field></div>}</li>)}</ol> : <p className="rounded-2xl bg-[#fff1cf] p-3.5">Your hospital has signed no questions yet. Use your paper, and write the result here.</p>}
            <Field label="What did you find?" unit="can stay empty" htmlFor="l-found" error={e.found}><textarea id="l-found" rows={2} maxLength={1000} value={d.found} onChange={(ev) => set({ found: ev.target.value })} /></Field>
            <Field label="What do you plan?" htmlFor="l-plan" error={e.plan}><textarea id="l-plan" rows={2} maxLength={1000} value={d.plan} onChange={(ev) => set({ plan: ev.target.value })} /></Field>
            <Field label="What did you talk about with this person?" htmlFor="l-told" error={e.told}><textarea id="l-told" rows={2} maxLength={500} value={d.told} onChange={(ev) => set({ told: ev.target.value })} /></Field>
            <Chips label="Can it go ahead?" about="Can it go ahead" options={[['yes', 'Yes'], ['no', 'Not yet']]} value={d.go === null ? '' : d.go ? 'yes' : 'no'} onPick={(v) => set({ go: v === 'yes' })} error={e.go} />
            {d.go === false && <Field label="What has to happen first?" htmlFor="l-why" error={e.why}><input id="l-why" maxLength={300} autoComplete="off" value={d.why} onChange={(ev) => set({ why: ev.target.value })} /></Field>}
            <Foot onDone={onDone} busy={form.processing}>Sign with my name</Foot>
        </form>
    );
}

/** One text, and when it was. */
export function StepForm({ f, onDone, step, name, label, unit, button, long }: Props & { step: string; name?: string; label?: string; unit?: string; button: string; long?: boolean }) {
    const form = useForm({ words: '', early: false, at: f.now, key: newKey() });
    const [d, e] = [form.data, form.errors as Errors];
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    const input = { id: 's-words', maxLength: long ? 1000 : 300, value: d.words, onChange: (ev: { target: { value: string } }) => set({ words: ev.target.value }) };
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.transform((x) => ({ ...(name ? { [name]: x.words } : {}), at: x.early ? x.at.slice(0, 16) : null, key: x.key }) as never); form.post(`/centre/sleep/${f.id}/${step}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {name && <Field label={label!} unit={unit} htmlFor="s-words" error={e[name]}>{long ? <textarea rows={3} {...input} /> : <input autoComplete="off" {...input} />}</Field>}
            <When early={d.early} at={d.at} error={e.at} onChange={(early, at) => set({ early, at })} />
            <Foot onDone={onDone} busy={form.processing}>{button}</Foot>
        </form>
    );
}

/** The program knows no medicine and no amount. */
export function GivenForm({ f, onDone }: Props) {
    const form = useForm({ what: '', amount: '', way: '' as SleepWay | '', early: false, at: f.now, key: newKey() });
    const [d, e] = [form.data, form.errors as Errors];
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.transform((x) => ({ what: x.what, amount: x.amount, way: x.way, at: x.early ? x.at.slice(0, 16) : null, key: x.key }) as never); form.post(`/centre/sleep/${f.id}/given`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {f.allergies.length > 0 && <p className="rounded-2xl border-2 border-bad bg-[#fff5f6] p-3 break-words"><b>Allergies that somebody wrote down:</b> {f.allergies.map((a) => a.words).join('; ')}. The program does not compare.</p>}
            <div className="grid gap-4 sm:grid-cols-2"><Field label="What was given?" htmlFor="g-what" error={e.what}><input id="g-what" maxLength={120} autoComplete="off" value={d.what} onChange={(ev) => set({ what: ev.target.value })} /></Field><Field label="How much?" unit="with the unit" htmlFor="g-amount" error={e.amount}><input id="g-amount" maxLength={60} autoComplete="off" value={d.amount} onChange={(ev) => set({ amount: ev.target.value })} /></Field></div>
            <Chips label="How?" about="How" options={Object.entries(sleepWays) as [SleepWay, string][]} value={d.way} onPick={(way) => set({ way })} error={e.way} />
            <When early={d.early} at={d.at} error={e.at} onChange={(early, at) => set({ early, at })} />
            <Foot onDone={onDone} busy={form.processing}>Write it down</Foot>
        </form>
    );
}

export function CameForm({ f, onDone }: Props) {
    const form = useForm({ words: '', taker: '', early: false, at: f.now, key: newKey() });
    const [d, e] = [form.data, form.errors as Errors];
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.transform((x) => ({ words: x.words, taker: x.taker, at: x.early ? x.at.slice(0, 16) : null, key: x.key }) as never); form.post(`/centre/sleep/${f.id}/came`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="What does recovery have to know?" htmlFor="c-words" error={e.words}><textarea id="c-words" rows={3} maxLength={1000} value={d.words} onChange={(ev) => set({ words: ev.target.value })} /></Field>
            <Field label="Who takes over?" unit="name" htmlFor="c-taker" error={e.taker}><input id="c-taker" maxLength={120} autoComplete="off" value={d.taker} onChange={(ev) => set({ taker: ev.target.value })} /></Field>
            <When early={d.early} at={d.at} error={e.at} onChange={(early, at) => set({ early, at })} />
            <Foot onDone={onDone} busy={form.processing}>Handed over</Foot>
        </form>
    );
}

/** Every answer has to be chosen new. Nothing is filled in from the last time. */
export function ScoreForm({ f, onDone }: Props) {
    const rule = f.score!;
    const form = useForm({ rule: rule.id, picked: {} as Record<string, number>, words: '', key: newKey() });
    const [d, e] = [form.data, form.errors as Errors];
    const sum = wakeSum(rule, d.picked);
    const pick = (k: string, v: string) => { form.setData('picked', { ...d.picked, [k]: Number(v) }); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post(`/centre/sleep/${f.id}/score`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {rule.parts.map((p) => <div key={p.key} className="rounded-2xl border-[1.5px] border-line p-3.5"><Chips label={p.words} about={p.words} options={p.options.map((o, i): [string, string] => [String(i), `${o.words} (${o.points})`])} value={d.picked[p.key] === undefined ? '' : String(d.picked[p.key])} onPick={(v) => pick(p.key, v)} error={e[`picked.${p.key}`]} />{p.least !== null && <p className="mt-2 text-mute">At least {p.least} here</p>}</div>)}
            <p aria-live="polite" className="rounded-2xl bg-k-tint p-3.5 text-lg">{sum ? <><b className="num text-2xl">{sum.total}</b> of {rule.enough} points that are needed. <b>{sum.enough ? 'Enough' : 'Not enough'}</b>{sum.low.length > 0 && `: ${sum.low.join(', ')}`}</> : 'The sum comes when every line has an answer.'}</p>
            <Field label="Something to add?" unit="can stay empty" htmlFor="sc-words" error={e.words}><input id="sc-words" maxLength={300} autoComplete="off" value={d.words} onChange={(ev) => form.setData('words', ev.target.value)} /></Field>
            <Foot onDone={onDone} busy={form.processing}>Write down the score</Foot>
        </form>
    );
}

/** With the score, or without it and with a reason. */
export function LeaveForm({ f, onDone, without }: Props & { without: boolean }) {
    const form = useForm({ to: '' as SleepTo | '', taker: '', words: '', why: '', second: '', key: newKey() });
    const [d, e] = [form.data, form.errors as Errors];
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post(`/centre/sleep/${f.id}/${without ? 'without' : 'left'}`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {without && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Go first, if it cannot wait.</b> This can be written on the way or afterwards.</p>}
            <Chips label="Where to?" about="Where to" options={Object.entries(sleepTo) as [SleepTo, string][]} value={d.to} onPick={(to) => set({ to })} error={e.to} />
            <Field label="Who takes over there?" unit="name" htmlFor="le-taker" error={e.taker}><input id="le-taker" maxLength={120} autoComplete="off" value={d.taker} onChange={(ev) => set({ taker: ev.target.value })} /></Field>
            {without ? <><Field label="Why without the score?" htmlFor="le-why" error={e.why}><textarea id="le-why" rows={2} maxLength={400} value={d.why} onChange={(ev) => set({ why: ev.target.value })} /></Field><Field label="Who agrees?" unit="a second person" htmlFor="le-second" error={e.second}><input id="le-second" maxLength={120} autoComplete="off" value={d.second} onChange={(ev) => set({ second: ev.target.value })} /></Field></>
                : <Field label="What does the next place have to know?" htmlFor="le-words" error={e.words}><textarea id="le-words" rows={3} maxLength={1000} value={d.words} onChange={(ev) => set({ words: ev.target.value })} /></Field>}
            <Foot onDone={onDone} busy={form.processing}>{without ? 'Leaves without the score' : 'Leaves recovery'}</Foot>
        </form>
    );
}

export function SignForm({ f, onDone, gaps }: Props & { gaps: number }) {
    const form = useForm({ read: false as boolean, words: '', key: newKey() });
    const e = form.errors as Errors;
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post(`/centre/sleep/${f.id}/sign`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {gaps > 0 && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>{gaps} {gaps === 1 ? 'minute' : 'minutes'} without numbers.</b> Nothing was filled in. If you know what happened, write it below.</p>}
            <Field label="Something for the record?" unit="can stay empty" htmlFor="si-words" error={e.words}><textarea id="si-words" rows={2} maxLength={1000} value={form.data.words} onChange={(ev) => form.setData('words', ev.target.value)} /></Field>
            <Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read the whole record, and it is true</Tick>{wrong(e.read)}
            <Foot onDone={onDone} busy={form.processing}>Sign the record</Foot>
        </form>
    );
}

/** Keeps which form is open, so only one is. */
export function useOne(): [string, (k: string) => void, () => void] {
    const [open, setOpen] = useState('');
    return [open, setOpen, () => setOpen('')];
}
