import { answerArea, answers, parcelArea, parcels, repeatHead, type AskRow, type ParcelRow, type RepeatBoard } from '@bwm/domain/repeat';
import { router } from '@inertiajs/react';
import { CalendarCheck, CircleX, Clock, HandHelping, Hourglass, PackageCheck, Phone, ScrollText, Timer } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { when } from '@/kit/lab';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const percent = (n: number | null) => (n === null ? 'None' : `${n}%`);
const call = (phone: string) => phone && <a href={`tel:${phone.replace(/\s/g, '')}`} className="inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"><Phone size={18} aria-hidden />{phone}</a>;

function Ask({ a, may }: { a: AskRow; may: RepeatBoard['may'] }) {
    const [open, setOpen] = useState<'' | 'no' | 'come'>('');
    return (
        <li aria-label={`Question of ${a.patient}`} className={`rounded-2xl border-[1.5px] p-3.5 ${a.late ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
            <p className="flex flex-wrap items-center gap-2"><b className="font-head text-lg break-words">{a.patient}</b><Pill area={answerArea(a)} icon={Clock}>{a.late ? `Late since ${when(a.until)}` : `Answer until ${when(a.until)}`}</Pill></p>
            <p className="mt-1 text-lg break-words">{a.names.join(', ')}</p>
            <p className={`mt-1 break-words ${a.words ? 'rounded-xl bg-[#fff1cf] p-2.5' : 'text-mute'}`}>{a.words ? <><b>Something has changed:</b> “{a.words}”</> : 'Nothing has changed, says the patient.'}</p>
            <button type="button" onClick={() => router.visit(`/centre/scripts/${a.script}`)} className="min-h-11 text-left underline underline-offset-4">Prescription {a.number} of {day(a.day)}</button>
            {open ? <WordsForm key={open} path={`/centre/repeats/${a.id}`} name="words" more={{ to: open }} label={open === 'no' ? 'Why not? The patient reads this' : 'Why, and when? The patient reads this'} button={open === 'no' ? 'Say no' : 'Ask to come first'} onDone={() => setOpen('')} />
                : <div className="mt-2 flex flex-wrap gap-2">{may.write && <Button icon={ScrollText} className={small} aria-label={`Write a new prescription for ${a.patient}`} onClick={() => router.visit(`/centre/patients/${a.patientId}/scripts/new?ask=${a.id}`)}>Yes, write it</Button>}{may.come && <Button quiet icon={CalendarCheck} className={small} aria-label={`${a.patient} should come first`} onClick={() => setOpen('come')}>Come first</Button>}{may.write && <Button quiet icon={CircleX} className={small} aria-label={`No to ${a.patient}`} onClick={() => setOpen('no')}>No</Button>}</div>}
        </li>
    );
}

export default function Repeats({ board: b, ...frame }: CentreFrame & { board: RepeatBoard }) {
    const [only, setOnly] = useState<'open' | 'all'>('open');
    const head = repeatHead(b);
    const n = b.numbers;
    const rows = b.parcels.filter((p) => only === 'all' || p.state === 'ready' || p.state === 'sent' || p.state === 'miss');
    const series = [{ name: `Within ${b.answerDays} working days`, values: b.months.a }, { name: 'Later, or not yet', values: b.months.b }];
    return (
        <CentreShell at="repeats" title="Repeats" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.note}</p></section>
            <Tiles tiles={[{ area: 'day', icon: Hourglass, value: String(n.open), label: 'Wait for an answer' }, { area: 'centres', icon: Timer, value: percent(n.answered), label: 'Answered in time', note: 'Last 30 days' }, { area: 'control', icon: PackageCheck, value: percent(n.ready), label: 'Ready in time', note: 'Before the day it was due' }, { area: 'money', icon: HandHelping, value: `${n.handed} of ${n.parcels}`, label: 'Handed over', note: 'Last 30 days' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="day" title="Patients ask" note="The longest first">{b.asks.length ? <ul className="grid gap-3">{b.asks.map((a) => <Ask key={a.id} a={a} may={b.may} />)}</ul> : <p>Nobody waits for an answer.</p>}</Card>
                <div className="grid min-w-0 gap-4">
                    <Card area="support" title="The next one is not collected" note="The day that the doctor wrote is over">{b.empty.length ? <ul className="grid gap-2.5">{b.empty.slice(0, 20).map((e) => <li key={e.script} className="border-b border-line pb-2 last:border-0"><button type="button" onClick={() => router.visit(`/centre/scripts/${e.script}`)} className="min-h-11 text-left font-bold break-words underline underline-offset-4">{e.patient}</button><p>{e.days === 1 ? 'One day' : `${e.days} days`} over. It was due on {day(e.due)}</p>{call(e.phone)}</li>)}</ul> : <p>Everybody has the next one, or the doctor wrote no days.</p>}</Card>
                    {b.answered.length > 0 && <Card title="Answered" note="The newest 5"><ul className="grid gap-2.5">{b.answered.map((a) => <li key={a.id} className="border-b border-line pb-2 last:border-0"><p className="flex flex-wrap items-center gap-2"><b className="break-words">{a.patient}</b><Pill area={answerArea(a)}>{answers[a.state]}</Pill></p><p className="text-mute break-words">{a.names.join(', ')}. {a.by}{a.answer && `: “${a.answer}”`}</p></li>)}</ul></Card>}
                </div>
            </div>
            <Card area="centres" title="Where the medicine is" note="In the words of the pharmacy. The code of the patient stands nowhere here" className="mt-4">
                <Chips label="Show" options={[['open', 'Still open'], ['all', 'All of the last 30 days']]} value={only} onPick={setOnly} />
                <div className="mt-4"><List rows={rows} id={(p) => p.id} caption="Parcels" empty={b.parcels.length ? 'Nothing is open.' : 'No pharmacy has made anything ready yet.'} columns={[
                    { title: 'Patient', cell: (p: ParcelRow) => <span><b className="font-head text-lg break-words">{p.patient}</b><button type="button" onClick={() => router.visit(`/centre/scripts/${p.script}`)} className="block min-h-11 text-left underline underline-offset-4">Prescription {p.number}</button></span> },
                    { title: 'Pharmacy', cell: (p) => <span className="grid break-words">{p.pharmacy}{call(p.phone)}</span> },
                    { title: 'Now', cell: (p) => <span className="grid justify-items-start gap-1"><Pill area={parcelArea(p)}>{parcels[p.state]}</Pill><span className="text-mute break-words">Since {when(p.since)}{p.bringer && `, with ${p.bringer}`}{p.end && `. ${p.end}`}{p.noCode && `. Without the code: ${p.noCode}`}</span>{p.late && <b className="text-bad">Longer than usual</b>}</span> },
                ]} /></div>
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Questions answered" note="By month" first="Month" labels={b.months.labels} series={series}><LineChart label="Questions answered" labels={b.months.labels} series={series} /></ChartCard>
                <Card title="How it ended" note="Everything made ready in the last 30 days">{b.ends.length ? <BarList rows={b.ends} /> : <p>It starts when a pharmacy makes something ready.</p>}</Card>
            </div>
        </CentreShell>
    );
}
