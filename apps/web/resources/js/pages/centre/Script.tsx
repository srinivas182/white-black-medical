import { signedWords, stops, type ScriptFile, type StopKey } from '@bwm/domain/script';
import { router } from '@inertiajs/react';
import { ArrowLeft, Ban, CircleCheck, MessageCircleQuestion, Printer, Signature, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { ask } from '@/kit/ask';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { ScriptPaper } from '@/kit/ScriptPaper';
import { Answer, StatePill } from '@/kit/scripts';
import { Button, Card, Choice, Notice, Pill, type Message } from '@/kit/ui';

const when = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;

export default function Script({ file: f, patientId, picture, mayWrite, ...frame }: CentreFrame & { file: ScriptFile; patientId: string; picture: string; mayWrite: boolean }) {
    const fresh = f.state === 'open' && new URLSearchParams(location.search).has('new');
    const [stopping, setStopping] = useState(false);
    const [why, setWhy] = useState<StopKey | ''>('');
    const [message, setMessage] = useState<Message | null>(null);
    const alive = f.state === 'open' || f.state === 'part';
    const stop = async () => { const got = await ask<{ message: Message }>('POST', `/centre/scripts/${f.id}/stop`, { because: why }); setMessage(got.ok ? got.data.message : got.message); if (got.ok) { setStopping(false); router.reload({ only: ['file'] }); } };
    const head = f.signed === 'paper' && fresh ? ['Print it and sign with your pen', 'Without your signature it does not count.'] : f.signed !== 'paper' && fresh ? ['Signed. The patient has the code', f.signed === 'practice' ? 'For practice only. No pharmacy may use it.' : 'It works at any pharmacy, also for the repeats.']
        : ({ open: ['Not collected yet', `The first time must be before ${day(f.present)}.`], part: ['Partly collected', 'The patient can go to any pharmacy for the rest.'], given: ['All of it is given', 'Nothing is left.'], stopped: ['Stopped', `${f.stopped?.why}. ${f.stopped ? when(f.stopped.at) : ''}`], ended: ['Too old', 'No pharmacy may use it any more.'] } as const)[f.state];
    return (
        <CentreShell at="scripts" title={`Prescription ${f.number}`} frame={frame}>
            <div className="mb-4 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/scripts')}>Prescriptions</Button></div>
            <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7 print:hidden">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{head[0]}</h2><p className="mt-1 text-lg break-words">{head[1]}</p></div>
                <Button icon={Printer} className="min-h-14 max-sm:w-full" onClick={() => window.print()}>{f.signed === 'paper' ? 'Print' : 'Print a copy'}</Button>
                {alive && mayWrite && <Button quiet icon={Ban} className="min-h-14 max-sm:w-full" onClick={() => setStopping(true)}>Stop it</Button>}
            </section>
            <div className="print:hidden"><Notice message={message} /></div>
            {stopping && <Card area="store" title="Why do you stop it?" note="No pharmacy can give the rest. This cannot be undone." className="mb-4 print:hidden"><div className="grid gap-2.5 sm:grid-cols-2">{(Object.keys(stops) as StopKey[]).map((k) => <Choice key={k} on={why === k} title={stops[k]} onPick={() => setWhy(k)} />)}</div><div className="mt-4 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={Ban} disabled={!why} onClick={() => void stop()}>Yes, stop it</Button><Button quiet onClick={() => setStopping(false)}>Keep it</Button></div></Card>}
            <div className="grid items-start gap-4 xl:grid-cols-[1.5fr_1fr]">
                <ScriptPaper file={f} picture={picture} site={location.host} />
                <div className="grid min-w-0 gap-4 print:hidden">
                    {f.questions.length > 0 && <Card area="day" title="Questions of the pharmacy"><ul className="grid gap-4">{f.questions.map((q) => <li key={q.id}><Answer q={q} mayWrite={mayWrite} onDone={(m) => { setMessage(m); router.reload({ only: ['file', 'asks'] }); }} /></li>)}</ul></Card>}
                    <Card area="money" title="What is given" action={<StatePill state={f.state} />}>
                        <ul className="grid gap-4">{f.items.map((i, n) => (
                            <li key={n}><p className="font-semibold break-words">{i.name} {i.strength}</p>
                                <div role="img" aria-label={`${i.quantity * i.times - i.left} of ${i.quantity * i.times} ${i.unit} given`} className="my-1.5 h-3 overflow-hidden rounded-full bg-line"><div className="h-full rounded-full bg-k" style={{ width: `${100 - (100 * i.left) / (i.quantity * i.times)}%` }} /></div>
                                <p>{i.left} of {i.quantity * i.times} {i.unit} left</p>
                                {i.given.map((g) => <p key={g.id} className="mt-1 text-mute break-words">{when(g.at)}: {g.amount}, {g.pharmacy}, {g.pharmacist} ({g.registration}){g.note && `. ${g.note}`}</p>)}</li>
                        ))}</ul>
                        <p className="mt-3 text-mute">In the words of the pharmacy. We do not check its number.</p>
                    </Card>
                    <Card area="centres" title="Signature">
                        <p className="flex flex-wrap gap-2"><Pill area={f.signed === 'service' ? 'money' : 'day'} icon={Signature}>{signedWords[f.signed]}</Pill></p>
                        {f.seal ? <p className="mt-3 flex items-start gap-3">{f.seal.fits ? <CircleCheck aria-hidden className="mt-0.5 shrink-0 text-good" /> : <TriangleAlert aria-hidden className="mt-0.5 shrink-0 text-bad" />}<span>{f.seal.fits ? 'We checked it just now: not one letter was changed.' : 'The signature does not fit any more. Do not use it.'} Certificate of {f.seal.issuer}, accreditation {f.seal.accreditation}.</span></p>
                            : <p className="mt-3">We cannot see if the paper was signed. The pharmacist looks at that.</p>}
                    </Card>
                    <Button quiet icon={MessageCircleQuestion} onClick={() => router.visit(`/centre/patients/${patientId}/story`)}>Story of the patient</Button>
                </div>
            </div>
        </CentreShell>
    );
}
