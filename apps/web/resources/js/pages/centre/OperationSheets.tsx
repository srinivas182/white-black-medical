import { hoursOf, sheetLanguages, sheetParts, type OperationSheet, type OperationSheets as Page, type PartKey, type SheetQuestion, type SheetText, type SheetWords } from '@bwm/domain/before-operation';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Languages, Pencil, Plus, Signature, X } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const keys = Object.keys(sheetParts) as PartKey[];
interface Q { words: string; kind: SheetQuestion['kind']; tell: SheetQuestion['tell'] }
interface S { words: string; hours: string }

function Write({ p, old, onDone }: { p: Page; old?: OperationSheet; onDone: () => void }) {
    const form = useForm<{ replaces: string | null; name: string; parts: Record<string, string>; questions: Q[]; stops: S[] }>({ replaces: old?.signed ? old.id : null, name: old?.name ?? '', parts: Object.fromEntries(keys.map((k) => [k, old?.parts.find((x) => x.key === k)?.words ?? ''])), questions: old?.questions.map(({ words, kind, tell }) => ({ words, kind, tell })) ?? [], stops: old?.stops.map((s) => ({ words: s.words, hours: hoursOf(s.minutes) })) ?? [] });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const set = <K extends 'parts' | 'questions' | 'stops' | 'name'>(k: K, v: (typeof d)[K]) => { form.setData(k, v as never); form.clearErrors(); };
    const question = (i: number, more: Partial<Q>) => set('questions', d.questions.map((q, j) => (j === i ? { ...q, ...more } : q)));
    const stop = (i: number, more: Partial<S>) => set('stops', d.stops.map((s, j) => (j === i ? { ...s, ...more } : s)));
    return (
        <Card area="setup" title={old ? `New version: ${old.name}` : 'What patients read before an operation'} note="Your hospital decides every word and every hour. Nothing comes from us" className="mb-4">
            <form noValidate className="grid gap-5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/operations/sheets', { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
                <Field label="Name of the operation" unit="as a patient understands it" htmlFor="s-name" error={errors.name}><input id="s-name" maxLength={120} autoComplete="off" value={d.name} onChange={(e) => set('name', e.target.value)} /></Field>
                {keys.map((k) => <Field key={k} label={sheetParts[k].title} unit={sheetParts[k].must ? 'short sentences, no foreign words' : 'can stay empty'} htmlFor={`p-${k}`} error={errors[`parts.${k}`]}><textarea id={`p-${k}`} rows={3} maxLength={4000} value={d.parts[k] ?? ''} onChange={(e) => set('parts', { ...d.parts, [k]: e.target.value })} /></Field>)}
                <section className="grid gap-3"><h3 className="text-xl">Hours without food and drink</h3><p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Counted back from the beginning.</b> One line for each thing, for example food, milk, water. An anaesthetist should write or sign it.</p>
                    {d.stops.map((s, i) => <fieldset key={i} className="grid items-end gap-3 rounded-2xl border-[1.5px] border-line p-3.5 sm:grid-cols-[2fr_1fr_auto]"><legend className="px-1 font-semibold">Line {i + 1}</legend><Field label="What has to end?" htmlFor={`st-${i}`} error={errors[`stops.${i}.words`]}><input id={`st-${i}`} maxLength={120} autoComplete="off" value={s.words} onChange={(e) => stop(i, { words: e.target.value })} /></Field><Field label="Hours before" htmlFor={`sh-${i}`} error={errors[`stops.${i}.hours`]}><input id={`sh-${i}`} inputMode="decimal" maxLength={5} autoComplete="off" className="num" value={s.hours} onChange={(e) => stop(i, { hours: e.target.value.replace(',', '.') })} /></Field><Button quiet icon={X} className={small} aria-label={`Take away: line ${i + 1}`} onClick={() => set('stops', d.stops.filter((_, j) => j !== i))}>Take away</Button></fieldset>)}
                    {d.stops.length < p.most.stops && <Button quiet icon={Plus} className="justify-self-start" onClick={() => set('stops', [...d.stops, { words: '', hours: '' }])}>One more line</Button>}</section>
                <section className="grid gap-3"><h3 className="text-xl">Questions</h3>
                    {d.questions.map((q, i) => <fieldset key={i} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-semibold">Question {i + 1}</legend><Field label="Words" htmlFor={`q-${i}`} error={errors[`questions.${i}.words`]}><input id={`q-${i}`} maxLength={300} autoComplete="off" value={q.words} onChange={(e) => question(i, { words: e.target.value })} /></Field>
                        <Chips label="How is it answered?" about={`Question ${i + 1}`} options={[['yesno', 'Yes or no'], ['words', 'In words']]} value={q.kind} onPick={(v) => question(i, { kind: v, tell: '' })} />
                        <Chips label="When does somebody have to look at it?" about={`Question ${i + 1}`} options={q.kind === 'yesno' ? [['', 'Only if not known'], ['yes', 'After a yes'], ['no', 'After a no']] : [['', 'Not specially'], ['yes', 'Always']]} value={q.tell} onPick={(v) => question(i, { tell: v })} />
                        <Button quiet icon={X} className={`${small} justify-self-start`} aria-label={`Take away: question ${i + 1}`} onClick={() => set('questions', d.questions.filter((_, j) => j !== i))}>Take away</Button></fieldset>)}
                    {wrong(errors.questions)}{d.questions.length < p.most.questions && <Button quiet icon={Plus} className="justify-self-start" onClick={() => set('questions', [...d.questions, { words: '', kind: 'yesno', tell: '' }])}>One more question</Button>}</section>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save for the signature</Button></div>
            </form>
        </Card>
    );
}

