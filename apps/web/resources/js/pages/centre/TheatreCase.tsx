import { newKey } from '@bwm/domain/bill';
import { markLook, momentLook, noteFields, saidLook, theatreLook, theatreMoments, theatreSides, theatreStep, type NoteKey, type TheatreFile, type TheatreMoment, type TheatreStep } from '@bwm/domain/theatre';
import { countLook } from '@bwm/domain/theatre-count';
import { router } from '@inertiajs/react';
import { Activity, ArrowLeft, Check, CircleAlert, FolderOpen, House, ListChecks, Moon, OctagonX, PackageCheck, Pencil, Siren, X } from 'lucide-react';
import { Fragment, useState, type ReactNode } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, WordsForm } from '@/kit/special';
import { BackForm, CheckForm, MarkForm, NoteForm, PlanForm, WithoutForm, YesForm } from '@/kit/theatre';
import { Button, Card, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';
import { Signature } from '@/kit/ways';

const clock = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
const kinds = { yes: 'Yes', back: 'No', without: 'Without a yes', mark: 'Marked', unmark: 'Not marked', check: 'Check', on: 'Went on', note: 'Note saved', signed: 'Note signed', added: 'Added', changed: 'Changed' } as const;

/** The order of the day. A person sees at one look where it stands. */
function Rail({ f, now }: { f: TheatreFile; now: TheatreStep }) {
    const steps: [TheatreStep, string, boolean, boolean][] = [['said', 'Yes', f.said === 'yes', f.said === 'back' || f.said === 'old'], ['marked', 'Mark', f.marked === 'done', f.marked === 'old'], ...f.moments.map((m): [TheatreStep, string, boolean, boolean] => [m.key, theatreMoments[m.key].short, m.state === 'done', m.state === 'open' || m.state === 'on']), ['note', 'Note', f.written === 'signed', false]];
    return <ol className="mt-4 grid grid-cols-6 gap-1.5" aria-label="Steps">{steps.map(([k, words, good, bad], i) => <li key={k} aria-current={now === k ? 'step' : undefined} className={`grid justify-items-center gap-1 rounded-2xl p-2 text-center ${now === k ? 'bg-white shadow-sm' : ''}`}><span className={`grid size-9 place-items-center rounded-full font-bold ${good ? 'bg-good text-white' : bad ? 'bg-bad text-white' : now === k ? 'bg-k text-white' : 'border-2 border-ink/30 bg-white'}`}>{good ? <Check size={20} aria-hidden /> : bad ? <CircleAlert size={20} aria-hidden /> : i + 1}</span><span className={`text-sm sm:text-base ${now === k ? 'font-bold' : ''}`}>{words}<span className="sr-only">{good ? ', done' : bad ? ', look at it' : ''}</span></span></li>)}</ol>;
}

function Moment({ f, m, now, open, setOpen }: { f: TheatreFile; m: TheatreMoment; now: boolean; open: string | null; setOpen: (k: string | null) => void }) {
    const s = momentLook(m.state);
    const l = m.last;
    const may = f.open && f.can.check;
    return (
        <Card area={now ? 'support' : 'setup'} title={theatreMoments[m.key].title} action={<Pill area={s.area}>{s.words}</Pill>}>
            {l && <div className="grid gap-2"><p>{l.kind === 'on' ? <><b>It went on:</b> {l.why}</> : <><b>{l.people!.join(', ')}</b></>}<span className="block text-mute">{l.staff}, {clock(l.at)}{l.written && `, typed in ${clock(l.written)}`}</span></p>
                {l.lines?.filter((x) => x.bad).map((x) => <p key={x.words} className="rounded-2xl border-2 border-bad bg-[#fff5f6] p-3 break-words"><b>No:</b> {x.words}<span className="block font-semibold">{x.note}</span></p>)}
                {l.lines && <details><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">All {l.lines.length} lines</summary><ul className="grid gap-1.5">{l.lines.map((x) => <li key={x.words} className="flex gap-3 border-b border-line pb-1.5"><span className="min-w-0 flex-1 break-words">{x.words}</span><b>{x.answer === 'yes' ? 'Yes' : x.answer === 'no' ? 'No' : 'Does not apply'}</b></li>)}</ul></details>}</div>}
            {!l && open !== m.key && <p>{f.form ? `${m.lines.length} ${m.lines.length === 1 ? 'line' : 'lines'} of your hospital, read aloud.` : 'Your hospital has not signed its check yet. Use your paper.'}</p>}
            {may && (open === m.key ? <CheckForm key={m.key} f={f} m={m} onDone={() => setOpen(null)} /> : open === `on-${m.key}` ? <WordsForm path={`/centre/theatre/${f.id}/on/${m.key}`} more={{ key: newKey() }} label="Why does it go on?" button="Write it down" onDone={() => setOpen(null)} />
                : (m.state === 'none' || m.state === 'open') && <div className="mt-3 flex flex-wrap gap-2.5">{f.form && (now || m.state === 'open') && <Button className="min-h-14 max-sm:w-full" aria-label={`${m.state === 'open' ? 'Read it again' : 'Begin the check'}: ${theatreMoments[m.key].title}`} onClick={() => setOpen(m.key)}>{m.state === 'open' ? 'Read it again' : 'Begin the check'}</Button>}<Button quiet className={small} aria-label={`It goes on without this: ${theatreMoments[m.key].title}`} onClick={() => setOpen(`on-${m.key}`)}>It goes on without this</Button></div>)}
        </Card>
    );
}

/** One operation: the yes, the mark, three checks and the note. */
export default function TheatreCase({ file: f, ...frame }: CentreFrame & { file: TheatreFile }) {
    const [open, setOpen] = useState<string | null>(null);
    const { stale } = useLive('file', f, 20);
    const now = theatreStep(f);
    const look = theatreLook(f);
    const [said, mark] = [saidLook(f.said), markLook(f.marked)];
    const close = () => setOpen(null);
    const line = (a: string, b: ReactNode) => (b ? <div className="border-b border-line pb-2 last:border-0"><dt className="text-mute">{a}</dt><dd className="font-semibold break-words whitespace-pre-line">{b}</dd></div> : null);
    const y = f.yes;
    const note = (
                    <Card key="note" area={now === 'note' ? 'support' : 'setup'} title="Note of the operation" action={<Pill area={f.written === 'signed' ? 'money' : 'day'}>{f.written === 'signed' ? 'Signed' : f.written === 'note' ? 'Not signed' : 'Not yet'}</Pill>}>
                        {open === 'note' ? <NoteForm f={f} onDone={close} /> : <>
                            {f.note && <>{f.note.differs && <p className="rounded-2xl border-2 border-bad bg-[#fff5f6] mb-2 p-3"><b>Not the side that was planned:</b> {f.note.differs}</p>}<dl className="grid gap-2">{line('Side that was operated', f.note.side && theatreSides[f.note.side])}{(Object.keys(noteFields) as NoteKey[]).map((k) => <Fragment key={k}>{line(noteFields[k].title, f.note!.fields[k])}</Fragment>)}</dl><p className="mt-2 text-mute">{f.note.kind === 'signed' ? 'Signed by' : 'Saved by'} {f.note.staff}, {clock(f.note.at)}</p></>}
                            {f.added.map((a) => <p key={a.id} className="mt-3 rounded-2xl bg-k-tint p-3 break-words"><b>Added:</b> {a.words}<span className="block text-mute">{a.by}, {clock(a.at)}</span></p>)}
                            {!f.note && <p>Write it before you leave the room. The ward needs it now.</p>}
                            {f.open && f.count && (!['right', 'settled', 'without'].includes(f.count.state) || !f.count.asked) && <p className="mt-2 rounded-2xl bg-[#fff1cf] p-3"><b>Before the signature:</b> {!['right', 'settled', 'without'].includes(f.count.state) ? countLook[f.count.state].words.toLowerCase() : 'say if there is a sample'}. Open "Count and samples".</p>}
                            {f.open && f.can.note && <Button quiet={now !== 'note'} className={`mt-3 ${now === 'note' ? 'min-h-14 max-sm:w-full' : ''}`} onClick={() => setOpen('note')}>{f.note ? 'Go on with the note' : 'Write the note'}</Button>}
                            {f.written === 'signed' && f.can.note && (open === 'added' ? <WordsForm path={`/centre/theatre/${f.id}/added`} name="words" more={{ key: newKey() }} label="What has to be added?" button="Add it" onDone={close} /> : <Button quiet className={`${small} mt-3`} onClick={() => setOpen('added')}>Add something</Button>)}</>}
                    </Card>
    );
    // What comes next stands first. On a phone nobody has to look for it.
    const cards: [TheatreStep, ReactNode][] = [
        ['said', (
                    <Card key="said" area={now === 'said' ? 'support' : 'setup'} title="The yes, after the talk" action={<Pill area={said.area}>{said.words}</Pill>}>
                        {f.home && !f.home.no && f.said !== 'yes' && <p className="mb-3">{f.home.read ? `Read at home in ${f.home.read}. That is no yes.` : 'Not read at home yet.'}{f.home.unseen && ' One answer needs somebody.'}{f.home.asks > 0 && ` ${f.home.asks} ${f.home.asks === 1 ? 'question waits' : 'questions wait'}.`}</p>}
                        {y && <div className={f.said === 'back' || f.said === 'old' ? 'opacity-60' : ''}>{y.kind === 'without' ? <p className="break-words"><b>Nobody can be asked:</b> {y.why}<span className="block">Second person: {y.second}</span></p> : <><p><b className="font-head text-lg">{y.name}</b>{y.relation && `, ${y.relation}`}{y.why && `. The patient cannot say it: ${y.why}`}{y.beside && `, with ${y.beside}`}</p><p>Talked in {y.langTitle}{y.helper && `, ${y.helper} helped with the language`}.</p>{y.way === 'paper' ? <p>Signed on paper: {y.where}</p> : <details><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Words and signature</summary><p className="mb-2 break-words whitespace-pre-line">{y.words}</p><Signature lines={y.lines!} name={y.name!} /></details>}</>}<p className="text-mute">{y.staff}, {clock(y.at)}</p></div>}
                        {!y && open !== 'yes' && <p>A doctor talks first. Then the patient signs.</p>}
                        {f.open && (open === 'yes' ? <YesForm f={f} onDone={close} /> : open === 'back' ? <BackForm f={f} onDone={close} /> : open === 'without' ? <WithoutForm f={f} onDone={close} /> : <div className="mt-3 flex flex-wrap gap-2.5">{f.can.yes && f.said !== 'yes' && <Button quiet={now !== 'said'} className={now === 'said' ? 'min-h-14 max-sm:w-full' : ''} onClick={() => setOpen('yes')}>Write down the yes</Button>}{f.said !== 'back' && <Button quiet className={small} onClick={() => setOpen('back')}>This person says no</Button>}{f.can.yes && (f.said === 'none' || f.said === 'old') && <Button quiet className={small} onClick={() => setOpen('without')}>Nobody can be asked</Button>}</div>)}
                    </Card>
        )],
        ['marked', (
                    <Card key="marked" area={now === 'marked' ? 'support' : 'setup'} title="The mark" action={<Pill area={mark.area}>{mark.words}</Pill>}>
                        {f.mark ? <p className={f.marked === 'old' ? 'opacity-60' : ''}><b>{f.mark.kind === 'mark' ? theatreSides[f.mark.side!] : 'Not marked'}:</b> {f.mark.words}{f.mark.kind === 'mark' && (f.mark.awake ? '. The patient showed the place' : '. The patient was not awake')}<span className="block text-mute">{f.mark.staff}, {clock(f.mark.at)}</span></p> : open !== 'mark' && <p>Whoever operates marks the place while the patient is awake.</p>}
                        {f.open && f.surgeons.some((s) => s.id === f.me) && (open === 'mark' ? <MarkForm f={f} onDone={close} /> : <Button quiet={now !== 'marked'} className={`mt-3 ${now === 'marked' ? 'min-h-14 max-sm:w-full' : small}`} onClick={() => setOpen('mark')}>{f.mark ? 'Write it again' : 'Write down the mark'}</Button>)}
                    </Card>
        )],
        ...f.moments.map((m): [TheatreStep, ReactNode] => [m.key, <Moment key={m.key} f={f} m={m} now={now === m.key} open={open} setOpen={setOpen} />]),
    ];
    const left = [...cards.filter(([k]) => k === now), ...cards.filter(([k]) => k !== now)].map(([, card]) => card);
    return (
        <CentreShell at="theatre" title="Operation" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/theatre')}>Theatre</Button>{f.patient && <Button quiet icon={FolderOpen} onClick={() => router.visit(`/centre/patients/${f.patient!.id}`)}>File of the patient</Button>}{f.sleep && <Button quiet icon={Moon} onClick={() => router.visit(`/centre/sleep/${f.id}`)}>Sleep and recovery</Button>}{f.things !== null && <Button quiet icon={PackageCheck} onClick={() => router.visit(`/centre/theatre/${f.id}/used`)}>What was used{f.things.length > 0 && ` (${f.things.length} stay)`}</Button>}{f.count && <Button quiet={f.count.state !== 'wrong'} icon={ListChecks} onClick={() => router.visit(`/centre/theatre/${f.id}/count`)}>{`Count and samples${f.count.samples ? ` (${f.count.samples})` : ''}`}</Button>}{f.numbers && <Button quiet icon={Activity} onClick={() => router.visit(`/centre/theatre/${f.id}/numbers`)}>Numbers</Button>}{f.home && <Button quiet icon={House} onClick={() => router.visit(`/centre/operations/${f.home!.id}`)}>Answers from home</Button>}</div>
            {stale && <p role="alert" className="mb-3 font-semibold text-bad">Nothing new comes in. Look at your internet.</p>}
            <section data-area={look.area} className="hero rounded-3xl p-5 lg:p-7"><div className="flex flex-wrap items-start justify-between gap-3"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{f.name}</h2><p>{f.patient ? `Born ${day(f.patient.birthDate)}, ${f.patient.age} years, file ${f.patient.number}` : `Number ${f.arrival} of the emergency department, no file yet`}</p></div><div className="flex flex-wrap gap-2">{f.urgent && <Pill area="store" icon={Siren}>Emergency</Pill>}<Pill area={look.area}>{look.words}</Pill></div></div>
                <div className="mt-4 flex flex-wrap items-center gap-x-6 gap-y-3 rounded-2xl bg-white p-4"><p className="min-w-48 flex-1 font-head text-2xl font-bold break-words">{f.what}</p><p className="rounded-2xl border-[3px] border-ink px-5 py-2 font-head text-2xl font-extrabold">{theatreSides[f.side]}</p></div>
                <p className="mt-3">{f.at ? `Begins ${clock(f.at)}` : `${day(f.day)}, no time yet`}. {f.surgeon.name} operates.{f.urgent && ` It cannot wait: ${f.urgent}`}</p>
                <p className="mt-1 break-words">{f.allergies.length ? <><b>Allergies that somebody wrote down:</b> {f.allergies.map((a) => `${a.words} (${a.from}, ${day(a.day)})`).join('; ')}</> : 'Nobody has written an allergy here. That does not mean that there is none.'}</p>
                <Rail f={f} now={now} />
                {f.open && f.can.keep && (open === 'plan' ? <PlanForm f={f} onDone={close} /> : open === 'off' ? <WordsForm path={`/centre/theatre/${f.id}/off`} name="words" label="Why does it not happen?" button="Take it off the list" onDone={close} /> : <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet icon={Pencil} onClick={() => setOpen('plan')}>Change the plan</Button>{f.checks[1] === 'none' && f.checks[2] === 'none' && <Button quiet icon={X} onClick={() => setOpen('off')}>It does not happen</Button>}</div>)}</section>
            {f.off && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>It did not happen.</b> {f.off}</p>}
            {f.said === 'back' && <div role="alert" className="mt-4 rounded-2xl border-[3px] border-bad bg-[#fff5f6] p-4 text-lg"><p className="font-head text-2xl font-bold text-bad">Stop. This person says no.</p><p className="break-words">{f.back ? `${f.back.by}, ${clock(f.back.at)}. ${f.back.words}` : `Said at home. ${f.home?.words ?? ''}`}</p></div>}
            {f.count?.state === 'wrong' && <div role="alert" className="mt-4 rounded-2xl border-[3px] border-bad bg-[#fff5f6] p-4 text-lg"><p className="flex items-center gap-2 font-head text-2xl font-bold text-bad"><OctagonX size={28} aria-hidden />Stop. The count is wrong.</p><p className="break-words">{f.count.words}. Say it aloud to the surgeon now.</p></div>}
            {f.said === 'old' && <p role="alert" className="mt-4 rounded-2xl border-2 border-bad bg-[#fff5f6] p-4"><b>The yes was for something else:</b> {y?.what}, {y?.side && theatreSides[y.side]}. Talk with the patient again.</p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">{(now === 'note' || now === 'end') && note}{left}</div>
                <div className="grid min-w-0 gap-4">
                    {now !== 'note' && now !== 'end' && note}
                    <Card title="Every step" note="Nobody can change these lines">{f.steps.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-2">{f.steps.map((s) => <li key={s.id} className="border-b border-line pb-2 break-words last:border-0"><b>{kinds[s.kind]}{s.moment && `, ${theatreMoments[s.moment].title.toLowerCase()}`}</b>{s.words && `: ${s.words}`}<span className="block text-mute">{s.by}, {clock(s.at)}</span></li>)}</ul>}</Card>
                </div>
            </div>
        </CentreShell>
    );
}
