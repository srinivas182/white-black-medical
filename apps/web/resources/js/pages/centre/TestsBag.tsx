import { keeps, shownSample, type BagPage } from '@bwm/domain/lab';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Phone, Printer } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { AnswerTube, StatePill, TubeWords, when } from '@/kit/lab';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Field, Pill } from '@/kit/ui';

export default function TestsBag({ bag: b, may, ...frame }: CentreFrame & { bag: BagPage; may: boolean }) {
    const left = b.samples.filter((s) => s.state === 'sent');
    const form = useForm({ counted: '', words: '' });
    const errors = form.errors;
    return (
        <CentreShell at="tests" title="Bag" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/tests')}>Tests</Button></div>
            <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{left.length ? `${left.length} of ${b.samples.length} ${b.samples.length === 1 ? 'tube has' : 'tubes have'} no answer yet` : 'Every tube has an answer'}</h2><p className="mt-1 text-lg break-words">To {b.lab.name} with {b.carrier}, left {when(b.sent)}. {keeps[b.keep]}.</p><p className="mt-2">{b.late ? <Pill area="support">Late. It should be there since {when(b.expected)}</Pill> : left.length > 0 && <Pill area="setup">There before {when(b.expected)}</Pill>}</p></div>
                <Button icon={Printer} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/tests/bags/${b.id}/paper`)}>Paper for the bag</Button></section>
            <div className="grid items-start gap-4 lg:grid-cols-[1.6fr_1fr]">
                <Card title="In this bag"><ul className="grid gap-3">{b.samples.map((s) => <li key={s.id} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-0"><b className="font-head text-lg break-words">{s.patient}</b><p className="text-mute">Born {day(s.born)}, {shownSample(s.code, s.sticker)}</p></div><StatePill s={s} /></div><TubeWords s={s} />{s.problem && <p className="break-words"><b>{s.problem}</b></p>}{may && s.state === 'sent' && <AnswerTube path={`/centre/tests/samples/${s.id}/answer`} about={s.patient} askWho={!b.lab.own} />}{(s.state === 'refused' || s.state === 'lost') && !s.settled && <Button quiet className="justify-self-start" onClick={() => router.visit(`/centre/tests/samples/${s.id}`)}>Decide what now</Button>}</li>)}</ul></Card>
                <div className="grid min-w-0 gap-4">
                    {b.code && <Card area="setup" title="Code for the laboratory" note="It stands on the paper too"><p className="font-head text-2xl font-bold">{shownSample(b.code)}</p><p className="mt-2">They open {typeof window === 'undefined' ? '' : window.location.host}/lab, type it, and say what came. No account.</p></Card>}
                    {b.lab.phone && <Card area="day" title="Missing something?"><a href={`tel:${b.lab.phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"><Phone size={19} aria-hidden />{b.lab.phone}</a></Card>}
                    {may && left.length > 0 && <Card area="money" title="All of them are there"><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/tests/bags/${b.id}/here`, { preserveScroll: true }); }}><Field label="How many tubes?" htmlFor="counted" error={errors.counted}><input id="counted" inputMode="numeric" maxLength={3} value={form.data.counted} onChange={(e) => { form.setData('counted', e.target.value.replace(/\D/g, '')); form.clearErrors('counted'); }} /></Field>{!b.lab.own && <Field label="Who at the laboratory told you?" htmlFor="told" error={errors.words}><input id="told" maxLength={80} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>}<Button type="submit" disabled={form.processing}>All received</Button></form></Card>}
                </div>
            </div>
        </CentreShell>
    );
}
