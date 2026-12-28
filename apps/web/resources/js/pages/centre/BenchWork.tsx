import { shownSample, tubes } from '@bwm/domain/lab';
import { different } from '@bwm/domain/lab-machines';
import { nextStep, rangeWords, type Version, type WorkPage } from '@bwm/domain/lab-results';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, ClipboardCheck, PenLine, Phone, RotateCcw } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Cap, when } from '@/kit/lab';
import { Reasons } from '@/kit/says';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Comment, Signed, Values } from '@/kit/results';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Errors = Record<string, string | undefined>;

/** One field for each value. The range of this person stands beside it, so a slip of the finger is seen at once. */
function Fields({ p, data, set, errors }: { p: WorkPage; data: Record<string, string>; set: (key: string, value: string) => void; errors: Errors }) {
    return <>{p.parts.map((x) => x.kind === 'pick'
        ? <Chips key={x.key} label={x.name} options={x.words.map((w) => [w, w])} value={data[x.key] ?? ''} onPick={(w) => set(x.key, w)} error={errors[`values.${x.key}`]} />
        : <Field key={x.key} label={x.name} unit={[x.unit, x.none ? 'no range for this person' : rangeWords(x) && `range ${rangeWords(x)}`].filter(Boolean).join(', ')} htmlFor={`v-${x.key}`} error={errors[`values.${x.key}`]}>
            <input id={`v-${x.key}`} inputMode={x.kind === 'number' ? 'decimal' : undefined} maxLength={x.kind === 'number' ? 12 : 500} autoComplete="off" className={x.kind === 'number' ? 'font-head !text-xl !font-bold sm:!w-52' : ''} value={data[x.key] ?? ''} onChange={(e) => set(x.key, e.target.value)} /></Field>)}</>;
}

/** Where person and machine do not say the same. A slip of the finger is found here. */
function Compare({ p, version }: { p: WorkPage; version: Version }) {
    const from = p.talk?.from[version.id];
    const says = from ? [from.values] : (p.talk?.says ?? []).map((s) => Object.fromEntries(s.rows.filter((x) => x.key).map((x) => [x.key, x.value])));
    if (says.length === 0) return null;
    const off = says.flatMap((v) => different(version.values, v));
    return off.length ? <div role="note" className="mt-3 rounded-2xl bg-[#fff0f2] p-3.5"><p className="font-semibold">The machine sent something else. Look at it before you release.</p><ul className="mt-1 grid gap-1">{off.map((d, i) => <li key={i} className="break-words">{d.name}: here <b>{d.here}</b>, from the machine <b>{d.machine}</b></li>)}</ul></div>
        : <p role="note" className="mt-3 rounded-2xl bg-[#e2f5ec] p-3.5">{from ? `Came from ${from.machine} by itself, ${when(from.at)}. ` : ''}The values are the same as the machine sent.</p>;
}

