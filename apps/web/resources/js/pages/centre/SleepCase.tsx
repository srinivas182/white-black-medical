import { newKey } from '@bwm/domain/bill';
import { sleepKinds, sleepLook, sleepSteps, sleepTo, wakeWords, type SleepFile, type SleepStep } from '@bwm/domain/sleep';
import { theatreSides } from '@bwm/domain/theatre';
import { router } from '@inertiajs/react';
import { Activity, ArrowLeft, Check, CircleAlert, Pill as Tablet, Printer, StickyNote, Syringe } from 'lucide-react';
import type { ReactNode } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, LineChart } from '@/kit/charts';
import { day } from '@/kit/money';
import { Strips } from '@/kit/monitors';
import type { CentreFrame } from '@/kit/page';
import { CameForm, GivenForm, LeaveForm, LookForm, ScoreForm, SignForm, StepForm, useOne } from '@/kit/sleep';
import { small, WordsForm } from '@/kit/special';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

const clock = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
const By = ({ s, at }: { s: string; at: string }) => <span className="block text-mute">{s}, {clock(at)}</span>;

function Rail({ f }: { f: SleepFile }) {
    const at = sleepSteps.findIndex(([k]) => k === f.phase);
    return <ol className="mt-4 grid grid-cols-6 gap-1 print:hidden" aria-label="Steps">{sleepSteps.map(([k, w], i) => { const done = i < at || f.signed !== null; return <li key={k} aria-current={i === at && !done ? 'step' : undefined} className={`grid justify-items-center gap-1 rounded-2xl px-0.5 py-2 text-center ${i === at && !done ? 'bg-white shadow-sm' : ''}`}><span className={`grid size-9 place-items-center rounded-full font-bold ${done ? 'bg-good text-white' : i === at ? 'bg-ink text-white' : 'bg-white'}`}>{done ? <Check size={20} aria-hidden /> : i + 1}</span><span className="text-sm leading-tight">{w}{done && <span className="sr-only">, done</span>}</span></li>; })}</ol>;
}

/** What is written, in the order in which it happened. */
function Step({ f, s, open, setOpen, close }: { f: SleepFile; s: SleepStep; open: string; setOpen: (k: string) => void; close: () => void }) {
    const may = f.can.watch && !f.signed && !s.undone && (s.kind === 'given' || s.kind === 'note');
    return (
        <li className="border-b border-line pb-2.5 break-words last:border-0">
            <div className={`flex gap-3 ${s.undone ? 'opacity-60' : ''}`}><b className="num shrink-0">{s.at.slice(11)}</b><p className="min-w-0 flex-1"><b>{sleepKinds[s.kind]}</b>{s.words && <span className={s.undone ? 'line-through' : ''}>: {s.words}</span>}<span className="block text-mute">{s.by}{s.written && `, typed in ${s.written.slice(11)}`}</span></p></div>
            {s.undone && <p className="pl-14"><b>Crossed out:</b> {s.undone.why} ({s.undone.by})</p>}
            {may && (open === `undo-${s.id}` ? <WordsForm path={`/centre/sleep/${f.id}/undo`} more={{ line: s.id, key: newKey() }} label="Why is it wrong?" button="Cross it out" onDone={close} /> : <Button quiet className={`${small} mt-1.5 ml-14 print:hidden`} aria-label={`Cross out: ${s.words}`} onClick={() => setOpen(`undo-${s.id}`)}>Cross out</Button>)}
        </li>
    );
}

