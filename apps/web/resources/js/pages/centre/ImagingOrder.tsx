import { doses, examWords, imageKinds, imageRules, imageWays, repeatReasons, stopsNow, type DoseKey, type ImageQuestion, type ImageRow, type RepeatReason } from '@bwm/domain/imaging';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Download, Hand, ImagePlus, Printer, ShieldCheck, Trash2, UserCheck } from 'lucide-react';
import { useRef, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Doubts, ImageStatePill, when } from '@/kit/imaging';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Field, Pill, Steps } from '@/kit/ui';

type Answer = 'yes' | 'no' | 'unknown';
interface One extends ImageRow {
    reason: string; from: string; prepare: string; machine: { name: string; place: string; dapUnit: string } | null; asks: ImageQuestion[]; accepted: boolean; old: boolean;
    answers: { way: string; words: string; asks: { key: string; ask: string; said: Answer; stops: boolean; todo: string }[] } | null; checked: { by: string; at: string } | null; decision: { go: boolean; words: string; by: string; phone: boolean } | null;
    done: { by: string; at: string; exposures: number | null; repeats: number; why: string; dose: Partial<Record<DoseKey, number>>; words: { held: string; holder: string; note: string } | null } | null;
    problem: string | null; doseFromFile: Partial<Record<DoseKey, number>>; files: { id: string; kind: 'photo' | 'dicom'; shown: boolean; size: number; at: string }[]; lines: { id: number; words: string; by: string; at: string }[];
    may: { plan: boolean; take: boolean; decide: boolean; openFile: boolean };
}
const box = '!size-6 !min-h-0 shrink-0';

/** Step 2: the right person, the right part, and each question read aloud. */
function Ask({ o, onDone }: { o: One; onDone?: () => void }) {
    const form = useForm({ born: '', way: '' as '' | 'said' | 'paper' | 'other', part: false as boolean, answers: {} as Record<string, Answer>, words: '' });
    const errors = form.errors as Record<string, string | undefined>;
    const stops = stopsNow(o.asks, form.data.answers);
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/imaging/orders/${o.id}/check`, { preserveScroll: true, onSuccess: (p) => { const kind = (p.props.message as { title?: string } | null)?.title; if (kind && !kind.startsWith('This is not')) onDone?.(); window.scrollTo(0, 0); } }); }}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Birth date that the patient says" htmlFor="born" error={errors.born}><input id="born" type="date" value={form.data.born} onChange={(e) => { form.setData('born', e.target.value); form.clearErrors('born'); }} /></Field>
                <Chips label="How do you know who it is?" options={Object.entries(imageWays) as ['said' | 'paper' | 'other', string][]} value={form.data.way} onPick={(k) => { form.setData('way', k); form.clearErrors('way'); }} error={errors.way} />
            </div>
            <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.part} onChange={(e) => { form.setData('part', e.target.checked); form.clearErrors('part'); }} className={box} />The patient said which part{o.side ? ' and which side' : ''}. It is: {examWords(o)}</label>{wrong(errors.part)}</div>
            {o.asks.map((q) => { const said = form.data.answers[q.key]; const stop = q.stops && (said === 'yes' || said === 'unknown'); return (
                <div key={q.key} className={`rounded-2xl border-[1.5px] p-3.5 ${stop ? 'border-bad bg-[#fdf1f2]' : 'border-line'}`}>
                    <Chips about={q.ask} label={q.ask} options={[['no', 'No'], ['yes', 'Yes'], ['unknown', 'Does not know']] as [Answer, string][]} value={said ?? ''} onPick={(k) => { form.setData('answers', { ...form.data.answers, [q.key]: k }); form.clearErrors(`answers.${q.key}` as never); }} error={errors[`answers.${q.key}`]} />
                    {said && said !== 'no' && <p className="mt-2.5 flex gap-2.5">{stop && <Hand size={20} aria-hidden className="mt-0.5 shrink-0 text-bad" />}<span>{q.todo}</span></p>}
                </div>); })}
            <Field label="Something to add?" unit="if you like" htmlFor="ask-words" error={errors.words}><input id="ask-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5">{onDone && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" area={stops.length ? 'store' : undefined} icon={stops.length ? Hand : ShieldCheck} className="min-h-14 max-sm:w-full" disabled={form.processing}>{stops.length ? 'Stop, a doctor decides' : 'Nothing speaks against it'}</Button></div>
        </form>
    );
}

function Decide({ o }: { o: One }) {
    const form = useForm({ go: null as boolean | null, words: '', phone: '' });
    const asked = (o.answers?.asks ?? []).filter((a) => a.stops && a.said !== 'no');
    return (
        <Card area="store" title="A doctor decides" className="mt-4">
            <ul className="mb-4 grid gap-3">{asked.map((a) => <li key={a.key} className="flex gap-2.5"><Hand size={20} aria-hidden className="mt-0.5 shrink-0 text-bad" /><span><b>{a.ask}</b> {a.said === 'yes' ? 'Yes.' : 'Does not know.'}<span className="block">{a.todo}</span></span></li>)}</ul>
            {o.answers?.words && <p className="mb-4"><b>Added:</b> {o.answers.words}</p>}
            {(o.may.decide || o.may.take) && <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/imaging/orders/${o.id}/decide`, { preserveScroll: true, onSuccess: () => window.scrollTo(0, 0) }); }}>
                {!o.may.decide && <Field label="Name of the doctor on the phone" htmlFor="phone" error={form.errors.phone}><input id="phone" maxLength={80} autoComplete="off" value={form.data.phone} onChange={(e) => { form.setData('phone', e.target.value); form.clearErrors('phone'); }} /></Field>}
                <Chips label={o.may.decide ? 'What do you decide?' : 'What does the doctor say?'} options={[['yes', 'Make the picture'], ['no', 'Do not make it']]} value={form.data.go === null ? '' : form.data.go ? 'yes' : 'no'} onPick={(k) => { form.setData('go', k === 'yes'); form.clearErrors('go'); }} error={form.errors.go} />
                <Field label="Why?" htmlFor="words" error={form.errors.words}><input id="words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing}>Save the decision</Button>
            </form>}
        </Card>
    );
}

