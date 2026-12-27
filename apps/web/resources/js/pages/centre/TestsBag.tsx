import { newKey } from '@bwm/domain/bill';
import type { BagWay } from '@bwm/domain/collect';
import { keeps, shownSample, type BagPage } from '@bwm/domain/lab';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Phone, Printer } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Hands, Warm, warmSaid } from '@/kit/collect';
import { AnswerTube, StatePill, TubeWords, when } from '@/kit/lab';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, taken, WordsForm } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Give({ b, way }: { b: BagPage; way: BagWay }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ key: newKey(), step: 'carry' as 'carry' | 'lab', taker: '', degrees: '', no_temp: '' });
    const errors = form.errors as Record<string, string | undefined>;
    if (!open) return <Button quiet className="mt-3" onClick={() => setOpen(true)}>Somebody else has it now</Button>;
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, ...warmSaid(d) }) as never); form.post(`/centre/collect/bags/${b.id}/hand`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setOpen(false); form.setData({ key: newKey(), step: 'carry', taker: '', degrees: '', no_temp: '' }); } } }); }}>
            <Chips label="Where is it?" options={[['carry', 'With the next person'], ['lab', 'At the laboratory']] as ['carry' | 'lab', string][]} value={form.data.step} onPick={(step) => form.setData('step', step)} />
            <Field label="Who has it now?" htmlFor="taker" error={errors.taker}><input id="taker" maxLength={80} autoComplete="off" value={form.data.taker} onChange={(e) => { form.setData('taker', e.target.value); form.clearErrors('taker'); }} /></Field>
            <Warm id="hand-warm" data={form.data} set={(m) => { form.setData((d) => ({ ...d, ...m })); form.clearErrors('degrees'); }} error={errors.degrees} low={way.low} high={way.high} />
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

export default function TestsBag({ bag: b, may, way, ...frame }: CentreFrame & { bag: BagPage; may: boolean; /** Null: not here. */ way: BagWay | null }) {
    const [decide, setDecide] = useState(false);
    const left = b.samples.filter((s) => s.state === 'sent');
    const form = useForm({ counted: '', words: '' });
    const errors = form.errors;
    return (
        <CentreShell at="tests" title="Bag" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/tests')}>Tests</Button></div>
            <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{left.length ? `${left.length} of ${b.samples.length} ${b.samples.length === 1 ? 'tube has' : 'tubes have'} no answer yet` : 'Every tube has an answer'}</h2><p className="mt-1 text-lg break-words">To {b.lab.name} with {b.carrier}, left {when(b.sent)}. {keeps[b.keep]}.</p><p className="mt-2">{b.late ? <Pill area="support">Late. It should be there since {when(b.expected)}</Pill> : left.length > 0 && <Pill area="setup">There before {when(b.expected)}</Pill>}</p></div>
                <Button icon={Printer} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/tests/bags/${b.id}/paper`)}>Paper for the bag</Button></section>
            <div className="grid items-start gap-4 lg:grid-cols-[1.6fr_1fr]">
                <div className="grid min-w-0 gap-4">
                {way?.watch === 'open' && <section role="alert" className="rounded-3xl border-2 border-bad bg-[#fff5f6] p-5"><h2 className="text-2xl">This bag was too warm or too cold</h2><p className="mt-1 text-lg">Ask the laboratory if the tubes are still good. The program does not decide it.</p>{may && (decide ? <WordsForm path={`/centre/collect/bags/${b.id}/decide`} name="words" label="Who did you ask, and what did they say?" button="Write it down" onDone={() => setDecide(false)} /> : <Button className="mt-3" onClick={() => setDecide(true)}>I have asked the laboratory</Button>)}</section>}
                {way?.watch === 'seen' && <p className="rounded-3xl bg-[#fff1cf] p-4 break-words"><b>It was too warm or too cold.</b> {way.words} <span className="block text-mute">{way.by}</span></p>}
                <Card title="In this bag"><ul className="grid gap-3">{b.samples.map((s) => <li key={s.id} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-0"><b className="font-head text-lg break-words">{s.patient}</b><p className="text-mute">Born {day(s.born)}, {shownSample(s.code, s.sticker)}</p></div><StatePill s={s} /></div><TubeWords s={s} />{s.problem && <p className="break-words"><b>{s.problem}</b></p>}{may && s.state === 'sent' && <AnswerTube path={`/centre/tests/samples/${s.id}/answer`} about={s.patient} askWho={!b.lab.own} />}{(s.state === 'refused' || s.state === 'lost') && !s.settled && <Button quiet className="justify-self-start" onClick={() => router.visit(`/centre/tests/samples/${s.id}`)}>Decide what now</Button>}</li>)}</ul></Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    {way && way.hands.length > 0 && <Card area="setup" title="From hand to hand" note="Nobody can change these lines"><Hands rows={way.hands} />{way.hands.at(-1)!.step !== 'lab' && <Give key={way.hands.length} b={b} way={way} />}</Card>}
                    {way?.code && <Card title="For the outside" note="A courier scans it. No name of a patient stands on it"><Button icon={Printer} onClick={() => router.visit(`/centre/collect/bags/${b.id}/label`)}>Label for the outside</Button></Card>}
                    {b.code && <Card area="setup" title="Code for the laboratory" note="It stands on the paper too"><p className="font-head text-2xl font-bold">{shownSample(b.code)}</p><p className="mt-2">They open {typeof window === 'undefined' ? '' : window.location.host}/lab, type it, and say what came. No account.</p></Card>}
                    {b.lab.phone && <Card area="day" title="Missing something?"><a href={`tel:${b.lab.phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"><Phone size={19} aria-hidden />{b.lab.phone}</a></Card>}
                    {may && left.length > 0 && <Card area="money" title="All of them are there"><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/tests/bags/${b.id}/here`, { preserveScroll: true }); }}><Field label="How many tubes?" htmlFor="counted" error={errors.counted}><input id="counted" inputMode="numeric" maxLength={3} value={form.data.counted} onChange={(e) => { form.setData('counted', e.target.value.replace(/\D/g, '')); form.clearErrors('counted'); }} /></Field>{!b.lab.own && <Field label="Who at the laboratory told you?" htmlFor="told" error={errors.words}><input id="told" maxLength={80} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>}<Button type="submit" disabled={form.processing}>All received</Button></form></Card>}
                </div>
            </div>
        </CentreShell>
    );
}
