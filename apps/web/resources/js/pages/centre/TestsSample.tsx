import { shownSample, type LabPlace, type SampleLine, type SampleRow } from '@bwm/domain/lab';
import { router } from '@inertiajs/react';
import { ArrowLeft, Check, Phone, RotateCcw, Syringe } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { AnswerTube, keepWords, StatePill, TubeWords, when } from '@/kit/lab';
import type { CentreFrame } from '@/kit/page';
import { WordsForm } from '@/kit/special';
import { Button, Card } from '@/kit/ui';

interface Page { sample: SampleRow; way: string; lab: LabPlace; reason: string; order: number; newer: string | null; older: string | null; lines: SampleLine[]; may: { answer: boolean; take: boolean; order: boolean } }

/** The way of one tube, as four stops. A stop that is reached has a tick, so nobody depends on the colour. */
function Way({ s }: { s: SampleRow }) {
    const at = { wait: 0, label: 0, taken: 1, sent: 2, here: 3, refused: 2, lost: 2, off: 0 }[s.state];
    return <ol aria-label="Way of the sample" className="grid grid-cols-2 gap-2.5 sm:grid-cols-4">{['Ordered', 'Taken', 'On the way', 'At the laboratory'].map((t, i) => <li key={t} aria-current={i === at ? 'step' : undefined} className={`flex min-h-14 items-center gap-2 rounded-2xl border-2 p-3 font-head font-bold ${i <= at ? 'border-k bg-k-tint' : 'border-line text-mute'}`}>{i <= at && <Check size={20} aria-hidden className="shrink-0" />}{t}</li>)}</ol>;
}

export default function TestsSample({ page: p, ...frame }: CentreFrame & { page: Page }) {
    const s = p.sample;
    const [off, setOff] = useState(false);
    const [message, setMessage] = useState(false);
    const base = `/centre/tests/samples/${s.id}`;
    const waits = s.state === 'wait' || s.state === 'label';
    const unsolved = (s.state === 'refused' || s.state === 'lost') && !s.settled;
    const may: ('here' | 'refused' | 'lost')[] = s.state === 'here' ? ['refused'] : s.state === 'lost' ? ['here'] : ['here', 'refused', 'lost'];
    const answers = p.may.answer && (s.state === 'taken' || s.state === 'sent' || s.state === 'here' || (s.state === 'lost' && !s.settled));
    return (
        <CentreShell at="tests" title="One sample" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/tests')}>Tests</Button>{frame.can.patients && <Button quiet onClick={() => router.visit(`/centre/tests/patients/${s.patientId}`)}>All tests of {s.patient}</Button>}</div>
            <section className="hero mb-4 flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{s.patient}</h2><p className="mt-1 text-lg break-words">{s.code ? `Code ${shownSample(s.code, s.sticker)}. ` : ''}{s.lab}</p><div className="mt-3"><StatePill s={s} /></div></div>
                {waits && p.may.take && <Button icon={Syringe} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/tests/take/${s.patientId}`)}>Take it now</Button>}</section>
            {s.problem && <p className="mb-4 rounded-3xl bg-[#fff1cf] p-4 text-lg break-words"><b>{s.problem}.</b> {unsolved ? 'Somebody has to decide what happens now.' : ''}</p>}
            {s.state !== 'off' && <Way s={s} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">
                    <Card area="setup" title="The tube"><TubeWords s={s} /><dl className="mt-3 grid gap-2">{([['Kept', keepWords(s)], ['Why', p.reason], ['Ordered', `${when(s.ordered)}, ${s.by}, number ${p.order}`], ...(s.taken ? [['Taken', `${when(s.taken)}, ${s.takenBy}`]] : []), ...(p.way ? [['Who it is', p.way]] : [])] as [string, string][]).map(([k, v]) => <div key={k}><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}</dl></Card>
                    {unsolved && p.may.take && <Card area="support" title="What now?"><label className="mb-3 flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={message} onChange={(e) => setMessage(e.target.checked)} className="!size-6 !min-h-0 shrink-0" />Send the patient a message: please call us. It does not say why</label><div className="flex flex-wrap gap-2.5"><Button icon={RotateCcw} onClick={() => router.post(`${base}/again`, { message })}>Take it again</Button>{p.may.order && !off && <Button quiet onClick={() => setOff(true)}>Not needed any more</Button>}</div>{off && <WordsForm path={`${base}/off`} label="Why not?" button="Not needed" onDone={() => setOff(false)} />}</Card>}
                    {answers && <Card area="money" title={p.lab.own ? 'In our laboratory' : 'Did the laboratory call?'} note={p.lab.own ? 'Compare name and birth date with the tube' : 'Normally it answers by itself, with the code on the bag'}>{p.lab.phone && !p.lab.own && <p className="mb-3"><a href={`tel:${p.lab.phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"><Phone size={19} aria-hidden />{p.lab.phone}</a></p>}<AnswerTube path={`${base}/answer`} about={s.tests.join(', ')} askWho={!p.lab.own} may={may} /></Card>}
                    {waits && p.may.order && <Card title="Not needed?">{off ? <WordsForm path={`${base}/off`} label="Why not?" button="Cancel this sample" onDone={() => setOff(false)} /> : <Button quiet onClick={() => setOff(true)}>Cancel this sample</Button>}</Card>}
                    {(p.newer || p.older) && <div className="flex flex-wrap gap-2.5">{p.newer && <Button quiet onClick={() => router.visit(`/centre/tests/samples/${p.newer}`)}>Open the new tube</Button>}{p.older && <Button quiet onClick={() => router.visit(`/centre/tests/samples/${p.older}`)}>Open the first tube</Button>}</div>}
                </div>
                <Card title="What happened" note="Nobody can change these lines"><ul className="grid gap-2">{p.lines.map((l) => <li key={l.id} className="border-b border-line pb-2 break-words last:border-0">{l.words}<span className="block text-mute">{when(l.at)}, {l.by}</span></li>)}</ul></Card>
            </div>
        </CentreShell>
    );
}