/** Step 3: what the machine shows, in its own unit. */
function Finish({ o, doubts }: { o: One; doubts: string[] }) {
    const kind = imageKinds[o.kind];
    const start = Object.fromEntries(kind.dose.map((d) => [d, o.doseFromFile[d] !== undefined ? String(o.doseFromFile[d]) : ''])) as Record<string, string>;
    const form = useForm({ exposures: '1', repeats: '0', why: '' as RepeatReason | '', dose: start, none: false as boolean, held: 'nobody' as 'nobody' | 'family' | 'staff', holder: '', holderFits: false as boolean, door: false as boolean, note: '', sure: false as boolean });
    const errors = form.errors as Record<string, string | undefined>;
    const send = (sure: boolean) => { form.transform((d) => ({ ...d, sure, exposures: kind.radiation ? d.exposures : null, dose: Object.fromEntries(Object.entries(d.dose).map(([k, v]) => [k, v.replace(',', '.') || null])) })); form.post(`/centre/imaging/orders/${o.id}/done`, { preserveScroll: true, onSuccess: () => window.scrollTo(0, 0) }); };
    const plain = (k: 'exposures' | 'repeats' | 'holder' | 'note', v: string) => { form.setData(k, v); form.clearErrors(k); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); send(false); }}>
            {kind.magnet && <div className="rounded-2xl bg-[#fff1cf] p-3.5"><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.door} onChange={(e) => { form.setData('door', e.target.checked); form.clearErrors('door'); }} className={box} />Asked all of it a second time at the door. Pockets are empty, nothing of metal goes in</label>{wrong(errors.door)}</div>}
            <div className="grid gap-4 sm:grid-cols-2">
                {kind.radiation && <Field label="How many pictures, all of them?" unit="also the ones made again" htmlFor="exposures" error={errors.exposures}><input id="exposures" inputMode="numeric" value={form.data.exposures} onChange={(e) => plain('exposures', e.target.value)} /></Field>}
                <Field label="How many were made again?" htmlFor="repeats" error={errors.repeats}><input id="repeats" inputMode="numeric" value={form.data.repeats} onChange={(e) => plain('repeats', e.target.value)} /></Field>
            </div>
            {Number(form.data.repeats) > 0 && <Chips label="Why again?" options={Object.entries(repeatReasons) as [RepeatReason, string][]} value={form.data.why} onPick={(k) => { form.setData('why', k); form.clearErrors('why'); }} error={errors.why} />}
            {kind.radiation && <fieldset className="rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-semibold">Dose, as it stands on the machine</legend>
                {Object.keys(o.doseFromFile).length > 0 && <p className="mb-3">Read from the file of the machine. Compare it.</p>}
                <div className="grid gap-4 sm:grid-cols-2">{kind.dose.map((d) => <Field key={d} label={doses[d].title} unit={d === 'dap' ? o.machine?.dapUnit : doses[d].unit} htmlFor={`dose-${d}`} error={errors[`dose.${d}`]}><input id={`dose-${d}`} inputMode="decimal" autoComplete="off" value={form.data.dose[d]} onChange={(e) => { form.setData((x) => ({ ...x, none: false, dose: { ...x.dose, [d]: e.target.value } })); form.clearErrors(); }} /></Field>)}</div>
                {o.kind !== 'fluoro' && <label className="mt-2 flex min-h-12 items-center gap-3"><input type="checkbox" checked={form.data.none} onChange={(e) => { form.setData('none', e.target.checked); form.clearErrors(); }} className={box} />This machine shows no dose</label>}
                {wrong(errors.dose)}
            </fieldset>}
            {kind.radiation && <Chips label="Did somebody hold the patient?" options={[['nobody', 'Nobody'], ['family', 'Family'], ['staff', 'Somebody of the team']]} value={form.data.held} onPick={(k) => form.setData('held', k)} error={errors.held} />}
            {kind.radiation && form.data.held !== 'nobody' && <div className="grid gap-3 rounded-2xl bg-k-tint p-3.5"><Field label="Name of who held" htmlFor="holder" error={errors.holder}><input id="holder" maxLength={80} autoComplete="off" value={form.data.holder} onChange={(e) => plain('holder', e.target.value)} /></Field><div><label className="flex min-h-12 items-center gap-3"><input type="checkbox" checked={form.data.holderFits} onChange={(e) => { form.setData('holderFits', e.target.checked); form.clearErrors('holderFits'); }} className={box} />18 or older, not pregnant, and with a lead apron</label>{wrong(errors.holderFits)}</div></div>}
            <Field label="A note for who reads the picture" unit="if you like" htmlFor="note" error={errors.note}><input id="note" maxLength={300} autoComplete="off" value={form.data.note} onChange={(e) => plain('note', e.target.value)} /></Field>
            {doubts.length > 0 && <div role="alert" className="rounded-2xl bg-[#fff1cf] p-4"><Doubts doubts={doubts} /><Button className="mt-3" onClick={() => send(true)} disabled={form.processing}>The number is right</Button></div>}
            <Button type="submit" icon={Check} className="min-h-14 sm:justify-self-start" disabled={form.processing}>The picture is made</Button>
        </form>
    );
}