function Translate({ s, old, onDone }: { s: OperationSheet; old?: SheetWords; onDone: () => void }) {
    const empty: SheetText = { name: '', parts: Object.fromEntries(s.parts.map((x) => [x.key, { title: '', words: '' }])), questions: Object.fromEntries(s.questions.map((q) => [q.key, ''])), stops: Object.fromEntries(s.stops.map((q) => [q.key, ''])) };
    const form = useForm<{ lang: string } & SheetText>({ lang: old?.lang ?? '', ...(old?.body ?? empty) });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const set = (k: string, v: unknown) => { form.setData(k as never, v as never); form.clearErrors(); };
    const line = (id: string, english: string, value: string, put: (v: string) => void, tall = false) => <div className="grid gap-1"><p className="rounded-xl bg-[#f3f5fa] p-2.5 break-words whitespace-pre-line" id={`en-${id}`}>{english}</p><Field label="In this language" htmlFor={`t-${id}`} error={errors[id]}>{tall ? <textarea id={`t-${id}`} aria-describedby={`en-${id}`} rows={3} value={value} onChange={(e) => put(e.target.value)} /> : <input id={`t-${id}`} aria-describedby={`en-${id}`} autoComplete="off" value={value} onChange={(e) => put(e.target.value)} />}</Field></div>;
    return (
        <Card area="support" title={`${s.name} in another language`} note="The English stands above each field" className="mb-4"><form noValidate className="grid gap-5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/operations/sheets/${s.id}/words`, { onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Written by somebody who speaks it, compared by somebody else who speaks it.</b> Do not take words from a machine without that. A wrong hour or a wrong risk can hurt.</p>
            <Chips label="Language" options={Object.entries(sheetLanguages).filter(([k]) => k !== 'en')} value={d.lang} onPick={(v) => set('lang', v)} error={errors.lang} />
            {line('name', s.name, d.name, (v) => set('name', v))}
            {s.parts.map((x) => <fieldset key={x.key} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-semibold">{x.title}</legend>{line(`parts.${x.key}.title`, x.title, d.parts[x.key]?.title ?? '', (v) => set('parts', { ...d.parts, [x.key]: { words: d.parts[x.key]?.words ?? '', title: v } }))}{line(`parts.${x.key}.words`, x.words, d.parts[x.key]?.words ?? '', (v) => set('parts', { ...d.parts, [x.key]: { title: d.parts[x.key]?.title ?? '', words: v } }), true)}</fieldset>)}
            {s.stops.map((x) => <div key={x.key}>{line(`stops.${x.key}`, x.words, d.stops[x.key] ?? '', (v) => set('stops', { ...d.stops, [x.key]: v }))}</div>)}
            {s.questions.map((x) => <div key={x.key}>{line(`questions.${x.key}`, x.words, d.questions[x.key] ?? '', (v) => set('questions', { ...d.questions, [x.key]: v }))}</div>)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save it for the comparison</Button></div>
        </form></Card>
    );
}

function Compare({ p, s, w }: { p: Page; s: OperationSheet; w: SheetWords }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ speaks: false as boolean, read: false as boolean });
    const pairs: [string, string][] = [[s.name, w.body.name], ...s.parts.flatMap((x): [string, string][] => [[x.title, w.body.parts[x.key]?.title ?? ''], [x.words, w.body.parts[x.key]?.words ?? '']]), ...s.stops.map((x): [string, string] => [x.words, w.body.stops[x.key] ?? '']), ...s.questions.map((x): [string, string] => [x.words, w.body.questions[x.key] ?? ''])];
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-2"><b className="min-w-28 flex-1 font-head text-lg">{w.title}</b><Pill area={w.checked ? 'money' : 'day'}>{w.checked ? 'Compared' : 'Not compared, nobody sees it'}</Pill><Button quiet className={small} aria-expanded={open} aria-label={`${open ? 'Close' : 'Read'}: ${s.name}, ${w.title}`} onClick={() => setOpen(!open)}>{open ? 'Close' : 'Read'}</Button></div>
            <p className="text-mute">Written by {w.by}.{w.checked && ` Compared by ${w.checked.by}, ${day(w.checked.at.slice(0, 10))}.`}</p>
            {open && <><ul className="mt-3 grid gap-2.5">{pairs.map(([a, b], i) => <li key={i} className="grid gap-2 border-b border-line pb-2.5 last:border-0 sm:grid-cols-2"><p className="break-words whitespace-pre-line text-mute">{a}</p><p lang={w.lang} className="font-semibold break-words whitespace-pre-line">{b}</p></li>)}</ul>
                {!w.checked && (w.byId === p.me ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Somebody else who speaks it has to compare it.</p> : <form noValidate className="mt-3 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/operations/words/${w.id}/check`, { preserveScroll: true }); }}><Tick on={form.data.speaks} onFlip={() => { form.setData('speaks', !form.data.speaks); form.clearErrors(); }}>I speak {w.title} well</Tick>{wrong(form.errors.speaks)}<Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have compared every line, and both say the same</Tick>{wrong(form.errors.read)}<Button type="submit" disabled={form.processing}>It says the same</Button></form>)}
                {p.can.write && <Button quiet icon={X} className={`${small} mt-3`} aria-label={`Take away ${w.title} of ${s.name}`} onClick={() => router.post(`/centre/operations/words/${w.id}/off`, {}, { preserveScroll: true })}>Take away</Button>}</>}
        </li>
    );
}

function One({ p, s, onNew, onTranslate }: { p: Page; s: OperationSheet; onNew: () => void; onTranslate: () => void }) {
    const form = useForm({ read: false as boolean });
    return (
        <Card area={s.signed ? 'money' : 'day'} title={s.name} note={`Written by ${s.by}, ${day(s.at.slice(0, 10))}.${s.signed ? ` Signed by ${s.signed.by}, ${day(s.signed.at.slice(0, 10))}` : ' Nobody can use it yet'}`} action={<Pill area={s.signed ? 'money' : 'day'} icon={s.signed ? Signature : undefined}>{s.signed ? 'Signed' : s.replaces ? 'New version, not signed' : 'Not signed'}</Pill>}>
            <ul className="mb-3 grid gap-1.5">{s.stops.map((x) => <li key={x.key} className="break-words"><b>{x.words}:</b> ends {hoursOf(x.minutes)} hours before</li>)}{s.stops.length === 0 && <li>No hours without food are written.</li>}</ul>
            <details open={!s.signed}><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Every word, and {s.questions.length} {s.questions.length === 1 ? 'question' : 'questions'}</summary><dl className="grid gap-2.5">{s.parts.map((x) => <div key={x.key}><dt className="text-mute">{x.title}</dt><dd className="break-words whitespace-pre-line">{x.words}</dd></div>)}</dl><ol className="mt-3 grid list-decimal gap-1.5 pl-6">{s.questions.map((q) => <li key={q.key} className="break-words">{q.words}<span className="block text-mute">{q.kind === 'yesno' ? 'Yes or no' : 'In words'}{q.tell && (q.kind === 'words' ? ', somebody looks at it always' : `, somebody looks at it after a ${q.tell}`)}</span></li>)}</ol></details>
            {!s.signed && p.can.sign && (s.byId === p.me ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Another doctor has to read and sign it.</p> : <form noValidate className="mt-3 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/operations/sheets/${s.id}/sign`, { preserveScroll: true }); }}>{s.replaces && s.used > 0 && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>{s.used} {s.used === 1 ? 'person comes' : 'people come'} with the old version.</b> They get a message and are asked again. The other languages have to be written again too.</p>}<Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every part, every question and every hour, and I agree</Tick>{wrong(form.errors.read)}<Button type="submit" icon={Signature} aria-label={`Sign it: ${s.name}`} disabled={form.processing}>Sign it</Button></form>)}
            {s.words.length > 0 && <ul className="mt-4 grid gap-2.5" aria-label={`Languages of ${s.name}`}>{s.words.map((w) => <Compare key={w.id} p={p} s={s} w={w} />)}</ul>}
            {p.can.write && <div className="mt-4 flex flex-wrap gap-2.5">{s.signed && <Button quiet icon={Pencil} className={small} aria-label={`New version of ${s.name}`} onClick={onNew}>New version</Button>}<Button quiet icon={Languages} className={small} aria-label={`Another language for ${s.name}`} onClick={onTranslate}>Another language</Button><Button quiet icon={X} className={small} aria-label={`Take away ${s.name}`} onClick={() => router.post(`/centre/operations/sheets/${s.id}/off`, {}, { preserveScroll: true })}>Take away</Button></div>}
        </Card>
    );
}

/** What patients read before an operation: written by the hospital, signed, and in their languages. */
export default function OperationSheets({ page: p, ...frame }: CentreFrame & { page: Page }) {
    const [does, setDoes] = useState<{ kind: 'write' | 'translate'; sheet?: OperationSheet } | null>(null);
    const begin = (kind: 'write' | 'translate', sheet?: OperationSheet) => { setDoes({ kind, sheet }); window.scrollTo(0, 0); };
    const signed = p.sheets.filter((s) => s.signed).length;
    return (
        <CentreShell at="operations" title="What patients read" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/operations')}>Before the operation</Button></div>
            {does?.kind === 'write' ? <Write p={p} old={does.sheet} onDone={() => setDoes(null)} /> : does?.sheet ? <Translate s={does.sheet} onDone={() => setDoes(null)} /> : <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{p.sheets.length === 0 ? 'Nothing is written yet' : `${signed} of ${p.sheets.length} can be used`}</h2><p className="mt-1 text-lg">One person writes, a doctor reads and signs. Another language needs two people who speak it.</p></div>{p.can.write && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => begin('write')}>Write one</Button>}</section>}
            <div className="grid items-start gap-4 lg:grid-cols-2">{p.sheets.map((s) => <One key={s.id} p={p} s={s} onNew={() => begin('write', s)} onTranslate={() => begin('translate', s)} />)}</div>
        </CentreShell>
    );
}
