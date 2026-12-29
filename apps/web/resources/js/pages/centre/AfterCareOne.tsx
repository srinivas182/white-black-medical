import { afterKinds, afterLook, afterPayers, daysAgo, mostServices, type AfterPage, type AfterPayer } from '@bwm/domain/after-care';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarClock, Check, FileText, FolderOpen, HeartPulse, Minus, Plus, ReceiptText, Send } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';

const to = (p: AfterPage, more: string) => `/centre/after-care/${p.id}${more}`;

/** For the care team. The own price list, and what was done as a help to remember. */
function Services({ p, onDone }: { p: AfterPage; onDone: () => void }) {
    const [many, setMany] = useState<Record<string, number>>(p.done?.services ?? {});
    const [find, setFind] = useState('');
    const form = useForm<{ emergency: 'yes' | 'no' | ''; nothing: boolean }>({ emergency: p.done?.emergency == null ? '' : p.done.emergency ? 'yes' : 'no', nothing: false });
    const errors = form.errors as Record<string, string | undefined>;
    const chosen = Object.entries(many).filter(([, n]) => n > 0);
    const rows = p.services.filter((s) => (many[s.id] ?? 0) > 0 || s.name.toLowerCase().includes(find.trim().toLowerCase()));
    const change = (id: string, by: number) => { setMany((m) => ({ ...m, [id]: Math.min(99, Math.max(0, (m[id] ?? 0) + by)) })); form.clearErrors(); };
    return (
        <Card area="day" title="What was done, for the bill" note="From your own price list. The desk sees this, and nothing about the illness">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ services: chosen.map(([id, n]) => ({ id, many: n })), nothing: d.nothing, emergency: d.emergency === '' ? null : d.emergency === 'yes' }) as never); form.post(to(p, '/done'), { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
                {p.did.length > 0 && <details className="rounded-2xl bg-[#fff1cf] px-3.5"><summary className="flex min-h-12 cursor-pointer items-center font-semibold">Help to remember: {p.did.length} finished {p.did.length === 1 ? 'line' : 'lines'}. Only the care team sees them</summary><ul className="list-disc pb-3 pl-6">{p.did.map((w, i) => <li key={i} className="break-words">{w}</li>)}</ul></details>}
                {p.services.length > 6 && <Field label="Find a service" htmlFor="find-service"><input id="find-service" autoComplete="off" value={find} onChange={(e) => setFind(e.target.value)} /></Field>}
                <ul className="grid gap-2" aria-label="Services">{rows.map((s) => { const n = many[s.id] ?? 0; return <li key={s.id} className={`flex items-center gap-3 rounded-2xl border-2 p-2.5 pl-3.5 ${n ? 'border-k bg-k-tint' : 'border-line'}`}><b className="min-w-0 flex-1 break-words">{s.name}</b>{n > 0 && <><Button quiet icon={Minus} className="!px-3" aria-label={`One ${s.name} less`} onClick={() => change(s.id, -1)} /><b className="num min-w-6 text-center text-xl" aria-live="polite">{n}</b></>}<Button quiet icon={Plus} className="!px-3" aria-label={n ? `One ${s.name} more` : `Add ${s.name}`} disabled={!n && chosen.length >= mostServices} onClick={() => change(s.id, 1)} /></li>; })}</ul>
                {rows.length === 0 && <p>{p.services.length ? 'No service has this name.' : 'No services yet. The owner adds them under Prices.'}</p>}
                {chosen.length === 0 && <Tick on={form.data.nothing} onFlip={() => { form.setData('nothing', !form.data.nothing); form.clearErrors(); }}>Nothing was done that costs money</Tick>}
                {wrong(errors.services)}
                <Chips label="Was it an emergency?" options={[['yes', 'Yes'], ['no', 'No']]} value={form.data.emergency} onPick={(v) => { form.setData('emergency', v); form.clearErrors(); }} error={errors.emergency} />
                <p className="text-mute">Your name stands beside it, also on the paper for whoever pays.</p>
                <div className="flex flex-wrap gap-2.5">{p.done && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" icon={Check} className="min-h-14 flex-1" disabled={form.processing}>Save what was done</Button></div>
            </form>
        </Card>
    );
}

function IntoFile({ p }: { p: AfterPage }) {
    const form = useForm({ number: '', born: '' });
    return (
        <Card area="support" title="Somebody knows the name now?" note="Both have to fit. The whole emergency moves into this file">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(to(p, '/file'), { preserveScroll: true }); }}>
                <div className="grid gap-3 sm:grid-cols-2"><Field label="Number of the file" htmlFor="number" error={form.errors.number}><input id="number" inputMode="numeric" autoComplete="off" value={form.data.number} onChange={(e) => { form.setData('number', e.target.value); form.clearErrors('number'); }} /></Field><Field label="Birth date in the file" htmlFor="born" error={form.errors.born}><input id="born" type="date" value={form.data.born} onChange={(e) => { form.setData('born', e.target.value); form.clearErrors('born'); }} /></Field></div>
                <Button type="submit" icon={FolderOpen} className="min-h-14" disabled={form.processing}>Put it into this file</Button>
                <p className="text-mute">No file yet? Register the patient first. Is the name not sure? Then wait.</p>
            </form>
        </Card>
    );
}

