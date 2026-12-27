import type { WorkPage } from '@bwm/domain/lab-results';
import { letterSays } from '@bwm/domain/lab-results';
import type { PlainSide } from '@bwm/domain/plain';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, CircleAlert, EyeOff, Smartphone } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { HandLines } from '@/kit/follow';
import { PatientSide } from '@/kit/letters';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Signed, Values } from '@/kit/results';
import { wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

/** For whoever asked. The numbers with their range, what happened, and only then the patient. */
export default function TestsResult({ page: p, plain, ...frame }: CentreFrame & { page: WorkPage; /** Null: without plain words. */ plain: PlainSide | null }) {
    const r = p.row;
    const out = p.versions.find((v) => v.counts)!;
    const s = letterSays(r);
    const read = useForm({ seen: r.version, words: '' });
    const show = useForm({ seen: r.version, advice: r.shown === 'old' ? '' : p.advice, told: false as boolean });
    const errors = show.errors as Record<string, string | undefined>;
    const person = r.careful || r.flag === 'call';
    const wait = r.doubt || r.state !== 'out';
    // What cannot wait is confirmed at the top, before anything else.
    const first = r.call === 'open' && !r.seen;
    const readIt = <Card area="day" title="Have you read it?"><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); read.post(`/centre/tests/results/${r.id}/seen`, { preserveScroll: true }); }}><Field label="What happens now?" unit="if you want" htmlFor="next" error={read.errors.words}><input id="next" maxLength={300} autoComplete="off" value={read.data.words} onChange={(e) => read.setData('words', e.target.value)} /></Field><Button type="submit" icon={Check} disabled={read.processing}>I have read it</Button></form></Card>;
    return (
        <CentreShell at="tests" title="Result" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/tests')}>Tests</Button><Button quiet onClick={() => router.visit(`/centre/tests/patients/${r.patientId}`)}>All tests of {r.patient}</Button></div>
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{r.patient}</h2><p className="mt-1 text-lg break-words">{r.test}. Born {day(p.born)}{p.taken && `, taken ${when(p.taken)}`}</p><div className="mt-3"><Pill area={s.area} icon={s.area === 'support' ? CircleAlert : undefined}>{s.words}</Pill></div></section>
            {r.call === 'open' && <p role="alert" className="mb-4 rounded-3xl border-2 border-bad bg-[#fff5f6] p-4 text-lg"><b>The laboratory says that this cannot wait.</b> Act now, then tap “I have read it”.{r.holder && <> It stands with <b>{r.holder}</b> now.</>}</p>}
            {first && <div className="mb-4">{readIt}</div>}
            {r.sign === 'open' && <p className="mb-4 rounded-3xl bg-[#fff1cf] p-4 text-lg"><b>The pathologist has not signed it yet.</b> It could not wait, so a second person released it. You see here when it is signed.</p>}
            {wait && <p className="mb-4 rounded-3xl bg-[#fff1cf] p-4 text-lg"><b>{r.doubt ? 'The machine failed its next check.' : 'The laboratory corrects this result now.'}</b> Do not decide on these numbers alone. Ask the laboratory.</p>}
            <div className="grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    <Card area="money" title="Values" note={`Out ${r.out ? when(r.out) : ''}. The ranges are the ones of ${r.outside ? p.lab : 'your laboratory'}`}><Values values={out.values} before={p.before} />{out.paper && <p className="mt-3 break-words">Typed from report {out.paper.number} of {day(out.paper.day)}, signed by {out.paper.signed}</p>}{out.words && <p className="mt-3 rounded-2xl bg-k-tint p-3.5 break-words"><b>From the laboratory:</b> {out.words}</p>}{out.reason && <p role="note" className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>Corrected.</b> {out.reason}. The number before stands under Every version.</p>}<Signed signs={p.signs} /><p className="mt-3 text-mute">Why it was asked: {p.reason}</p></Card>
                    {plain && <PatientSide id={r.id} version={r.version} plain={plain} advice={p.advice} me={frame.me.name} person={person} values={out.values} shown={r.shown} wait={wait} />}
                    {p.versions.length > 1 && <Card title="Every version">{p.versions.map((v) => <details key={v.id} className="border-b border-line py-2 last:border-0"><summary className="min-h-11 cursor-pointer py-2 font-semibold">Version {v.version}, {when(v.at)}{v.counts ? ' (counts)' : ''}</summary><Values values={v.values} /></details>)}</Card>}
                </div>
                <div className="grid min-w-0 gap-4">
                    {r.seen ? <p className="flex items-center gap-2 rounded-3xl bg-[#e2f5ec] p-4 font-semibold"><Check aria-hidden className="shrink-0" />Read: {when(r.seen.slice(0, 16))}{r.seen.slice(16)}</p>
                        : !first && readIt}
                    {!plain && <Card area="store" title="The patient">
                        {r.shown === 'yes' && <><p className="break-words"><b>The patient sees it</b> in the app, with your words: {p.advice}</p>{p.may.show && <Button quiet icon={EyeOff} className="mt-3" onClick={() => router.post(`/centre/tests/results/${r.id}/hide`, {}, { preserveScroll: true })}>Take it out of the app</Button>}</>}
                        {r.shown === 'old' && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>The patient has seen a result that does not count any more.</b> The app says now that it is looked at again. Call, then show the new one.</p>}
                        {r.shown !== 'yes' && (!p.may.show ? <p>A doctor decides when the patient sees it.</p> : wait ? <p>It can be shown when the laboratory is sure.</p> : (
                            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); show.post(`/centre/tests/results/${r.id}/show`, { preserveScroll: true }); }}>
                                <Field label="What does it mean, and what now?" unit="simple words" htmlFor="advice" error={errors.advice}><textarea id="advice" rows={4} maxLength={600} value={show.data.advice} onChange={(e) => { show.setData('advice', e.target.value); show.clearErrors('advice'); }} /></Field>
                                {person && <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={show.data.told} onChange={(e) => { show.setData('told', e.target.checked); show.clearErrors('told'); }} className="!size-6 !min-h-0 shrink-0" />I have told the patient myself, and the patient wants it in the app</label>{wrong(errors.told)}</div>}
                                <Button type="submit" icon={Smartphone} disabled={show.processing}>Show it to the patient</Button>
                                <p className="text-mute">The patient sees it on the phone, if the file is connected there. We send no message about it.</p>
                            </form>
                        ))}
                    </Card>}
                    {p.hands.length > 0 && <Card title="Who had it" note="While it could not wait"><HandLines hands={p.hands} /></Card>}
                    <Card title="What happened"><ul className="grid gap-2">{p.lines.map((l) => <li key={l.id} className="border-b border-line pb-2 break-words last:border-0">{l.words}<span className="block text-mute">{when(l.at)}, {l.by}</span></li>)}</ul></Card>
                </div>
            </div>
        </CentreShell>
    );
}