/** What the machine sent for this test. It fills the fields, and the person still looks at each one. */
function Type({ p, corrects, onBack }: { p: WorkPage; corrects: boolean; onBack?: () => void }) {
    const say = corrects ? undefined : p.talk?.says.find((s) => !s.hard);
    const old = corrects ? p.versions.find((v) => v.counts) : undefined;
    const form = useForm({ seen: p.row.version, values: Object.fromEntries(p.parts.map((x) => [x.key, old?.values.find((v) => v.key === x.key)?.value ?? say?.rows.find((v) => v.key === x.key)?.value ?? ''])) as Record<string, string>, words: '', reason: '', sure: false as boolean, looked: false as boolean, say: say?.id ?? null, ...(p.row.outside ? { number: '', signed: '', day: '' } : {}) } as { seen: number; values: Record<string, string>; words: string; reason: string; sure: boolean; looked: boolean; say: string | null; number?: string; signed?: string; day?: string });
    const errors = form.errors as Errors;
    const set = (key: string, value: string) => { form.setData('values', { ...form.data.values, [key]: value }); form.clearErrors(`values.${key}` as 'values'); };
    return (
        <Card area="day" title={corrects ? 'Correct the result' : p.row.outside ? 'What stands on the paper?' : 'What does the machine show?'} note={p.row.outside ? `Compare name and birth date on the report of ${p.lab} first` : 'Compare name and code on the tube first'}>
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/bench/${p.row.id}/type`, { preserveScroll: 'errors' }); }}>
                {p.row.outside && <div className="grid gap-3 sm:grid-cols-3">{([['number', 'Number of the report', 'text'], ['signed', 'Signed there by', 'text'], ['day', 'Day of the report', 'date']] as const).map(([k, label, type]) => <Field key={k} label={label} htmlFor={`paper-${k}`} error={errors[k]}><input id={`paper-${k}`} type={type} maxLength={type === 'date' ? undefined : 60} autoComplete="off" value={form.data[k] ?? ''} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>)}</div>}
                {say && form.data.say && <div className="grid gap-2 rounded-2xl bg-[#e8ecff] p-3.5"><p><b>{say.machine} sent these values, {when(say.came)}.</b> Compare them with the machine before you confirm.</p><Reasons r={say} /><Button quiet className={`${small} justify-self-start`} onClick={() => { form.setData({ ...form.data, say: null, values: Object.fromEntries(p.parts.map((x) => [x.key, ''])) }); form.clearErrors(); }}>Type it by hand instead</Button></div>}
                <Fields p={p} data={form.data.values} set={set} errors={errors} />
                {say && form.data.say && say.reasons.length > 0 && <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.looked} onChange={(e) => { form.setData('looked', e.target.checked); form.clearErrors('looked'); }} className="!size-6 !min-h-0 shrink-0" />I looked at the machine and the tube</label>{wrong(errors.looked)}</div>}
                {Object.values(errors).some((t) => t?.includes('hardly possible')) && <label className="flex min-h-12 items-center gap-3 rounded-2xl bg-[#fff1cf] px-3.5 font-semibold"><input type="checkbox" checked={form.data.sure} onChange={(e) => form.setData('sure', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />I looked at the {p.row.outside ? 'paper' : 'machine'} again. It is right</label>}
                {(corrects || p.row.state === 'pilot') && <Field label={corrects ? 'Why is it corrected?' : 'Why is it typed again?'} unit={corrects ? 'the doctor reads it' : undefined} htmlFor="reason" error={errors.reason}><input id="reason" maxLength={300} autoComplete="off" value={form.data.reason} onChange={(e) => { form.setData('reason', e.target.value); form.clearErrors('reason'); }} /></Field>}
                <Field label="Words for the doctor" unit="if it helps, for example: a little clotted" htmlFor="words" error={errors.words}><input id="words" maxLength={500} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
                <div className="flex flex-wrap gap-2.5">{onBack && <Button quiet onClick={onBack}>Back</Button>}<Button type="submit" className="min-h-14 flex-1 sm:flex-none" disabled={form.processing}>{p.trial ? 'Write it down to compare' : 'Give it to a second person'}</Button></div>
            </form>
        </Card>
    );
}

function Release({ p }: { p: WorkPage }) {
    const now = p.versions[0]!;
    const [back, setBack] = useState(false);
    const form = useForm({ seen: p.row.version, values: {} as Record<string, string>, compared: false as boolean, comment: '', now: false as boolean });
    const errors = form.errors as Errors;
    if (p.needs && !p.may.sign && !now.values.some((v) => v.flag === 'call')) return <Card area="centres" title="Waits for the pathologist" note="Your laboratory wants the signature of a pathologist for this test"><Values values={now.values} before={p.before} /></Card>;
    return (
        <Card area="money" title={p.blind ? 'Type it a second time' : p.may.sign ? 'Compare, then sign' : 'Compare, then release'} note={p.blind ? 'Nobody else is here who may release. So look at the ' + (p.row.outside ? 'paper' : 'machine') + ' again, not at your notes' : `Typed by ${now.by}, ${when(now.at)}`}>
            {p.needs && !p.may.sign && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>This cannot wait for the pathologist.</b> Release it now and call. The pathologist signs later.</p>}
            {!p.blind && p.look.length > 0 && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>Take a good look:</b> {p.look.join('. ')}.</p>}
            {now.paper && <p className="mb-3 rounded-2xl bg-k-tint p-3.5 break-words"><b>Take the paper in your hand:</b> report {now.paper.number} of {day(now.paper.day)}, signed by {now.paper.signed}, {p.lab}.</p>}
            {!p.blind && <><Values values={now.values} before={p.before} /><Compare p={p} version={now} />{now.words && <p className="mt-3 break-words"><b>Words for the doctor:</b> {now.words}</p>}{now.reason && <p className="mt-1 break-words"><b>Correction:</b> {now.reason}</p>}{p.before && <p className="mt-2 text-mute">Before: {when(p.before.at)}. A big jump can be a mixed-up tube.</p>}</>}
            <form noValidate className="mt-4 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/bench/${p.row.id}/release`, { preserveScroll: 'errors' }); }}>
                {p.blind && <Fields p={p} data={form.data.values} set={(k, v) => { form.setData('values', { ...form.data.values, [k]: v }); form.clearErrors(`values.${k}` as 'values'); }} errors={errors} />}
                {p.may.comment && <Comment id="comment" value={form.data.comment} set={(v) => { form.setData('comment', v); form.clearErrors('comment'); }} phrases={p.phrases} error={errors.comment} />}
                {p.may.sign && !now.values.some((v) => v.flag === 'call') && <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.now} onChange={(e) => form.setData('now', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />This cannot wait. Somebody has to call</label>}
                <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.compared} onChange={(e) => { form.setData('compared', e.target.checked); form.clearErrors('compared'); }} className="!size-6 !min-h-0 shrink-0" />{p.row.outside ? 'Name, birth date and values are the same as on the paper' : 'Name, tube and values are the same as on the machine'}</label>{wrong(errors.compared)}</div>
                <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} className="min-h-14 max-sm:w-full" disabled={form.processing}>{p.may.sign ? 'Sign it' : 'Release it'}</Button>{!back && <Button quiet icon={RotateCcw} className="max-sm:w-full" onClick={() => setBack(true)}>Something is wrong</Button>}</div>
            </form>
            {back && <WordsForm path={`/centre/bench/${p.row.id}/back`} label="What is wrong?" button="Send it back" more={{ seen: p.row.version }} onDone={() => setBack(false)} />}
        </Card>
    );
}