function Payer({ p, onDone }: { p: AfterPage; onDone: () => void }) {
    const form = useForm<{ payer: AfterPayer | '' }>({ payer: p.payer ?? '' });
    return (
        <Card area="centres" title="Who pays?" note="You can change it until somebody was asked">
            <form noValidate className="grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(to(p, '/payer'), { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
                <div role="group" aria-label="Who pays?" className="grid gap-2.5">{(Object.keys(afterPayers) as AfterPayer[]).map((k) => <Choice key={k} on={form.data.payer === k} onPick={() => { form.setData('payer', k); form.clearErrors(); }} title={afterPayers[k].title} note={k === 'aid' ? (p.patient?.aid ?? 'No medical aid stands in the file') : afterPayers[k].note} icon={k === 'aid' || k === 'self' ? ReceiptText : FileText} area="centres" />)}</div>
                {wrong(form.errors.payer)}
                <Button type="submit" className="min-h-14" disabled={form.processing}>Save who pays</Button>
            </form>
        </Card>
    );
}

function Outside({ p }: { p: AfterPage }) {
    const given = useForm({ on: p.today, reference: '' });
    const said = useForm<{ paid: 'yes' | 'no' | ''; words: string }>({ paid: '', words: '' });
    if (!p.given) return (
        <Card area="centres" title={`Hand in the form: ${afterPayers[p.payer!].title}`} note="The program sends nothing. The paper with the times helps you">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); given.post(to(p, '/given'), { preserveScroll: true }); }}>
                <div className="grid gap-3 sm:grid-cols-2"><Field label="Handed in on" htmlFor="given-on" error={given.errors.on}><input id="given-on" type="date" max={p.today} value={given.data.on} onChange={(e) => given.setData('on', e.target.value)} /></Field><Field label="Their number for it" unit="can stay empty" htmlFor="given-reference" error={given.errors.reference}><input id="given-reference" maxLength={100} autoComplete="off" value={given.data.reference} onChange={(e) => given.setData('reference', e.target.value)} /></Field></div>
                <Button type="submit" icon={Send} className="min-h-14" disabled={given.processing}>It is handed in</Button>
            </form>
        </Card>
    );
    return (
        <Card area="control" title={`What did they say? ${afterPayers[p.payer!].title}`} note={`Handed in on ${day(p.given.on)}${p.given.reference ? `, number ${p.given.reference}` : ''}`}>
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); said.transform((d) => ({ paid: d.paid === '' ? null : d.paid === 'yes', words: d.words }) as never); said.post(to(p, '/answered'), { preserveScroll: true }); }}>
                <Chips label="Did they pay?" options={[['yes', 'Yes, all of it'], ['no', 'No']]} value={said.data.paid} onPick={(v) => { said.setData('paid', v); said.clearErrors(); }} error={said.errors.paid} />
                <Field label="What did they say?" htmlFor="said-words" error={said.errors.words}><input id="said-words" maxLength={200} autoComplete="off" value={said.data.words} onChange={(e) => { said.setData('words', e.target.value); said.clearErrors(); }} /></Field>
                <Button type="submit" className="min-h-14" disabled={said.processing}>Write it down</Button>
            </form>
        </Card>
    );
}

