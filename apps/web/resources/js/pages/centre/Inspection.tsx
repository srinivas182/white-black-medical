import { fileParts, lookedAt, pageWords, subjects, type FilePart, type FileRow, type Finding, type InspectionPage, type Subject } from '@bwm/domain/inspect';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Copy, DoorClosed, DoorOpen, FileText, Plus, Printer } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { FindingCard, FindingForm, Judge } from '@/kit/inspect';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import { chip } from '@/kit/passport';
import type { CentreFrame } from '@/kit/page';
import { small, taken, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const box = 'mt-0.5 !size-6 !min-h-0 shrink-0';

function Fresh({ f, name }: { f: { link: string; code: string }; name: string }) {
    const [copied, setCopied] = useState(false);
    return (
        <section role="region" aria-label="Link and code" className="mt-4 rounded-3xl border-2 border-k bg-white p-4"><p className="text-lg"><b>For {name}. We show this once.</b></p>
            <ol className="mt-3 grid gap-3"><li><b>1. Send the link to the email address of the office.</b><span className="mt-1 block rounded-2xl bg-k-tint p-3 break-all">{f.link}</span><Button quiet icon={Copy} className={`mt-2 ${small}`} onClick={() => void navigator.clipboard?.writeText(f.link).then(() => setCopied(true))}>{copied ? 'Copied' : 'Copy the link'}</Button></li><li><b>2. Say the code to the inspector.</b> Never in the same email.<span className="mt-1 block font-head text-3xl font-bold tracking-wider">{f.code}</span></li></ol></section>
    );
}

function Change({ p, onDone }: { p: InspectionPage; onDone: () => void }) {
    const form = useForm({ subjects: p.subjects, until: p.until });
    const e = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post(`/centre/inspections/${p.id}/change`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <fieldset><legend className="mb-1.5 font-semibold">Which lists?</legend><div className="flex flex-wrap gap-2">{(Object.keys(subjects) as Subject[]).map((k) => <button key={k} type="button" aria-pressed={form.data.subjects.includes(k)} className={chip(form.data.subjects.includes(k))} onClick={() => form.setData('subjects', form.data.subjects.includes(k) ? form.data.subjects.filter((x) => x !== k) : [...form.data.subjects, k])}>{subjects[k].title}</button>)}</div>{wrong(e.subjects)}</fieldset>
            <Field label="Last day" htmlFor="c-until" error={e.until}><input id="c-until" type="date" min={p.today} value={form.data.until} onChange={(ev) => { form.setData('until', ev.target.value); form.clearErrors('until'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save</Button></div>
        </form>
    );
}

/** One patient, chosen parts, one question. File number and birth date, so that it is the right one. */
function Want({ p, onDone }: { p: InspectionPage; onDone: () => void }) {
    const form = useForm({ number: '', born: '', parts: [] as FilePart[], from: p.recordsFrom, until: p.recordsUntil, why: '', named: false, wait: false, quiet: '' });
    const e = form.errors as Record<string, string | undefined>;
    const field = (k: 'number' | 'born' | 'from' | 'until' | 'why' | 'quiet') => ({ id: `w-${k}`, value: form.data[k], onChange: (ev: { target: { value: string } }) => { form.setData(k, ev.target.value); form.clearErrors(k); } });
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(ev) => { ev.preventDefault(); form.transform(({ wait, ...d }) => ({ ...d, quiet: wait ? d.quiet || '-' : null } as never)); form.post(`/centre/inspections/${p.id}/files`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="File number" htmlFor="w-number" error={e.number}><input {...field('number')} inputMode="numeric" maxLength={9} autoComplete="off" /></Field><Field label="Birth date" htmlFor="w-born" error={e.born}><input {...field('born')} type="date" /></Field></div>
            <fieldset><legend className="mb-1.5 font-semibold">Which parts?</legend><div className="flex flex-wrap gap-2">{(Object.keys(fileParts) as FilePart[]).map((k) => <button key={k} type="button" aria-pressed={form.data.parts.includes(k)} className={chip(form.data.parts.includes(k))} onClick={() => { form.setData('parts', form.data.parts.includes(k) ? form.data.parts.filter((x) => x !== k) : [...form.data.parts, k]); form.clearErrors('parts'); }}>{fileParts[k]}</button>)}</div>{wrong(e.parts)}</fieldset>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="From" htmlFor="w-from" error={e.from}><input {...field('from')} type="date" /></Field><Field label="Until" htmlFor="w-until" error={e.until}><input {...field('until')} type="date" /></Field></div>
            <Field label="Which question does it answer?" unit="the patient reads this" htmlFor="w-why" error={e.why}><input {...field('why')} maxLength={300} autoComplete="off" /></Field>
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.named} onChange={(ev) => form.setData('named', ev.target.checked)} /><span>The letter asks for this person by name, so the name is needed</span></label>
            <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.wait} onChange={(ev) => form.setData('wait', ev.target.checked)} /><span>The office asks in writing to tell the patient only after the end</span></label>
            {form.data.wait && <Field label="Who asked for that, and why?" htmlFor="w-quiet" error={e.quiet}><input {...field('quiet')} maxLength={200} autoComplete="off" /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Prepare it</Button></div>
        </form>
    );
}

function FileLine({ f, p }: { f: FileRow; p: InspectionPage }) {
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="flex flex-wrap items-center gap-2"><b className="font-head text-lg">Patient {f.number}</b><Pill area={f.state === 'ready' ? 'money' : f.state === 'no' ? 'support' : 'day'}>{f.state === 'ready' ? 'Released' : f.state === 'no' ? 'Not released' : 'Waits for a reader'}</Pill></p>
            <p className="break-words">{f.patient}. {f.parts.map((x) => fileParts[x]).join(', ')}, {day(f.from)} to {day(f.until)}. {f.named ? 'With the name' : 'Without the name'}</p><p className="break-words text-mute">{f.why}</p><p className="text-mute">{f.state === 'wanted' ? `Asked by ${f.by}` : `${f.by} decided`}{f.state === 'ready' && `, read ${f.looks} ${f.looks === 1 ? 'time' : 'times'}`}</p>{f.quiet && <p className="font-semibold">The patient sees it after the end: {f.quiet}</p>}
            <div className="mt-2 flex flex-wrap gap-2">{f.state === 'wanted' && p.may.read && <Button className={small} aria-label={`Read and decide: patient ${f.number}`} onClick={() => router.visit(`/centre/inspections/files/${f.id}`)}>Read and decide</Button>}{p.may.keep && p.state === 'open' && f.state !== 'no' && <Button quiet className={small} aria-label={`Take patient ${f.number} away`} onClick={() => router.post(`/centre/inspections/files/${f.id}/away`, {}, { preserveScroll: true })}>Take it away</Button>}</div></li>
    );
}

function Hand({ f, p, onDone }: { f: Finding; p: InspectionPage; onDone: () => void }) {
    const form = useForm({ for: f.forId ?? '', due: f.due });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/inspections/findings/${f.id}/hand`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <div className="grid gap-3 sm:grid-cols-2"><Field label="Who repairs it?" htmlFor="h-for" error={form.errors.for}><select id="h-for" value={form.data.for} onChange={(e) => { form.setData('for', e.target.value); form.clearErrors('for'); }}><option value="">Choose</option>{p.team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field><Field label="Until" htmlFor="h-due" error={form.errors.due}><input id="h-due" type="date" value={form.data.due} onChange={(e) => { form.setData('due', e.target.value); form.clearErrors('due'); }} /></Field></div>
            <div className="flex flex-wrap gap-2.5"><Button quiet className={small} onClick={onDone}>Back</Button><Button type="submit" className={small} disabled={form.processing}>Save</Button></div>
        </form>
    );
}

function Steps({ f, p }: { f: Finding; p: InspectionPage }) {
    const [open, setOpen] = useState<'' | 'hand' | 'done'>('');
    if (f.state === 'closed') return null;
    const mine = f.forId === p.me;
    if (f.state === 'done') return p.may.keep ? <><p className="mt-2 text-mute">The inspector looks at it on the page. After the visit you write down what the office says.</p>{(f.doneBy !== p.me || p.may.alone) && <Judge path={`/centre/inspections/findings/${f.id}/judge`} need />}</> : null;
    if (open === 'hand') return <Hand f={f} p={p} onDone={() => setOpen('')} />;
    if (open === 'done') return <WordsForm path={`/centre/inspections/findings/${f.id}/done`} name="words" label="What was done, and where can one see it?" button="It is repaired" onDone={() => setOpen('')} />;
    return (p.may.keep || mine) ? <div className="mt-3 flex flex-wrap gap-2">{p.may.keep && <Button quiet={!!f.forId} className={small} aria-label={`Who repairs finding ${f.number}`} onClick={() => setOpen('hand')}>{f.forId ? 'Another person or day' : 'Say who repairs it'}</Button>}{(p.may.keep || mine) && f.forId && <Button className={small} aria-label={`Finding ${f.number} is repaired`} onClick={() => setOpen('done')}>It is repaired</Button>}</div> : null;
}

function DayForm({ path, label, button, start }: { path: string; label: string; button: string; start: string }) {
    const form = useForm({ on: start });
    return <form noValidate className="mt-3 flex flex-wrap items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true }); }}><div className="min-w-44 flex-1"><Field label={label} htmlFor="d-on" error={form.errors.on}><input id="d-on" type="date" max={start} value={form.data.on} onChange={(e) => { form.setData('on', e.target.value); form.clearErrors(); }} /></Field></div><Button type="submit" quiet disabled={form.processing}>{button}</Button></form>;
}

/** One visit: who, what they may see, what they read, and what they found. */
export default function Inspection({ page: p, fresh, ...frame }: CentreFrame & { page: InspectionPage; fresh: { link: string; code: string } | null }) {
    const [form, setForm] = useState<'' | 'find' | 'file' | 'change'>('');
    const [reply, setReply] = useState('');
    const open = p.state === 'open';
    const w = pageWords[p.page];
    const act = (what: string) => router.post(`/centre/inspections/${p.id}/${what}`, {}, { preserveScroll: true });
    return (
        <CentreShell at="safety" title={`Inspection ${p.number}`} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/inspections')}>All inspections</Button>{p.findings.length > 0 && <Button quiet icon={Printer} onClick={() => router.visit(`/centre/inspections/${p.id}/answer`)}>The answer on paper</Button>}</div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.about.office}</h2><p className="mt-1 text-lg break-words">{p.about.name}. {p.about.why}</p><p className="mt-2 flex flex-wrap gap-2"><Pill area="day">{p.from === p.until ? day(p.from) : `${day(p.from)} to ${day(p.until)}`}</Pill><Pill area={open ? w.area : 'money'}>{open ? w.title : 'The visit is over'}</Pill></p></section>
            {fresh && <Fresh f={fresh} name={p.about.name} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {p.asks.length > 0 && <Card area="support" title="Questions of the inspector"><ul className="grid gap-2.5">{p.asks.map((a) => <li key={a.id} className="rounded-2xl bg-k-tint p-3.5 break-words"><b>{a.words}</b><span className="block text-mute">{when(a.at)}</span>{a.answer ? <p className="mt-1">{a.answer}</p> : reply === a.id ? <WordsForm path={`/centre/inspections/asks/${a.id}`} name="words" label="Your answer" button="Answer" onDone={() => setReply('')} /> : p.may.keep && <Button className={`mt-2 ${small}`} aria-label={`Answer: ${a.words}`} onClick={() => setReply(a.id)}>Answer</Button>}</li>)}</ul></Card>}
                    <Card area="day" title="Findings" note="The words stay as they were written">
                        {p.findings.length ? <ul className="grid gap-3">{p.findings.map((f) => <FindingCard key={`${f.id}${f.state}${f.forId}`} f={f}><Steps f={f} p={p} /></FindingCard>)}</ul> : <p>None yet.</p>}
                        {p.may.keep && (form === 'find' ? <FindingForm path={`/centre/inspections/${p.id}/findings`} today={p.today} team={p.team} onDone={() => setForm('')} /> : <Button quiet icon={Plus} className="mt-3" onClick={() => setForm('find')}>Type a finding from a letter</Button>)}
                    </Card>
                    <Card title="Files of patients" note="One by one, only for a question. Somebody who may read notes releases each one">
                        {p.files.length ? <ul className="grid gap-2.5">{p.files.map((f) => <FileLine key={f.id} f={f} p={p} />)}</ul> : <p>None. The lists have no names.</p>}
                        {p.may.keep && open && <div className="mt-3">{form === 'file' ? <Want p={p} onDone={() => setForm('')} /> : <Button quiet icon={Plus} onClick={() => setForm('file')}>The inspector needs a file</Button>}</div>}
                    </Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card area="control" title="Page for the inspector" note={`${day(p.recordsFrom)} to ${day(p.recordsUntil)}`}>
                        {form === 'change' ? <Change p={p} onDone={() => setForm('')} /> : <>
                            {p.subjects.length ? <ul className="grid gap-2">{p.subjects.map((s) => <li key={s}><button type="button" className="flex min-h-12 w-full items-center gap-3 rounded-2xl border-[1.5px] border-line bg-white px-3.5 py-2 text-left" onClick={() => router.visit(`/centre/inspections/${p.id}/lists/${s}`)}><FileText size={20} aria-hidden className="shrink-0 text-k" /><span className="min-w-0 break-words"><b>{subjects[s].title}</b><span className="sr-only">, look at it yourself</span></span></button></li>)}</ul> : <p>No list is chosen.</p>}
                            {p.stopped === 'codes' && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>Closed after 5 wrong codes.</b> Talk to the inspector before you open it again.</p>}
                            {p.may.keep && open && <div className="mt-3 flex flex-wrap gap-2.5">{p.page === 'open' || p.page === 'early' ? <Button quiet icon={DoorClosed} onClick={() => act('stop')}>Close the page now</Button> : p.page !== 'over' && <Button icon={DoorOpen} className="min-h-14 max-sm:w-full" onClick={() => act('door')}>Open a page for the inspector</Button>}<Button quiet className={small} onClick={() => setForm('change')}>Other lists or days</Button></div>}
                            <p className="mt-3 text-mute">Closing the page does not end the inspection. Do not refuse an inspector without a lawyer.</p></>}
                    </Card>
                    <Card title="Who was let in"><dl className="grid gap-2">{([['Law', p.about.law], ['Card', p.about.card ?? ''], ['Letter', [p.about.letter, p.about.letterOn && day(p.about.letterOn)].filter(Boolean).join(', ')], ['Card seen by', `${p.checkedBy}, ${when(p.checkedAt)}`], ['Office called', p.called ? 'Yes' : 'No']] as const).filter(([, v]) => v).map(([k, v]) => <div key={k}><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}</dl></Card>
                    <Card title="The written answer" note={p.answerDays ? `This office gives ${p.answerDays} working days after its findings` : 'Look in the letter until when you have to answer'}>
                        {p.reportOn && <p>The findings came on <b>{day(p.reportOn)}</b>.{p.answerUntil && !p.answeredOn && <> Answer until <b>{day(p.answerUntil)}</b>. Public holidays are not counted here.</>}{p.answeredOn && <> Answered on <b>{day(p.answeredOn)}</b>.</>}</p>}
                        {p.may.keep && !p.reportOn && <DayForm path={`/centre/inspections/${p.id}/report`} label="The findings came on" button="Write it down" start={p.today} />}{p.may.keep && p.reportOn && !p.answeredOn && <DayForm path={`/centre/inspections/${p.id}/answered`} label="We answered on" button="It is sent" start={p.today} />}
                    </Card>
                    <Card title="What the inspector opened" note="Nobody can change these lines">{p.looks.length ? <ul className="max-h-72 overflow-y-auto" tabIndex={0} aria-label="What the inspector opened">{p.looks.map((l) => <li key={l.id} className="flex justify-between gap-3 border-b border-line py-2"><span className="min-w-0 break-words">{lookedAt(l)}</span><span className="shrink-0 text-mute">{when(l.at)}</span></li>)}</ul> : <p>Nothing yet.</p>}</Card>
                    <Card title="What happened" note="Nobody can change these lines"><ul className="grid gap-2">{p.history.map((l) => <li key={l.id} className="border-b border-line pb-2 break-words last:border-0">{l.words}<span className="block text-mute">{when(l.at)}, {l.by}</span></li>)}</ul></Card>
                    {p.may.keep && open && <Button quiet className="max-sm:w-full" onClick={() => act('close')}>The visit is over</Button>}
                </div>
            </div>
        </CentreShell>
    );
}