/** One person, from the look before to leaving recovery. The next thing stands first. */
export default function SleepCase({ file: f, ...frame }: CentreFrame & { file: SleepFile }) {
    const [open, setOpen, close] = useOne();
    const { stale } = useLive('file', f, 20, f.phase !== 'left');
    const word = sleepLook({ ...f, signed: f.signed !== null, unlooked: f.left?.kind === 'without' && !f.seen });
    const path = `/centre/sleep/${f.id}`;
    const begun = f.begin !== null;
    // Only the gaps of the anaesthesia, not of the time before or after it.
    const gaps = f.numbers && f.begin ? f.numbers.gaps.filter((g) => g.till > f.begin!.at && (!f.end || g.from < f.end.at)).reduce((n, g) => n + g.minutes, 0) : 0;
    const big = 'min-h-14 max-sm:w-full';
    const go = (k: string, words: string, quiet = false) => <Button quiet={quiet} className={quiet ? '' : big} onClick={() => setOpen(k)}>{words}</Button>;
    const waits = f.look === 'none' || f.look === 'old' || f.look === 'wait';

    const next: ReactNode = f.off ? null : f.phase === 'look' || (f.phase === 'ready' && open === 'look') ? (
        <Card key="look" area="support" title={f.look === 'old' ? 'Look again: something else is planned' : f.look === 'wait' ? 'Not yet' : 'Look at this person first'}>
            {open === 'look' ? <LookForm f={f} onDone={close} /> : open === 'unseen' ? <WordsForm path={`${path}/unseen`} more={{ key: newKey() }} label="Why can it not wait?" button="Go on" onDone={close} /> : f.can.give ? <div className="flex flex-wrap gap-2.5">{go('look', f.look === 'none' ? 'Begin the look' : 'Look again')}{waits && go('unseen', 'It cannot wait', true)}</div> : <p>The anaesthetist does this.</p>}
        </Card>
    ) : f.phase === 'ready' ? (
        <Card key="begin" area="support" title="Begin">{open === 'begin' ? <StepForm f={f} onDone={close} step="begin" name="how" label="Which kind of anaesthesia?" button="It has begun" /> : f.can.give ? <div className="flex flex-wrap gap-2.5">{go('begin', 'The anaesthesia begins')}{go('look', 'Look again', true)}</div> : <p>The anaesthetist writes when it begins.</p>}</Card>
    ) : f.phase === 'asleep' ? (
        <Card key="asleep" area="support" title="Asleep" note={`${f.begin!.how}, since ${f.begin!.at.slice(11)}`}>{open === 'end' ? <StepForm f={f} onDone={close} step="end" button="It has ended" /> : f.can.give ? go('end', 'The anaesthesia has ended') : <p>The anaesthetist writes when it ends.</p>}</Card>
    ) : f.phase === 'end' ? (
        <Card key="end" area="support" title="Hand over in recovery" note="By voice first, then here">{open === 'came' ? <CameForm f={f} onDone={close} /> : f.can.watch && go('came', 'Hand over')}</Card>
    ) : f.phase === 'recovery' ? (
        <Card key="recovery" area={f.late ? 'store' : 'support'} title="In recovery" note={f.score ? `${f.score.name}. ${wakeWords(f.score)}` : undefined}>
            {f.due && <p className={`mb-3 text-lg ${f.late ? 'font-bold text-bad' : ''}`}>{f.late ? `The score is due since ${f.due.slice(11)}` : `Next score at ${f.due.slice(11)}`}</p>}
            {open === 'score' ? <ScoreForm f={f} onDone={close} /> : open === 'left' ? <LeaveForm f={f} onDone={close} without={false} /> : <>
                {f.stops ? <p className="mb-3 flex items-start gap-2 rounded-2xl bg-[#fff1cf] p-3.5"><CircleAlert aria-hidden className="mt-0.5 shrink-0" /><span><b>Cannot leave yet.</b> {f.stops}</span></p> : <p className="mb-3 rounded-2xl bg-[#def7ea] p-3.5"><b>The score is there.</b> Whether this person leaves, a person decides.</p>}
                {f.can.watch && <div className="flex flex-wrap gap-2.5">{f.score && <Button quiet={!f.stops} className={f.stops ? big : ''} onClick={() => setOpen('score')}>Take the score</Button>}{!f.stops && go('left', 'Leaves recovery')}</div>}</>}
        </Card>
    ) : f.left!.kind === 'without' && !f.seen ? (
        <Card key="seen" area="store" title="Left without the score" note="Another doctor looks at it">{open === 'seen' ? <WordsForm path={`${path}/seen`} name="words" more={{ key: newKey() }} label="What do you think of it?" button="I have looked at it" onDone={close} /> : <><p className="mb-3 break-words"><b>Why:</b> {f.left!.why}</p>{f.can.seen ? go('seen', 'Look at it') : <p>Whoever wrote it cannot do this.</p>}</>}</Card>
    ) : null;

    const sign = f.phase === 'left' && !f.signed && f.can.give && <Card key="sign" area="money" title="The record">{!f.end ? (open === 'end-late' ? null : <p>Nobody wrote when the anaesthesia ended. Add it as a note, and sign on your paper.</p>) : open === 'sign' ? <SignForm f={f} onDone={close} gaps={gaps} /> : <><p className="mb-3">Read it once from the beginning.</p>{go('sign', 'Sign the record')}</>}</Card>;
    const l = f.last;
    return (
        <CentreShell at="theatre" title="Sleep and recovery" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/sleep')}>Everybody</Button><Button quiet onClick={() => router.visit(`/centre/theatre/${f.id}`)}>The operation</Button>{f.numbers && <Button quiet icon={Activity} onClick={() => router.visit(`/centre/theatre/${f.id}/numbers`)}>Monitor and numbers</Button>}<Button quiet icon={Printer} onClick={() => window.print()}>Print</Button></div>
            {stale && <p role="alert" className="mb-3 rounded-2xl border-[3px] border-bad bg-[#fff5f6] p-4 font-bold text-bad">This page is old. Look at your internet, and at the patient.</p>}
            <section data-area={word.area} className="hero rounded-3xl p-5 lg:p-7"><div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{f.name}</h2><p>{f.patient ? `Born ${day(f.patient.birthDate)}, ${f.patient.age} years, file ${f.patient.number}` : `Number ${f.arrival} of the emergency department, no file yet`}</p></div><Pill area={word.area}>{word.words}</Pill></div>
                <p className="mt-3 text-lg break-words"><b>{f.what}</b>, {theatreSides[f.side].toLowerCase()}. {f.surgeon.name} operates{f.at && `, ${clock(f.at)}`}.{f.urgent && ` It cannot wait: ${f.urgent}`}</p>
                <p className="mt-1 break-words">{f.allergies.length ? <><b>Allergies that somebody wrote down:</b> {f.allergies.map((a) => `${a.words} (${a.from}, ${day(a.day)})`).join('; ')}</> : 'Nobody has written an allergy here. That does not mean that there is none. Ask.'}</p><Rail f={f} /></section>
            {f.off && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>It did not happen.</b> {f.off}</p>}
            {begun && !f.end && <p className="mt-4 rounded-2xl border-2 border-ink p-3 text-lg print:hidden"><b>This page has no alarm.</b> Look at the monitor beside the patient.</p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.3fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {next}{sign}
                    {begun && !f.signed && !f.off && f.can.watch && <Card area="centres" title="Write it down" className="print:hidden">{open === 'given' ? <GivenForm f={f} onDone={close} /> : open === 'note' ? <StepForm f={f} onDone={close} step="note" name="words" label="What happened?" button="Write it down" long /> : <div className="flex flex-wrap gap-2.5"><Button quiet icon={Syringe} onClick={() => setOpen('given')}>Something was given</Button><Button quiet icon={StickyNote} onClick={() => setOpen('note')}>Something happened</Button></div>}</Card>}
                    {f.scores.length > 0 && <ChartCard title="The score over time" note={`${f.scores.at(-1)!.need} points are needed`} first="Time" labels={f.scores.map((s) => s.at.slice(11))} series={[{ name: 'Points', values: f.scores.map((s) => s.total) }]}><LineChart label="Recovery score over time" labels={f.scores.map((s) => s.at.slice(11))} series={[{ name: 'Points', values: f.scores.map((s) => s.total) }]} target={{ value: f.scores.at(-1)!.need, name: 'Needed' }} /></ChartCard>}
                    {begun && f.numbers && <><Strips f={f.numbers} />{gaps > 0 && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>{gaps} minutes of the anaesthesia have no numbers.</b> Nothing was filled in.</p>}</>}
                    <Card title="The record" note="In the order in which it happened. Nobody can change a line">{f.steps.length === 0 ? <p>Nothing yet.</p> : <ol className="grid gap-2.5">{f.steps.map((s) => <Step key={s.id} f={f} s={s} open={open} setOpen={setOpen} close={close} />)}</ol>}
                        {f.signed && f.can.give && <div className="mt-3 print:hidden">{open === 'add' ? <WordsForm path={`${path}/add`} name="words" more={{ key: newKey() }} label="What has to be added?" button="Add it" onDone={close} /> : <Button quiet className={small} onClick={() => setOpen('add')}>Add something</Button>}</div>}</Card>
                </div>
                <div className="grid min-w-0 gap-4">
                    {f.medicines && <Card area="centres" title="Medicines" note="As they were written down. The program judges nothing">{(['home', 'here'] as const).map((k) => <div key={k} className="mb-2"><h3 className="flex items-center gap-2 text-lg"><Tablet size={18} aria-hidden />{k === 'home' ? 'At home' : 'In this stay'}</h3>{f.medicines![k].length ? <ul className="list-disc pl-6">{f.medicines![k].map((m, i) => <li key={i} className="break-words">{m}</li>)}</ul> : <p>Nothing written down.</p>}</div>)}</Card>}
                    {l && <Card area="setup" title="The look before" action={<Pill area={f.look === 'go' ? 'money' : 'day'}>{f.look === 'go' ? 'Can go ahead' : f.look === 'unseen' ? 'Could not wait' : f.look === 'old' ? 'For something else' : 'Not yet'}</Pill>}>
                        {l.why && <p className="break-words"><b>Why:</b> {l.why}</p>}{l.plan && <p className="break-words"><b>Plan:</b> {l.plan}</p>}{l.found && <p className="break-words"><b>Found:</b> {l.found}</p>}{l.told && <p className="break-words"><b>Talked about:</b> {l.told}</p>}
                        {l.answers?.filter((a) => a.look).map((a) => <p key={a.words} className="mt-2 rounded-2xl border-2 border-bad bg-[#fff5f6] p-3 break-words"><b>{a.words}</b> {a.answer === 'yes' ? 'Yes' : a.answer === 'no' ? 'No' : 'Nobody knows'}. {a.note}</p>)}
                        {l.answers && l.answers.length > 0 && <details className="mt-2"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">All {l.answers.length} answers</summary><ul className="grid gap-1.5">{l.answers.map((a) => <li key={a.words} className="flex gap-3 border-b border-line pb-1.5"><span className="min-w-0 flex-1 break-words">{a.words}{a.note && <span className="block text-mute">{a.note}</span>}</span><b>{a.answer === 'yes' ? 'Yes' : a.answer === 'no' ? 'No' : 'Not known'}</b></li>)}</ul></details>}
                        <By s={l.staff} at={l.at} /></Card>}
                    {f.came && <Card area="support" title="What recovery was told"><p className="break-words whitespace-pre-line">{f.came.words}</p><p>Taken over by {f.came.taker}</p><By s={f.came.staff} at={f.came.at} /></Card>}
                    {f.left && <Card area={f.left.kind === 'left' ? 'money' : 'store'} title={f.left.kind === 'left' ? 'Left with the score' : 'Left without the score'}><p>{sleepTo[f.left.to]}, taken over by {f.left.taker}</p>{f.left.words && <p className="break-words whitespace-pre-line">{f.left.words}</p>}{f.left.why && <p className="break-words"><b>Why:</b> {f.left.why}. Second person: {f.left.second}</p>}<By s={f.left.staff} at={f.left.at} />{f.seen && <p className="mt-2 break-words"><b>Looked at:</b> {f.seen.words}<By s={f.seen.staff} at={f.seen.at} /></p>}</Card>}
                    {begun && f.phase !== 'left' && !f.off && f.can.watch && <Card title="It cannot wait?" note="Nobody is ever kept here by a page" className="print:hidden">{open === 'without' ? <LeaveForm f={f} onDone={close} without /> : <Button quiet onClick={() => setOpen('without')}>Leaves without the score</Button>}</Card>}
                </div>
            </div>
        </CentreShell>
    );
}