function Files({ o, doubts }: { o: One; doubts: string[] }) {
    const input = useRef<HTMLInputElement>(null);
    const form = useForm<{ file: File | null; sure: boolean }>({ file: null, sure: false });
    const [away, setAway] = useState<string | null>(null);
    const may = o.may.take && ['ready', 'done'].includes(o.state) && o.files.length < imageRules.mostFiles;
    const send = (file: File, sure: boolean) => { form.setData({ file, sure }); router.post(`/centre/imaging/orders/${o.id}/files`, { file, sure }, { forceFormData: true, preserveScroll: true, preserveState: true, onError: (e) => form.setError(e as never), onSuccess: (p) => { form.clearErrors(); if (taken(p) && input.current) { input.current.value = ''; form.setData('file', null); } } }); };
    return (
        <Card area="control" title="Pictures" note="To show, not to find an illness on. For that a radiologist needs the picture archive and a special screen" className="mt-4">
            {o.files.length > 0 && <ul className="mb-4 grid gap-4 sm:grid-cols-2">{o.files.map((f, i) => <li key={f.id} className="min-w-0 rounded-2xl border-[1.5px] border-line p-3">
                {f.shown ? <a href={`/centre/imaging/orders/${o.id}/files/${f.id}`} target="_blank" rel="noreferrer"><img src={`/centre/imaging/orders/${o.id}/files/${f.id}`} alt={`Picture ${i + 1}: ${examWords(o)}`} loading="lazy" className="max-h-80 w-full rounded-xl bg-black object-contain" /></a> : <p className="rounded-xl bg-k-tint p-4">This file is packed, so it cannot be shown here. It is kept as it came.</p>}
                <div className="mt-2.5 flex flex-wrap items-center gap-2"><span className="min-w-24 flex-1 text-mute">{f.kind === 'dicom' ? 'File of the machine' : 'Photo'}, {when(f.at)}</span>{f.kind === 'dicom' && <a href={`/centre/imaging/orders/${o.id}/files/${f.id}/whole`} className="inline-flex min-h-11 items-center gap-2 rounded-2xl border-[1.5px] border-line px-3.5 font-head font-bold"><Download size={18} aria-hidden />File</a>}{o.may.take && <Button quiet icon={Trash2} className={small} aria-label={`Put picture ${i + 1} away`} onClick={() => setAway(f.id)}>Wrong one</Button>}</div>
                {away === f.id && <WordsForm path={`/centre/imaging/orders/${o.id}/files/${f.id}/hide`} label="Why?" button="Put it away" onDone={() => setAway(null)} />}
            </li>)}</ul>}
            {o.files.length === 0 && <p className="mb-3">No picture here yet.</p>}
            {may && <><input ref={input} id="picture" type="file" accept=".dcm,application/dicom,image/png,image/jpeg,image/webp" className="hidden" aria-label="File of the picture" onChange={(e) => { const f = e.target.files?.[0]; if (f) send(f, false); }} /><Button quiet icon={ImagePlus} disabled={form.processing} onClick={() => input.current?.click()}>Add a picture</Button><p className="mt-2 text-mute">The file of the machine (DICOM) is best: we compare name and birth date, and read the dose. Or a PNG or JPG.</p></>}
            {wrong(form.errors.file)}
            {doubts.length > 0 && form.data.file && <div role="alert" className="mt-3 rounded-2xl bg-[#fff1cf] p-4"><Doubts doubts={doubts} /><Button className="mt-3" onClick={() => send(form.data.file!, true)}>It belongs to this patient</Button></div>}
        </Card>
    );
}