function Watch({ p }: { p: AfterPage }) {
    const form = useForm({ on: p.watch?.on ?? '', words: p.watchWords ?? '' });
    return (
        <Card area="control" title="Look again on a day" note="You choose the day. The program knows no last day of a fund or a medical aid">
            {p.watch && <p className={`mb-3 rounded-2xl p-3.5 ${p.watch.now ? 'bg-[#fde7ea]' : 'bg-k-tint'}`}><b>{day(p.watch.on)}:</b> {p.watchWords}</p>}
            {p.can.bill && <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(to(p, '/watch'), { preserveScroll: true }); }}>
                <Field label="Day" htmlFor="watch-on" error={form.errors.on}><input id="watch-on" type="date" min={p.today} value={form.data.on} onChange={(e) => { form.setData('on', e.target.value); form.clearErrors('on'); }} /></Field>
                <Field label="What has to happen until then?" htmlFor="watch-words" error={form.errors.words}><input id="watch-words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button type="submit" quiet icon={CalendarClock} disabled={form.processing}>{p.watch ? 'Change the day' : 'Save the day'}</Button>{p.watch && <Button quiet onClick={() => router.post(to(p, '/watch'), { end: true }, { preserveScroll: true })}>Nothing to watch</Button>}</div>
            </form>}
        </Card>
    );
}

