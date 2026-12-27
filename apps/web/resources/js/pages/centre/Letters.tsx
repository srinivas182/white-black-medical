import { heads, type LetterRow, type LettersPage, type UntoldRow } from '@bwm/domain/plain';
import { router } from '@inertiajs/react';
import { ArrowLeft, BookOpenCheck, Clock, Eye, MessageCircleQuestion, MailQuestion, Phone } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { AnswerForm } from '@/kit/letters';
import type { CentreFrame } from '@/kit/page';
import { headIcons } from '@/kit/plain';
import { small, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const ago = (h: number) => (h < 1 ? 'less than an hour' : h < 48 ? `${h} ${h === 1 ? 'hour' : 'hours'}` : `${Math.floor(h / 24)} days`);

function Row({ r, kind }: { r: LetterRow; kind: 'ask' | 'open' }) {
    const [open, setOpen] = useState(false);
    return (
        <li className={`rounded-2xl border-[1.5px] p-3.5 ${kind === 'ask' && r.late ? 'border-warn bg-[#fffaf0]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><b className="font-head text-lg break-words">{r.patient}</b><p className="text-mute break-words">{r.test}, shown {when(r.shown)} by {r.mine ? 'you' : r.by}</p></div>{kind === 'ask' ? <Pill area={r.late ? 'support' : 'day'} icon={Clock}>Waits {ago(r.hours)}</Pill> : <Pill area={heads[r.head].area} icon={headIcons[r.head]}>{heads[r.head].title}</Pill>}</div>
            {kind === 'ask' ? <p className="my-2.5 rounded-2xl bg-k-tint p-3.5 text-lg break-words whitespace-pre-line">{r.words}</p> : <p className="my-2 font-semibold">Not opened for {ago(r.hours)}</p>}
            {open ? kind === 'ask' ? <AnswerForm id={r.id} onDone={() => setOpen(false)} /> : <WordsForm path={`/centre/tests/letters/${r.id}/called`} name="words" label="What was said?" button="Write it down" onDone={() => setOpen(false)} />
                : <div className="flex flex-wrap gap-2.5"><Button className={small} aria-label={`${kind === 'ask' ? 'Answer' : 'I called'} ${r.patient}`} onClick={() => setOpen(true)}>{kind === 'ask' ? 'Answer' : 'I called'}</Button>{r.phone && <a href={`tel:${r.phone}`} className="inline-flex min-h-11 items-center gap-1.5 font-semibold underline underline-offset-4"><Phone size={18} aria-hidden />{r.phone}</a>}<Button quiet className={small} aria-label={`Open ${r.test} of ${r.patient}`} onClick={() => router.visit(`/centre/tests/results/${r.id}`)}>Open the result</Button></div>}
        </li>
    );
}

function Untold({ r }: { r: UntoldRow }) {
    const [open, setOpen] = useState(false);
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5">
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><b className="font-head text-lg break-words">{r.patient}</b><p className="text-mute break-words">{r.test}, out for {r.days} days, asked by {r.mine ? 'you' : r.by}</p></div>{r.odd && <Pill area="support">Not as usual</Pill>}</div>
            {open ? <WordsForm path={`/centre/tests/letters/${r.id}/told`} name="words" label="How did the patient hear it?" button="Write it down" onDone={() => setOpen(false)} />
                : <div className="mt-2 flex flex-wrap gap-2.5"><Button className={small} aria-label={`Show ${r.test} to ${r.patient}`} onClick={() => router.visit(`/centre/tests/results/${r.id}`)}>Open and show it</Button><Button quiet className={small} aria-label={`${r.patient} knows about ${r.test}`} onClick={() => setOpen(true)}>The patient knows it</Button></div>}
        </li>
    );
}

/** What patients ask about their results, and who has not looked yet. */
export default function Letters({ page: p, ...frame }: CentreFrame & { page: LettersPage }) {
    const n = p.numbers;
    const series = [{ name: 'Opened', values: p.weeks.opened }, { name: 'Not opened', values: p.weeks.shown.map((n, i) => n - p.weeks.opened[i]!) }];
    return (
        <CentreShell at="tests" title="Results and patients" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/tests')}>Tests</Button><Button quiet icon={BookOpenCheck} onClick={() => router.visit('/centre/tests/letters/words')}>Words about tests</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{n.questions ? `${n.questions} ${n.questions === 1 ? 'patient waits' : 'patients wait'} for an answer` : n.unopened ? `${n.unopened} ${n.unopened === 1 ? 'patient has' : 'patients have'} not looked yet`  : n.untold ? `${n.untold} ${n.untold === 1 ? 'result is' : 'results are'} not told yet` : 'Every patient knows'}</h2><p className="mt-1 text-lg">Answer within {p.answerHours} hours. After that every doctor here sees the question.</p></section>
            <Tiles tiles={[{ area: 'store', icon: MessageCircleQuestion, value: String(n.questions), label: 'Questions' }, { area: 'day', icon: MailQuestion, value: String(n.unopened), label: 'Not opened' }, { area: 'money', icon: Eye, value: n.opened === null ? '-' : `${n.opened}%`, label: 'Opened', note: '30 days' }, { area: 'centres', icon: Clock, value: n.answer === null ? '-' : `${n.answer} h`, label: 'Until an answer', note: 'Middle one, 30 days' }]} />
            {p.missing > 0 && <div className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4"><BookOpenCheck aria-hidden className="shrink-0" /><p className="min-w-60 flex-1"><b>{p.missing} {p.missing === 1 ? 'test has' : 'tests have'} no words for patients.</b> Write what the test looks at. A doctor has to read it.</p><Button onClick={() => router.visit('/centre/tests/letters/words')}>Write them</Button></div>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="store" title="Questions" note="Yours first, the longest waiting one on top">{p.questions.length ? <ul className="grid gap-2.5">{p.questions.map((r) => <Row key={r.id} r={r} kind="ask" />)}</ul> : <p>No question waits.</p>}</Card>
                <Card area="day" title="Not opened" note="Call them. Some have a new number, or no data">{p.unopened.length ? <ul className="grid gap-2.5">{p.unopened.map((r) => <Row key={r.id} r={r} kind="open" />)}</ul> : <p>Everybody has looked, or it is still early.</p>}</Card>
                {p.untold.length > 0 && <Card area="support" title="Nobody has told the patient" note={`Out for ${p.tellDays} days or more. What is not as usual stands on top`} className="lg:col-span-2"><ul className="grid gap-2.5 lg:grid-cols-2">{p.untold.map((r) => <Untold key={r.id} r={r} />)}</ul></Card>}
                <ChartCard title="Shown to patients" note="Last 8 weeks" first="Week from" labels={p.weeks.labels} series={series}><ColumnChart label="Shown to patients" labels={p.weeks.labels} series={series} /></ChartCard>
                <Card title="How results looked" note="Last 30 days"><BarList rows={p.heads} /></Card>
            </div>
        </CentreShell>
    );
}