/** Out already, because it could not wait. */
function Later({ p }: { p: WorkPage }) {
    const form = useForm({ seen: p.row.version, words: '' });
    return (
        <Card area="support" title="Your signature is missing" note="It could not wait, so a second person released it"><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/bench/${p.row.id}/later`, { preserveScroll: 'errors' }); }}>
            <Comment id="later" value={form.data.words} set={(v) => { form.setData('words', v); form.clearErrors('words'); }} phrases={p.phrases} error={form.errors.words} /><Button type="submit" icon={PenLine} disabled={form.processing} className="min-h-14 sm:justify-self-start">Sign it</Button></form></Card>
    );
}

function More({ p, onDone }: { p: WorkPage; onDone: () => void }) {
    const form = useForm({ seen: p.row.version, words: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/bench/${p.row.id}/more`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Comment id="more" value={form.data.words} set={(v) => { form.setData('words', v); form.clearErrors('words'); }} phrases={p.phrases} error={form.errors.words} />
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Add the words</Button></div></form>
    );
}

export function Tell({ p }: { p: WorkPage }) {
    const form = useForm({ who: '', how: 'phone' as 'phone' | 'here', reached: true as boolean, read_back: false as boolean });
    const errors = form.errors as Errors;
    const send = (reached: boolean) => { form.transform((d) => ({ ...d, reached, read_back: reached && d.read_back })); form.post(`/centre/bench/${p.row.id}/told`, { preserveScroll: 'errors', onSuccess: (r) => { if (taken(r)) form.reset(); } }); };
    return (
        <section role="alert" className="mb-4 rounded-3xl border-2 border-bad bg-[#fff5f6] p-5">
            <h2 className="flex items-center gap-2 text-2xl"><Phone aria-hidden />Call now</h2><p className="mt-1 text-lg">This cannot wait. Say who the patient is and the value, and let the other person say both back.{p.row.holder && <> <b>{p.row.holder}</b> has it now.</>}</p>
            <ul className="mt-3 flex flex-wrap gap-2.5">{p.doctors.slice(0, 4).map((d) => <li key={d.name + d.phone}><a href={`tel:${d.phone}`} onClick={() => form.setData('who', d.name)} className="inline-flex min-h-12 items-center gap-2 rounded-2xl border-2 border-line bg-white px-4 font-head font-bold"><Phone size={19} aria-hidden />{d.name}</a></li>)}</ul>
            <form noValidate className="mt-4 grid gap-3" onSubmit={(e) => { e.preventDefault(); send(true); }}>
                <Field label="Who did you speak to?" htmlFor="told-who" error={errors.who}><input id="told-who" maxLength={80} autoComplete="off" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors('who'); }} /></Field>
                <Chips label="How?" options={[['phone', 'By phone'], ['here', 'In person']]} value={form.data.how} onPick={(k) => form.setData('how', k)} />
                <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.read_back} onChange={(e) => { form.setData('read_back', e.target.checked); form.clearErrors('read_back'); }} className="!size-6 !min-h-0 shrink-0" />The person said patient and value back to me</label>{wrong(errors.read_back)}</div>
                <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} disabled={form.processing}>Told</Button><Button quiet disabled={form.processing} onClick={() => send(false)}>Not reached</Button></div>
            </form>
        </section>
    );
}

