import { newKey } from '@bwm/domain/bill';
import { doorClock, dueWords, hourEnds, hourKinds, hourLine, mustNot, spell, taskOrder, type ArrivalPage, type HourEnd, type HourTask } from '@bwm/domain/first-hour';
import { awakeWords, cardReasons, sexWords, tripMeasures, withoutCard, type CardReason, type Sex } from '@bwm/domain/trips';
import { router, useForm } from '@inertiajs/react';
import { Check, CreditCard, FolderOpen, Gauge, HandHelping, ListChecks, MessageSquareText, Phone, Plus, ShieldAlert, Timer } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Tick } from './calls';
import { day } from './money';
import { Chips, small, taken, WordsForm, wrong } from './special';
import { Button, Card, Field, Pill } from './ui';

const at = (id: string, more = '') => `/centre/first-hour/${id}${more}`;

/** Runs in the browser, from the time that the server wrote down. Read aloud only in minutes. */
export function DoorClock({ p }: { p: ArrivalPage }) {
    const on = p.state === 'on';
    const [now, setNow] = useState(() => new Date(p.tick).getTime());
    // The time of the server counts. The clock of this device can be wrong.
    useEffect(() => { const server = new Date(p.tick).getTime(); const began = performance.now(); setNow(server); if (!on) return; const timer = setInterval(() => setNow(server + performance.now() - began), 1000); return () => clearInterval(timer); }, [on, p.tick]);
    return <p className="shrink-0"><span className="block text-mute">{on ? 'Since the door' : 'Was here for'}</span><span className="sr-only">{spell(p.minutes)}</span><b aria-hidden className="num block font-head text-5xl tabular-nums" data-testid="door-clock">{on ? doorClock(p.clock, now) : spell(p.minutes)}</b></p>;
}