/** One emergency, from "it is over" to a bill, an answer from outside, or nothing to pay. */
export default function AfterCareOne({ page: p, ...frame }: CentreFrame & { page: AfterPage }) {
    const [again, setAgain] = useState<'done' | 'payer' | 'off' | ''>('');
    const [busy, setBusy] = useState(false);
    const look = afterLook[p.state];
    const post = (more: string, data: Record<string, boolean> = {}) => router.post(to(p, more), data, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const finished = p.state === 'billed' || p.state === 'settled' || p.state === 'off';
    const writes = p.can.care && !finished && p.state !== 'asked' && (!p.done || again === 'done');
    const chooses = p.can.bill && (p.state === 'payer' || again === 'payer') && !finished;
    return (
        <CentreShell at="afterCare" title={`Emergency number ${p.number}`} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/after-care')}>After care</Button>{p.patient?.opens && <Button quiet icon={FolderOpen} onClick={() => router.visit(`/centre/patients/${p.patient!.id}`)}>File of the patient</Button>}<Button quiet icon={FileText} onClick={() => router.visit(to(p, '/paper'))}>Paper with the times</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{p.name}{!p.known && p.age && `, about ${p.age}`}</h2><p className="mt-1">{p.patient ? `File ${p.patient.file}, born ${day(p.patient.born)}. ` : ''}Came {at(p.came)}. Left the emergency department {daysAgo(p.days)}.</p><p className="mt-2 text-lg">{look.next}</p></div><Pill area={look.area}>{look.words}</Pill></section>
            {p.died && <p className="mt-4 rounded-2xl bg-[#e8ecff] p-3.5 text-lg"><b>This person has died.</b> Speak with the family first, in person. The program sends no message.</p>}
            {p.state === 'care' && <Card area="store" title="Is the emergency over?" note="Handed over inside the house. Until then nobody asks for money" className="mt-4">{p.can.care ? <Button icon={HeartPulse} className="min-h-16 text-xl max-sm:w-full" disabled={busy} onClick={() => post('/calm')}>Yes, the emergency is over</Button> : <p className="text-lg">A nurse or a doctor writes it here. Please do not ask the patient or the family for money, and not for a medical aid.</p>}</Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[3fr_2fr]">
                <div className="grid min-w-0 gap-4">
                    {p.state === 'bill' && p.can.bill && p.patient && <Card area="centres" title="Make the bill" note={`${afterPayers[p.payer!].title}. What was done is filled in, with your prices`}><Button icon={ReceiptText} className="min-h-16 w-full text-xl" onClick={() => router.visit(`/centre/patients/${p.patient!.id}/bill?after=${p.id}`)}>Make the bill</Button></Card>}
                    {p.bill && <Card area="money" title={`Bill ${p.bill.number}`} note={p.bill.open <= 0 ? 'Nothing is open' : 'There is something open'}><div className="flex flex-wrap gap-2.5">{p.bill.opens && <Button icon={ReceiptText} className="max-sm:w-full" onClick={() => router.visit(`/centre/bills/${p.bill!.id}`)}>Open the bill</Button>}{p.can.bill && !p.told && !p.died && p.bill.due > 0 && <Button quiet icon={Send} className="max-sm:w-full" disabled={busy} onClick={() => post('/tell')}>Tell the patient kindly</Button>}</div><p className="mt-3 text-mute">{p.told ? `The message went out on ${at(p.told)}. It goes out once.` : 'The message has no amount in it. It says that there is no hurry, and that somebody can call.'}</p></Card>}
                    {writes && <Services key={again} p={p} onDone={() => setAgain('')} />}
                    {!writes && <Card area="day" title="What was done" note={p.done ? `${p.done.by}, ${at(p.done.at)}` : 'The care team writes it'}>{p.done ? <><ul className="grid gap-1.5">{p.done.names.map((d) => <li key={d.name} className="flex justify-between gap-3 border-b border-line pb-1.5"><b className="min-w-0 break-words">{d.name}</b><span className="num">{d.many}</span></li>)}</ul>{p.done.names.length === 0 && <p>Nothing that costs money.</p>}<p className="mt-2">{p.done.emergency ? 'The care team wrote: it was an emergency.' : 'The care team wrote: it was no emergency.'}</p>{p.can.care && !finished && p.state !== 'asked' && <Button quiet className={`${small} mt-3`} onClick={() => setAgain('done')}>Change it</Button>}</> : <p>Nobody has written it yet. Ask the care team.</p>}</Card>}
                    {!p.known && !finished && <IntoFile p={p} />}
                    {chooses && <Payer p={p} onDone={() => setAgain('')} />}
                    {p.can.bill && (p.state === 'give' || p.state === 'waits') && !chooses && <Outside key={p.state} p={p} />}
                    {p.payer && !chooses && !p.given && !finished && p.can.bill && p.state !== 'asked' && p.state !== 'care' && <p>Pays: <b>{afterPayers[p.payer].title}</b> <button type="button" className="min-h-11 font-semibold underline" onClick={() => setAgain('payer')}>Change who pays</button></p>}
                </div>
                <div className="grid min-w-0 gap-4">
                    {(p.can.bill || p.watch) && p.state !== 'off' && p.state !== 'settled' && <Watch key={p.watch?.on ?? ''} p={p} />}
                    {p.off ? <Card area="day" title={p.off.said ? 'Nobody is charged' : 'Not to charge?'} note={`${p.off.by}, ${at(p.off.at)}`}><p className="text-lg break-words">{p.off.why}</p>{p.off.said ? <p className="mt-2 text-mute">Agreed: {p.off.said.by}, {at(p.off.said.at)}</p> : p.can.say ? <div className="mt-3 flex flex-wrap gap-2.5"><Button disabled={busy} onClick={() => post('/let-go/answer', { yes: true })}>Yes, do not charge</Button><Button quiet disabled={busy} onClick={() => post('/let-go/answer', { yes: false })}>No, it goes on</Button></div> : <p className="mt-2 rounded-2xl bg-[#e8ecff] p-3.5">{p.off.mine ? 'You asked for it. Somebody else has to say yes.' : 'The owner or the practice manager says yes or no.'}</p>}</Card>
                        : p.can.bill && ['unknown', 'team', 'payer', 'give', 'bill'].includes(p.state) && <Card area="setup" title="Not to charge" note="For example: nobody can pay. A second person has to agree">{again === 'off' ? <WordsForm path={to(p, '/let-go')} label="Why? No illness, please" button="Ask for it" onDone={() => setAgain('')} /> : <Button quiet onClick={() => setAgain('off')}>Ask not to charge</Button>}</Card>}
                    <Card title="Every step" note="Nobody can change it. The newest first">{p.lines.length ? <ol className="grid gap-2">{p.lines.map((l) => <li key={l.id} className="border-b border-line pb-2 last:border-0"><b>{afterKinds[l.kind]}</b>{l.words && <span className="block break-words">{l.words}</span>}<span className="block text-mute">{l.by}, {at(l.at)}</span></li>)}</ol> : <p>Nothing yet.</p>}</Card>
                </div>
            </div>
        </CentreShell>
    );
}