export default function BenchWork({ page: p, ...frame }: CentreFrame & { page: WorkPage }) {
    const r = p.row;
    const [correct, setCorrect] = useState(false);
    const [sure, setSure] = useState(false);
    const [more, setMore] = useState(false);
    const s = nextStep(r);
    const out = p.versions.find((v) => v.counts);
    const typing = p.may.type && r.state === 'todo' && !r.corrects;
    return (
        <CentreShell at={r.outside ? 'tests' : 'bench'} title="One test" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(r.outside ? '/centre/collect' : '/centre/bench')}>{r.outside ? 'Samples from outside' : 'Laboratory'}</Button>{p.may.comment && !r.outside && <Button quiet onClick={() => router.visit('/centre/bench/sign')}>Sign results</Button>}<Button quiet onClick={() => router.visit(`/centre/tests/samples/${r.sampleId}`)}>The tube</Button></div>
            {r.call === 'open' && p.may.tell && <Tell p={p} />}
            <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><Cap tube={r.tube} /><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{r.test}</h2><p className="mt-1 text-lg break-words">{r.patient}, born {day(p.born)}</p><p className="font-semibold">{tubes[r.tube]}, {shownSample(r.code, r.sticker)}</p><div className="mt-3 flex flex-wrap gap-2"><Pill area={s.area}>{r.outside && r.state === 'todo' && !r.corrects ? 'Waits for the paper' : s.words}</Pill>{r.urgent && <Pill area="support">Urgent</Pill>}</div></div></section>
            {r.doubt && <section className="mb-4 rounded-3xl bg-[#fff1cf] p-4"><p className="text-lg"><b>The next check of the machine failed.</b> Test the tube again and correct the result, or write why it is right. The patient sees no value until then.</p>{p.may.sure && (sure ? <WordsForm path={`/centre/bench/${r.id}/sure`} label="Why is it right?" button="It stays" onDone={() => setSure(false)} /> : <Button quiet className="mt-3" onClick={() => setSure(true)}>It is right</Button>)}</section>}
            {p.trial && <p className="mb-4 rounded-3xl bg-[#fff1cf] p-4 text-lg break-words"><b>{p.trial} leads for this test.</b> What you type here is only compared. No doctor and no patient gets it from here.</p>}
            {r.held && <p className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4 text-lg"><span className="min-w-52 flex-1"><b>{p.machine?.name} has no good check now.</b> Nobody can type a result before.</span><Button onClick={() => router.visit('/centre/bench/machines')}>Check the machine</Button></p>}
            {p.methods.map((m) => <p key={m.id} className={`mb-4 flex flex-wrap items-center gap-3 rounded-3xl p-4 ${m.read && !m.over ? 'bg-[#e8ecff]' : 'bg-[#fff1cf]'}`}><span className="min-w-52 flex-1"><b>{m.name}, version {m.number}.</b> {!m.read ? 'You have not read it yet.' : m.over ? 'Its last day has passed. Tell the person who looks after the laboratory.' : 'You have read it.'}</span><Button quiet className={small} onClick={() => router.visit(`/centre/lab-quality/methods/${m.id}`)}>Open the method</Button></p>)}
            <div className="grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {typing && !r.held && (p.parts.length ? <Type p={p} corrects={false} /> : <p className="rounded-3xl bg-[#fff1cf] p-4"><b>Nobody has written down what a result of this test looks like.</b> Your laboratory does it once, under Tests, Laboratories and tests.</p>)}
                    {r.state === 'typed' && (p.may.release ? <Release p={p} /> : <Card area="centres" title="Waits for a second person" note="Whoever typed it cannot release it">{p.versions[0] && p.versions[0].values.length > 0 && <Values values={p.versions[0].values} />}</Card>)}
                    {r.state === 'pilot' && !correct && <Card area="centres" title="Only to compare" note={`Typed by ${p.versions[0]?.by ?? ''}`}>{p.versions[0] && <Values values={p.versions[0].values} />}{p.versions[0]?.values.some((v) => v.flag === 'call') && <p className="mt-3 rounded-2xl border-[1.5px] border-bad bg-[#fff5f6] p-3.5"><b>This cannot wait.</b> Look in {p.trial ?? 'the other system'} now: does it stand there, and has somebody called?</p>}<div className="mt-3 flex flex-wrap gap-2.5"><Button quiet className={small} onClick={() => router.visit('/centre/lab-trial')}>Old and new lab</Button>{p.trial && p.may.type && !r.held && <Button quiet className={small} onClick={() => setCorrect(true)}>Type it again</Button>}</div></Card>}
                    {r.state === 'pilot' && correct && <Type p={p} corrects={false} onBack={() => setCorrect(false)} />}
                    {p.may.later && <Later p={p} />}
                    {out && <Card area="money" title="The result that counts" note={`Version ${out.version}, typed by ${out.by}. Out ${r.out ? when(r.out) : ''}`}><Values values={out.values} /><Compare p={p} version={out} />{out.paper && <p className="mt-3 break-words">From report {out.paper.number} of {day(out.paper.day)}, signed by {out.paper.signed}, {p.lab}</p>}{out.words && <p className="mt-3 break-words">{out.words}</p>}{out.reason && <p className="mt-2 break-words"><b>Corrected because:</b> {out.reason}</p>}<Signed signs={p.signs} /><p className="mt-3 text-mute">{r.seen ? `Read: ${when(r.seen.slice(0, 16))}${r.seen.slice(16)}` : `${r.orderedBy} has not read it yet`}</p>
                        {p.may.type && !correct && r.state !== 'typed' && !r.held && <Button quiet icon={ClipboardCheck} className={`${small} mt-3`} onClick={() => setCorrect(true)}>{r.state === 'todo' ? 'Type the correction' : 'Correct it'}</Button>}
                        {p.may.comment && r.state === 'out' && !p.may.later && (more ? <More p={p} onDone={() => setMore(false)} /> : <Button quiet icon={PenLine} className={`${small} mt-3 ml-2.5`} onClick={() => setMore(true)}>Add words</Button>)}</Card>}
                    {correct && out && <Type p={p} corrects onBack={() => setCorrect(false)} />}
                    {p.versions.length > 1 && <Card title="Every version" note="Nothing is thrown away">{p.versions.filter((v) => v.values.length).map((v) => <details key={v.id} className="border-b border-line py-2 last:border-0"><summary className="min-h-11 cursor-pointer py-2 font-semibold">Version {v.version}, {when(v.at)}, {v.by}{v.counts ? ' (counts)' : ''}</summary><Values values={v.values} />{v.reason && <p className="mt-2 break-words">Why: {v.reason}</p>}</details>)}</Card>}
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card title="About it"><dl className="grid gap-2">{([['Why it was asked', p.reason], ['Asked by', r.orderedBy], ...(p.taken ? [['Taken', when(p.taken)]] : []), [r.outside ? `At ${p.lab}` : 'In the laboratory', when(r.came)], ...(p.machine ? [['Machine', p.machine.name]] : [])] as [string, string][]).map(([k, v]) => <div key={k}><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}</dl></Card>
                    <Card title="What happened" note="Nobody can change these lines">{p.lines.length ? <ul className="grid gap-2">{p.lines.map((l) => <li key={l.id} className="border-b border-line pb-2 break-words last:border-0">{l.words}<span className="block text-mute">{when(l.at)}, {l.by}</span></li>)}</ul> : <p>Nothing yet.</p>}</Card>
                </div>
            </div>
        </CentreShell>
    );
}