export default function ImagingOrder({ order: o, doubts, ...frame }: CentreFrame & { order: One; doubts: string[] }) {
    const [again, setAgain] = useState(false);
    const [off, setOff] = useState(false);
    const [busy, setBusy] = useState(false);
    const at = { wait: 0, plan: 0, here: 1, stop: 1, ready: 2, done: 3, off: 0 }[o.state];
    const asking = o.may.take && o.accepted && (o.state === 'here' || o.state === 'plan' || o.old || again);
    const forFile = doubts.length > 0 && doubts.some((d) => d.startsWith('The file') || d.startsWith('The order says'));
    return (
        <CentreShell at="imaging" title="Picture" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/imaging${o.at ? `?day=${o.at.slice(0, 10)}` : ''}`)}>Imaging</Button>{o.may.openFile && <Button quiet onClick={() => router.visit(`/centre/imaging/patients/${o.patientId}`)}>All pictures of {o.patient}</Button>}</div>
            {o.state !== 'off' && <Steps names={['Time', 'Questions', 'Picture and dose']} current={at} />}
            <section className="hero rounded-3xl p-5 lg:p-7"><div className="mb-2 flex flex-wrap gap-2"><ImageStatePill r={o} />{o.urgent && <Pill area="support">Urgent</Pill>}</div><h2 className="text-3xl break-words">{o.patient}, {o.age}</h2><p className="mt-1 text-xl font-semibold break-words">{examWords(o)}</p><p className="mt-1 break-words">{o.reason}</p>
                <p className="mt-1 text-mute">Order {o.number}{o.from && `, asked by ${o.from}`}. {o.at ? `${when(o.at)}, ${o.machine?.name}${o.machine?.place ? `, ${o.machine.place}` : ''}` : 'No time yet'}</p>{o.prepare && at < 2 && <p className="mt-2"><b>Before it:</b> {o.prepare}</p>}</section>
            {o.problem && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>Not made.</b> {o.problem}</p>}
            {!o.accepted && at < 3 && o.state !== 'off' && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>Nobody may go in yet.</b> A radiographer or radiologist of your centre has to read the questions first. They stand under Machines and pictures.</p>}
            {o.state === 'plan' && o.may.plan && <Card title="Is the patient here?" className="mt-4"><Button icon={UserCheck} disabled={busy} className="min-h-14 max-sm:w-full" onClick={() => router.post(`/centre/imaging/orders/${o.id}/here`, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Yes, is here</Button></Card>}
            {o.state === 'stop' && !again && <Decide o={o} />}
            {asking && <Card area="support" title="Ask before anybody goes in" note={o.old ? `The last time was more than ${imageRules.checkMinutes / 60} hours ago. Ask again` : 'Read each question aloud. Do not guess an answer'} className="mt-4"><Ask key={o.checked?.at ?? 'first'} o={o} onDone={again ? () => setAgain(false) : undefined} /></Card>}
            {o.state === 'ready' && !o.old && !again && o.may.take && <Card area="money" title="Picture and dose" note={o.checked ? `${o.checked.by} asked the questions, ${when(o.checked.at)}` : undefined} className="mt-4">{o.decision?.go && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-3.5"><b>{o.decision.by} decided to go on{o.decision.phone && ', by phone'}:</b> {o.decision.words}</p>}<Finish key={JSON.stringify(o.doseFromFile)} o={o} doubts={forFile ? [] : doubts} /></Card>}
            {o.done && <Card title="Made" note={`${o.done.by}, ${when(o.done.at)}`} className="mt-4"><dl className="grid gap-x-6 gap-y-2 sm:grid-cols-2">
                {o.done.exposures !== null && <div><dt className="text-mute">Pictures, with the ones made again</dt><dd className="font-head text-lg font-bold">{o.done.exposures}</dd></div>}
                <div><dt className="text-mute">Made again</dt><dd className="font-head text-lg font-bold">{o.done.repeats === 0 ? 'None' : `${o.done.repeats}. ${o.done.why}`}</dd></div>
                {(Object.entries(o.done.dose) as [DoseKey, number][]).map(([k, v]) => <div key={k}><dt className="text-mute">{doses[k].title}</dt><dd className="font-head text-lg font-bold">{v} {k === 'dap' ? 'mGy·cm²' : doses[k].unit}</dd></div>)}
                {o.done.words?.holder && <div><dt className="text-mute">Held by</dt><dd className="font-head text-lg font-bold break-words">{o.done.words.holder}</dd></div>}</dl>
                {o.done.words?.note && <p className="mt-3 break-words"><b>Note:</b> {o.done.words.note}</p>}
                <p className="mt-3 flex gap-2.5"><Printer size={20} aria-hidden className="mt-0.5 shrink-0" />Nobody has read it yet. The page for the radiologist comes later. Until then the report comes as today.</p></Card>}
            {(o.files.length > 0 || ['ready', 'done'].includes(o.state)) && <Files o={o} doubts={forFile ? doubts : []} />}
            <Card title="What happened" note="Nobody can change it" className="mt-4"><ul className="grid gap-2">{o.lines.map((l) => <li key={l.id} className="break-words"><b>{l.words}</b> <span className="text-mute">{l.by}, {when(l.at)}</span></li>)}</ul></Card>
            {!['done', 'off'].includes(o.state) && <div className="mt-4 flex flex-wrap gap-2.5">{['stop', 'ready'].includes(o.state) && !o.old && o.may.take && !again && <Button quiet onClick={() => setAgain(true)}>Ask the questions again</Button>}{!off && <Button quiet onClick={() => setOff(true)}>It is not made</Button>}</div>}
            {off && <WordsForm path={`/centre/imaging/orders/${o.id}/off`} label="Why is it not made?" button="Take it off the list" onDone={() => setOff(false)} />}
        </CentreShell>
    );
}
