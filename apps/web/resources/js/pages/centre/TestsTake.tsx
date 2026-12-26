import { labRules, shownSample, type SampleRow, type TakePage } from '@bwm/domain/lab';
import { ways } from '@bwm/domain/lab-results';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Printer, RotateCcw, Sticker, UserCheck } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { keepWords, NothingYet, ScanTube, TubeWords } from '@/kit/lab';
import type { CentreFrame } from '@/kit/page';
import { day } from '@/kit/money';
import { Chips, small, wrong } from '@/kit/special';
import { Button, Card, Field, Pill, Steps } from '@/kit/ui';

/** First the person, then the label. The page never shows the birth date before the patient has said it. */
function Who({ p, waiting }: { p: TakePage; waiting: SampleRow[] }) {
    const form = useForm({ born: '', way: '', name: false as boolean, samples: waiting.map((s) => s.id) });
    const errors = form.errors as Record<string, string | undefined>;
    const toggle = (id: string) => form.setData('samples', form.data.samples.includes(id) ? form.data.samples.filter((s) => s !== id) : [...form.data.samples, id]);
    return (
        <Card area="day" title="Who is this?" note="Ask it openly. Do not say the name first.">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/tests/take/${p.patient.id}`, { preserveScroll: 'errors' }); }}>
                <p className="rounded-2xl bg-k-tint p-4 font-head text-xl font-bold">“What is your full name, and when were you born?”</p>
                <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.name} onChange={(e) => { form.setData('name', e.target.checked); form.clearErrors('name'); }} className="!size-6 !min-h-0 shrink-0" />The patient said: {p.patient.name}</label>{wrong(errors.name)}</div>
                <Field label="Birth date that the patient says" htmlFor="born" error={errors.born}><input id="born" type="date" className="sm:!w-64" value={form.data.born} onChange={(e) => { form.setData('born', e.target.value); form.clearErrors('born'); }} /></Field>
                <Chips label="How do you know who it is?" options={Object.entries(ways) as [string, string][]} value={form.data.way} onPick={(k) => { form.setData('way', k); form.clearErrors('way'); }} error={errors.way} />
                <fieldset><legend className="mb-1.5 font-semibold">What do you take now?</legend><ul className="grid gap-2">{waiting.map((s) => <li key={s.id}><label className="flex min-h-14 items-center gap-3 rounded-2xl border-[1.5px] border-line p-3"><input type="checkbox" checked={form.data.samples.includes(s.id)} onChange={() => toggle(s.id)} className="!size-6 !min-h-0 shrink-0" /><TubeWords s={s} /></label></li>)}</ul>{wrong(errors.samples)}</fieldset>
                <Button type="submit" icon={UserCheck} className="min-h-14 sm:justify-self-start" disabled={form.processing}>Check and make the labels</Button>
            </form>
        </Card>
    );
}

function Tube({ s, code }: { s: SampleRow; code: string }) {
    const [sticker, setSticker] = useState(false);
    return (
        <li className="grid gap-3 rounded-2xl border-[1.5px] border-line p-4">
            <div className="flex flex-wrap items-center justify-between gap-3"><TubeWords s={s} /><span className="font-head text-lg font-bold">{sticker ? '' : shownSample(code)}</span></div>
            <p className="text-mute">{keepWords(s)}</p>
            <ScanTube key={String(sticker)} id={`scan-${s.id}`} path={`/centre/tests/samples/${s.id}/taken`} sticker={sticker} label={sticker ? 'Number on the sticker' : 'Label on the tube'} hint={sticker ? 'scan it. Write name and birth date on the tube too' : 'scan it, or its last 4 signs'} button="It is taken" />
            <div className="flex flex-wrap gap-2.5"><Button quiet icon={sticker ? undefined : Sticker} className={small} onClick={() => setSticker(!sticker)}>{sticker ? 'Our label' : 'Sticker of the laboratory'}</Button>{!sticker && <Button quiet icon={RotateCcw} className={small} aria-label={`New label for ${s.tests.join(', ')}`} onClick={() => router.post(`/centre/tests/samples/${s.id}/label`)}>New label</Button>}</div>
        </li>
    );
}

export default function TestsTake({ page: p, ...frame }: CentreFrame & { page: TakePage }) {
    const open = p.samples.flatMap((s) => { const l = p.open.find((o) => o.id === s.id); return l ? [{ s, code: l.code }] : []; });
    const done = p.samples.filter((s) => s.state === 'taken');
    const waiting = p.samples.filter((s) => s.state !== 'taken' && !open.some((o) => o.s.id === s.id));
    const step = open.length ? 1 : waiting.length ? 0 : 2;
    return (
        <CentreShell at="tests" title="Take samples" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/tests')}>Tests</Button></div>
            <Steps names={['Who', 'Label and take', 'Done']} current={step} />
            <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{p.patient.name}</h2><p className="mt-1 text-lg">File {p.patient.file}{p.born && `, born ${day(p.born)}`}. {step === 2 ? 'Everything is taken.' : `${open.length || waiting.length} ${(open.length || waiting.length) === 1 ? 'tube' : 'tubes'} to take.`}</p></div>
                {open.length > 0 && <Button icon={Printer} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/tests/take/${p.patient.id}/labels`)}>Print the labels</Button>}
                {step === 2 && <Button className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/tests')}>Next patient</Button>}</section>
            {open.length > 0 && <Card area="day" title="Fill, label, read" note={`Stay with the patient. Stick each label on at once. The labels count until ${p.open[0]!.until.slice(11)}`}><ul className="grid items-start gap-3 lg:grid-cols-2">{open.map(({ s, code }) => <Tube key={`${s.id}:${code}`} s={s} code={code} />)}</ul>
                <div className="mt-4"><Button quiet onClick={() => router.post(`/centre/tests/take/${p.patient.id}/back`)}>Not today. Throw these labels away</Button></div></Card>}
            {open.length === 0 && waiting.length > 0 && <Who key={waiting.map((s) => s.id).join()} p={p} waiting={waiting} />}
            {done.length > 0 && <Card area="money" title="Taken" className="mt-4"><ul className="grid gap-2.5">{done.map((s) => <li key={s.id} className="flex flex-wrap items-center justify-between gap-3"><TubeWords s={s} /><Pill area="money" icon={Check}>{shownSample(s.code, s.sticker)}</Pill></li>)}</ul></Card>}
            {p.samples.length === 0 && <NothingYet>Nothing has to be taken.</NothingYet>}
            <p className="mt-4 text-mute">A label counts for {labRules.labelMinutes} minutes and only for you, and you can hold the labels of one patient only. This is how tubes do not get mixed up.</p>
        </CentreShell>
    );
}