function Task({ p, t, onMeasure }: { p: ArrivalPage; t: HourTask; onMeasure: (t: HourTask) => void }) {
    const [not, setNot] = useState(false);
    const [busy, setBusy] = useState(false);
    const done = () => router.post(at(p.id, `/tasks/${t.id}/done`), {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <li className={`rounded-2xl border-2 p-3.5 ${t.late ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
            <div className="flex flex-wrap items-center gap-3"><div className="min-w-44 flex-1"><b className="font-head text-lg break-words">{t.words}</b><p className={t.late ? 'font-semibold text-bad' : 'text-mute'}>{t.kind === 'test' && `${hourKinds.test}. `}{dueWords(t)}</p></div>
                <div className="flex gap-2 max-sm:w-full"><Button quiet className={small} aria-label={`Not needed: ${t.words}`} onClick={() => setNot(!not)}>Not needed</Button>{t.kind === 'measure' ? <Button icon={Gauge} className="min-h-14 max-sm:flex-1" aria-label={`Measure: ${t.words}`} onClick={() => onMeasure(t)}>Measure</Button> : <Button icon={Check} className="min-h-14 max-sm:flex-1" aria-label={`Done: ${t.words}`} disabled={busy} onClick={done}>Done</Button>}</div></div>
            {not && <WordsForm path={at(p.id, `/tasks/${t.id}/not`)} name="words" label="Why is it not needed?" button="It is not needed" onDone={() => setNot(false)} />}
        </li>
    );
}

export function Tasks({ p, onMeasure }: { p: ArrivalPage; onMeasure: (t: HourTask) => void }) {
    const on = p.state === 'on';
    const { open, ended } = taskOrder(p.tasks);
    const [more, setMore] = useState(false);
    const [busy, setBusy] = useState(false);
    const free = p.sets.filter((s) => !s.open);
    return (
        <Card area="centres" title="What has to be done" note={p.tasks.length ? `${ended.length} of ${p.tasks.length} are finished` : 'Open a set, or write one line'}>
            {on && free.length > 0 && <div className="mb-4 grid gap-2.5 sm:grid-cols-2">{free.map((s) => <button key={s.id} type="button" disabled={busy} aria-label={`Open the set ${s.name}`} onClick={() => router.post(at(p.id, '/sets'), { form: s.id, key: newKey() }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })} className="flex min-h-16 items-center gap-3 rounded-2xl border-2 border-k bg-k-tint p-3 text-left disabled:opacity-60"><ListChecks size={24} aria-hidden className="shrink-0" /><span className="min-w-0"><b className="font-head text-lg break-words">{s.name}</b><span className="block">{s.many} {s.many === 1 ? 'line' : 'lines'}, signed by {s.signed}</span></span></button>)}</div>}
            {open.length > 0 && (on ? <ol className="grid gap-2.5" aria-label="Open lines">{open.map((t) => <Task key={t.id} p={p} t={t} onMeasure={onMeasure} />)}</ol> : <div className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Was still open at the end:</b><ul className="mt-1 list-disc pl-6">{open.map((t) => <li key={t.id} className="break-words">{t.words}</li>)}</ul></div>)}
            {on && (more ? <WordsForm path={at(p.id, '/tasks')} name="words" more={{ key: newKey() }} label="What has to be done?" button="Write it on the list" onDone={() => setMore(false)} /> : <Button quiet icon={Plus} className="mt-3 max-sm:w-full" onClick={() => setMore(true)}>One more line</Button>)}
            {ended.length > 0 && <ul className="mt-4 grid gap-2" aria-label="Finished lines">{ended.map((t) => <li key={t.id} className="flex items-start gap-3 border-b border-line pb-2 last:border-0"><b className="num w-16 shrink-0">{t.after === null ? 'Not' : spell(t.after)}</b><span className="min-w-0 flex-1 break-words"><b className={t.state === 'not' ? 'text-mute line-through' : ''}>{t.words}</b>{t.state === 'not' && <span> Not needed: {t.end}</span>}{t.state === 'done' && t.end && <span className="block">{t.end}</span>}<span className="block text-mute">{t.by}, {t.ended?.slice(11)}{t.over && ', after its time'}</span></span></li>)}</ul>}
        </Card>
    );
}

export function Measure({ p, task, onDone }: { p: ArrivalPage; task: HourTask | null; onDone: () => void }) {
    const form = useForm<{ values: Record<string, string>; key: string }>({ values: {}, key: newKey() });
    const v = form.data.values;
    const put = (k: string, x: string) => { form.setData('values', { ...v, [k]: x }); form.clearErrors(); };
    return (
        <Card area="money" title={task ? task.words : 'Measured'} note="Type only what you have measured">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, task: task?.id ?? null }) as never); form.post(at(p.id, '/values'), { preserveScroll: true, onSuccess: (x) => { if (taken(x)) { form.setData({ values: {}, key: newKey() }); onDone(); } } }); }}>
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">{tripMeasures.map((m) => <Field key={m.key} label={m.title} unit={m.unit} htmlFor={`v-${m.key}`}><input id={`v-${m.key}`} inputMode="decimal" autoComplete="off" className="num !text-2xl" value={v[m.key] ?? ''} onChange={(e) => put(m.key, e.target.value)} /></Field>)}</div>
                <Chips label="Awake" options={Object.entries(awakeWords)} value={v.awake ?? ''} onPick={(k) => put('awake', v.awake === k ? '' : k)} />
                {wrong(form.errors.values)}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Gauge} className="min-h-14 flex-1" disabled={form.processing}>Save the numbers</Button></div>
            </form>
        </Card>
    );
}

export function Say({ p }: { p: ArrivalPage }) {
    const form = useForm({ words: '', key: newKey() });
    return (
        <Card area="day" title="Write what happens" note="Seen, said or given. With your name and the time">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(at(p.id, '/words'), { preserveScroll: true, onSuccess: (x) => { if (taken(x)) form.setData({ words: '', key: newKey() }); } }); }}>
                <Field label="Words" unit="a medicine: which, how much, how" htmlFor="say-words" error={form.errors.words}><textarea id="say-words" rows={2} maxLength={1000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
                <Button type="submit" icon={MessageSquareText} className="min-h-14" disabled={form.processing}>Write it down</Button>
                <p className="text-mute">Writing it here is no order. A medicine needs the signature of a doctor.</p>
            </form>
        </Card>
    );
}

export function CardPart({ p }: { p: ArrivalPage }) {
    const form = useForm({ code: '', reason: '' as CardReason | '', words: '' });
    const c = p.card;
    const part = (title: string, lines: string[], none: string) => <div><h3 className="text-lg">{title}</h3>{lines.length ? <ul className="mt-1 list-disc pl-6">{lines.map((l) => <li key={l} className="text-lg font-semibold break-words">{l}</li>)}</ul> : <p className="text-mute">{none}</p>}</div>;
    if (c) return (
        <Card area="support" title={`Card of ${c.name}`} note={`Born ${day(c.birthDate)}. Is this the person? Nobody has checked these words`}><div className="grid gap-4">
            {part('Must not get', c.allergies, 'Nothing is written. That does not mean that there is nothing.')}{part('Takes', c.medicines, 'Nothing is written.')}{part('Has', c.illnesses, 'Nothing is written.')}{c.more && <p className="break-words">{c.more}</p>}
            {c.allergies.length > 0 && !p.mustNot.some((m) => m.from === 'card') && <Button icon={ShieldAlert} className="min-h-14" onClick={() => router.post(at(p.id, '/must-not'), { words: c.allergies.join('; '), from: 'card', key: newKey() }, { preserveScroll: true })}>Tell the team what the person must not get</Button>}
            {c.contacts.map((x) => <a key={x.phone} href={`tel:${x.phone.replace(/[^\d+]/g, '')}`} className="inline-flex min-h-14 items-center gap-2 rounded-2xl border-2 border-k px-4 font-head text-lg font-bold"><Phone size={20} aria-hidden /><span className="min-w-0 break-words">Call {x.name}{x.who && `, ${x.who}`}</span></a>)}
            <p className="text-mute">It closes at {c.until.slice(11)}, and is open only for you. Colleagues read what you write down.</p></div></Card>
    );
    return (
        <Card area="support" title="Emergency card of the patient" note="In the wallet, on the phone or on the fridge">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(at(p.id, '/card'), { preserveScroll: true, onSuccess: (x) => { if (taken(x)) form.reset(); } }); }}>
                <Chips label="Why do you open it?" options={Object.entries(cardReasons) as [CardReason, string][]} value={form.data.reason} onPick={(k) => { form.setData('reason', k); form.clearErrors('reason'); }} error={form.errors.reason} />
                <Field label="Why now, in your words" unit="the patient reads it" htmlFor="card-words" error={form.errors.words}><input id="card-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <Field label="The 12 numbers of the card" htmlFor="card-code" error={form.errors.code}><input id="card-code" inputMode="numeric" autoComplete="off" maxLength={20} className="num !text-2xl" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors('code'); }} /></Field>
                <Button type="submit" icon={CreditCard} className="min-h-14" disabled={form.processing}>Open the card</Button>
                <p className="text-mute">The patient gets a message, and sees your name and the reason. {withoutCard}</p>
            </form>
        </Card>
    );
}

export function WhoPart({ p }: { p: ArrivalPage }) {
    const who = useForm(p.who);
    const file = useForm({ number: '', born: '' });
    return (
        <Card area="setup" title="Who is it?" note="Care does not wait for this">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); who.post(at(p.id, '/who'), { preserveScroll: true }); }}>
                <Chips label="Sex" options={Object.entries(sexWords) as [Sex, string][]} value={who.data.sex} onPick={(v) => who.setData('sex', v)} />
                <div className="grid gap-3 sm:grid-cols-[2fr_1fr]"><Field label="Name" htmlFor="who-name"><input id="who-name" maxLength={100} autoComplete="off" value={who.data.name} onChange={(e) => who.setData('name', e.target.value)} /></Field><Field label="Age, about" htmlFor="who-age"><input id="who-age" maxLength={20} autoComplete="off" value={who.data.age} onChange={(e) => who.setData('age', e.target.value)} /></Field></div>
                <Button type="submit" quiet disabled={who.processing}>Save who it is</Button>
            </form>
            {!p.patient && <form noValidate className="mt-4 grid gap-3 border-t border-line pt-4" onSubmit={(e) => { e.preventDefault(); file.post(at(p.id, '/file'), { preserveScroll: true }); }}>
                <p><b>There is a file?</b> The number and the birth date both have to fit.</p>
                <div className="grid gap-3 sm:grid-cols-2"><Field label="Number of the file" htmlFor="file-number" error={file.errors.number}><input id="file-number" inputMode="numeric" autoComplete="off" value={file.data.number} onChange={(e) => { file.setData('number', e.target.value); file.clearErrors('number'); }} /></Field><Field label="Birth date in the file" htmlFor="file-born" error={file.errors.born}><input id="file-born" type="date" value={file.data.born} onChange={(e) => { file.setData('born', e.target.value); file.clearErrors('born'); }} /></Field></div>
                <Button type="submit" quiet icon={FolderOpen} disabled={file.processing}>Put it into this file</Button>
            </form>}
        </Card>
    );
}

function Written({ h }: { h: ArrivalPage['hands'][number] }) {
    return <div className="grid gap-2"><p>{h.by}, {h.at.slice(11)}. <b>{h.goes ? `Goes to ${h.goes}` : 'Stays here'}</b></p><dl className="grid gap-2">{h.body.map((b, i) => <div key={i} className="border-b border-line pb-2 last:border-0"><dt className="text-mute">{b.title}</dt><dd className={`text-lg break-words whitespace-pre-line ${b.words ? 'font-semibold' : 'text-bad'}`}>{b.words || 'Nothing is written here'}</dd></div>)}</dl></div>;
}

export function HandOver({ p }: { p: ArrivalPage }) {
    const fields = p.form?.fields ?? [{ key: '1', title: 'What the next person has to know', help: '', must: true }];
    const [writes, setWrites] = useState(false);
    const [stays, setStays] = useState<'here' | 'goes' | ''>('');
    const [ends, setEnds] = useState(false);
    const [busy, setBusy] = useState(false);
    const form = useForm<{ fields: Record<string, string>; goes: string; key: string }>({ fields: {}, goes: '', key: newKey() });
    const off = useForm<{ why: HourEnd | ''; words: string; sure: boolean }>({ why: '', words: '', sure: false });
    const errors = form.errors as Record<string, string | undefined>;
    const waits = p.hands.find((h) => !h.taken);
    const open = p.tasks.filter((t) => t.state === 'open').length;
    const post = (to: string, data: Record<string, number> = {}) => router.post(at(p.id, to), data, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <Card area="money" title="Hand over" note="To a person who has read it">
            {waits ? <div className="grid gap-4"><Written h={waits} />{open > 0 && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>{open === 1 ? 'One line is still open.' : `${open} lines are still open.`}</b> Read them in the list too.</p>}
                {waits.mine ? <><p className="rounded-2xl bg-[#e8ecff] p-3.5"><b>Somebody else has to take over.</b> Stay with the patient until then.</p><Button quiet disabled={busy} onClick={() => post('/handover/back')}>Take it back</Button></> : <Button icon={HandHelping} className="min-h-16 text-xl" disabled={busy} onClick={() => post('/handover/take', { read: p.read })}>I have read it, and I take over</Button>}</div>
                : writes ? <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); if (stays === '') { form.setError('goes', 'Choose where the patient goes.'); return; } form.transform((d) => ({ ...d, form: p.form?.id ?? null, stays: stays === 'here', goes: stays === 'goes' ? d.goes : null }) as never); form.post(at(p.id, '/handover'), { preserveScroll: true, onSuccess: (x) => { if (taken(x)) setWrites(false); } }); }}>
                    {!p.form && <p className="rounded-2xl bg-[#fff1cf] p-3.5">Your hospital has signed no order of the handover yet. Until then it is one free text.</p>}
                    {fields.map((f) => <Field key={f.key} label={f.title} unit={[f.help, !f.must && 'can stay empty'].filter(Boolean).join(', ') || undefined} htmlFor={`hand-${f.key}`} error={errors[`fields.${f.key}`]}><textarea id={`hand-${f.key}`} rows={2} maxLength={600} value={form.data.fields[f.key] ?? ''} onChange={(e) => { form.setData('fields', { ...form.data.fields, [f.key]: e.target.value }); form.clearErrors(); }} /></Field>)}
                    {wrong(errors.fields)}
                    <Chips label="Where does the patient go?" options={[['here', 'Stays here, with a colleague'], ['goes', 'To another place']]} value={stays} onPick={(v) => { setStays(v); form.clearErrors(); }} error={stays === 'goes' ? undefined : errors.goes} />
                    {stays === 'goes' && <Field label="To which place?" unit="for example theatre 2" htmlFor="hand-goes" error={errors.goes}><input id="hand-goes" maxLength={120} autoComplete="off" value={form.data.goes} onChange={(e) => { form.setData('goes', e.target.value); form.clearErrors(); }} /></Field>}
                    <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setWrites(false)}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>Ask a colleague to take over</Button></div>
                </form>
                : ends ? <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); off.post(at(p.id, '/off'), { preserveScroll: true }); }}>
                    <Chips label="How did it end?" options={Object.entries(hourEnds) as [HourEnd, string][]} value={off.data.why} onPick={(v) => { off.setData('why', v); off.clearErrors(); }} error={off.errors.why} />
                    <Field label={off.data.why === 'out' ? 'Who has taken over, and where does this person work?' : 'A few words'} unit={off.data.why === 'out' ? undefined : 'can stay empty'} htmlFor="off-words" error={off.errors.words}><input id="off-words" maxLength={200} autoComplete="off" value={off.data.words} onChange={(e) => { off.setData('words', e.target.value); off.clearErrors('words'); }} /></Field>
                    {open > 0 && <div><Tick on={off.data.sure} onFlip={() => { off.setData('sure', !off.data.sure); off.clearErrors('sure'); }}>{open === 1 ? 'One line stays open, and I know why' : `${open} lines stay open, and I know why`}</Tick>{wrong(off.errors.sure)}</div>}
                    <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setEnds(false)}>Back</Button><Button type="submit" disabled={off.processing}>End it</Button></div>
                </form>
                : p.state === 'on' && <div className="grid gap-2.5"><Button icon={HandHelping} className="min-h-16 text-xl" onClick={() => setWrites(true)}>Hand over</Button><Button quiet onClick={() => setEnds(true)}>It ends without a handover</Button></div>}
            {p.hands.filter((h) => h.taken).map((h) => <details key={h.id} className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">{h.taken!.by} took over at {h.taken!.at.slice(11)}</summary><Written h={h} /></details>)}
        </Card>
    );
}

/** Every step in its order. Nobody can change it. */
export function HourLines({ p }: { p: ArrivalPage }) {
    return <Card title="Every step" note="Nobody can change it. The newest first"><ol className="grid gap-2">{[...p.lines].reverse().map((l) => { const s = hourLine(l); return <li key={l.id} className="flex items-start gap-3 border-b border-line pb-2 last:border-0"><span className="shrink-0"><b className="num block">{l.at.slice(11)}</b><span className="num text-mute">{spell(l.after)}</span></span><span className="min-w-0 flex-1 break-words"><b>{s.title}</b>{s.words && <span className="block whitespace-pre-line">{s.words}</span>}<span className="block text-mute">{l.by}</span></span></li>; })}</ol></Card>;
}

/** Stands on top for everybody. What only one person has read on a card is said as exactly that. */
export function MustNot({ p }: { p: ArrivalPage }) {
    const [does, setDoes] = useState('');
    const { known, ask } = mustNot(p);
    const on = p.state === 'on';
    return (
        <section aria-label="Must not get" className={`mt-4 rounded-3xl border-2 p-4 ${known.length || ask.length ? 'border-bad bg-[#fff5f6]' : 'border-line bg-white'}`}>
            <div className="flex flex-wrap items-start gap-3"><ShieldAlert size={28} aria-hidden className={`shrink-0 ${known.length || ask.length ? 'text-bad' : ''}`} /><div className="min-w-52 flex-1">
                {ask.length > 0 && <p className="text-lg"><b>{ask.join(' and ')} has read the card of the patient.</b> Only this person can see it. Ask what stands there.</p>}
                {known.length > 0 ? <><b className="font-head text-lg">Must not get</b><ul className="grid gap-1.5">{known.map((n) => <li key={n.key ?? n.words + n.from} className="flex flex-wrap items-center gap-x-3 text-lg"><span className="min-w-0 break-words"><b>{n.words}</b> <span className="text-mute">{n.from}</span></span>{on && n.key && does !== n.key && <button type="button" aria-label={`This is wrong: ${n.words}`} className="min-h-11 font-semibold underline" onClick={() => setDoes(n.key!)}>This is wrong</button>}{does === n.key && n.key && <div className="w-full"><WordsForm path={at(p.id, `/must-not/${n.key}`)} label="Why is it wrong?" button="Take it away" onDone={() => setDoes('')} /></div>}</li>)}</ul></>
                    : ask.length === 0 && <p><b>Nobody has written an allergy.</b> That does not mean that there is none. {p.patient ? 'Ask.' : 'Ask the person, the family, or read the card.'}</p>}
            </div>{on && does !== 'new' && <Button quiet icon={Plus} className={`${small} max-sm:w-full`} onClick={() => setDoes('new')}>Must not get this</Button>}</div>
            {does === 'new' && <WordsForm path={at(p.id, '/must-not')} name="words" more={{ from: 'told', key: newKey() }} label="What must this person not get?" button="Write it on top" onDone={() => setDoes('')} />}
        </section>
    );
}

export const StateHere = ({ p }: { p: ArrivalPage }) => (p.crew?.state === 'on' && p.state === 'on' ? <Pill area="day" icon={Timer}>Still with the crew</Pill> : p.state === 'on' ? <Pill area="centres" icon={Timer}>With {p.with}</Pill> : <Pill area={p.state === 'over' ? 'money' : 'setup'}>{p.ended?.why}{p.ended?.words && `: ${p.ended.words}`}</Pill>);
