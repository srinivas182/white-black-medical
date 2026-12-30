import { pointsShown, reviewKinds, type Danger, type ReviewerPage } from '@bwm/domain/safety-review';
import { Head, router, useForm } from '@inertiajs/react';
import { BadgeCheck, CircleAlert, FlaskConical, KeyRound, ListChecks, LogOut, Plus, ShieldCheck, Wrench } from 'lucide-react';
import { useState } from 'react';
import { MiniFlower } from '@/kit/Flower';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { Dangers, Few, Judge, Point, PointForm, Tick } from '@/kit/review';
import { taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Notice } from '@/kit/ui';

const Top = ({ out }: { out?: boolean }) => <header className="mb-4 flex flex-wrap items-center justify-between gap-3"><div className="flex items-center gap-3"><MiniFlower /><div><p className="font-head text-xl font-bold">Black and White Medicals</p><p className="text-mute">Safety review from outside</p></div></div>{out && <Button quiet icon={LogOut} onClick={() => router.post('/reviewer/close')}>Close</Button>}</header>;

function Door() {
    const form = useForm({ code: '' });
    return (
        <main data-area="control" className="mx-auto min-h-dvh w-full max-w-xl px-4 py-6 sm:px-8"><Head title="Safety review" /><Top /><Notice message={useMessage()} />
            <section className="hero rounded-3xl p-6 sm:p-8"><h1 className="text-4xl">Thank you for looking</h1><p className="mt-2 text-lg">First open the link that you got. Then type the code that we told you.</p>
                <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/reviewer/open'); }}>
                    <Field label="Code" htmlFor="code" error={form.errors.code}><input id="code" autoComplete="off" autoCapitalize="characters" spellCheck={false} maxLength={14} placeholder="K7M2P-4XQ9R" className="font-head !text-2xl !font-bold tracking-wider uppercase" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field>
                    <Button type="submit" icon={KeyRound} className="min-h-14 text-xl" disabled={form.processing}>Open it</Button></form></section>
            <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>Nothing about a patient or a centre is here.</span></p></main>
    );
}

/** Before anything else: this person is from outside. */
function Free({ p }: { p: ReviewerPage }) {
    const form = useForm({ free: false as boolean });
    return (
        <Card area="control" title="First one question" note="Your answer is written down with your name">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/reviewer/free'); }}><p><b>What you look at:</b> {p.scope}</p>
                <Tick on={form.data.free} onChange={(v) => { form.setData('free', v); form.clearErrors(); }} error={form.errors.free}>I do not work for Black and White Medicals, I have not built this program, and nobody told me what to find</Tick>
                <p className="text-mute">Is that not true? Then please close the page, and tell the person who sent it.</p><Button type="submit" className="min-h-14 sm:justify-self-start" disabled={form.processing}>Begin</Button></form></Card>
    );
}

function Finish({ onDone }: { onDone: () => void }) {
    const form = useForm({ words: '', sure: false as boolean });
    return (
        <Card area="money" title="I am finished" note="Nobody can change your words" className="mt-4"><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/reviewer/finish', { onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Field label="What have you looked at, what not, and what do you think?" htmlFor="f-words" error={form.errors.words}><textarea id="f-words" rows={5} maxLength={2000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <Tick on={form.data.sure} onChange={(v) => { form.setData('sure', v); form.clearErrors('sure'); }} error={form.errors.sure}>I have finished. This does not mean that everything is safe</Tick>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={BadgeCheck} disabled={form.processing}>Finish the review</Button></div></form></Card>
    );
}

function Open({ p }: { p: ReviewerPage }) {
    const [does, setDoes] = useState<'point' | 'finish' | null>(null);
    const [threat, setThreat] = useState<Danger | null>(null);
    const [judges, setJudges] = useState('');
    const begin = (d: Danger | null) => { setThreat(d); setDoes('point'); window.scrollTo(0, 0); };
    const waits = p.points.filter((x) => x.mayJudge);
    const rest = p.points.filter((x) => !x.mayJudge);
    return (
        <main data-area="control" className="mx-auto min-h-dvh w-full max-w-5xl px-4 py-6 sm:px-8"><Head title="Safety review" /><Top out /><Notice message={useMessage()} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h1 className="text-3xl break-words">{p.name}</h1><p className="mt-1 text-lg break-words">{reviewKinds[p.kind].title}, open until {day(p.until)}</p>{p.free && <p className="mt-2 break-words"><b>What to look at:</b> {p.scope}</p>}{p.finished && <p className="mt-2 font-semibold">You finished on {when(p.finished)}. You can still look at what was repaired.</p>}</section>
            {!p.free ? <div className="mt-4"><Free p={p} /></div> : <>
                <Tiles tiles={[{ area: 'day', icon: Wrench, value: String(waits.length), label: 'Repaired, waits for you' }, { area: 'support', icon: CircleAlert, value: String(pointsShown(p.points, 'open').length), label: 'To repair' }, { area: 'control', icon: ListChecks, value: String(p.dangers?.open ?? 0), label: 'Dangers not finished', note: `Of ${p.dangers?.all ?? 0} in our list` }, { area: 'centres', icon: FlaskConical, value: p.dangers && p.dangers.all > 0 ? `${Math.round((100 * p.dangers.tested) / p.dangers.all)}%` : 'None', label: 'Tested by us', note: 'That is not proof' }]} />
                {does === null && <div className="mt-4 flex flex-wrap gap-2.5"><Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => begin(null)}>Write down what is not safe</Button>{!p.finished && <Button quiet icon={BadgeCheck} className="max-sm:w-full" onClick={() => setDoes('finish')}>I am finished</Button>}</div>}
                {does === 'point' && <PointForm key={threat?.number ?? 0} path="/reviewer/found" kind={p.kind} threat={threat} onDone={() => setDoes(null)} />}
                {does === 'finish' && <Finish onDone={() => setDoes(null)} />}
                {waits.length > 0 && <section aria-label="Waits for you" className="mt-6"><h2 className="mb-3 text-2xl">Is it good now?</h2><Few all={waits} most={5} what="points">{(x) => <Point key={x.id} p={x}>{judges === x.id ? <Judge path={`/reviewer/points/${x.id}`} onDone={() => setJudges('')} /> : <Button className="mt-3" aria-label={`Say if point ${x.number} is good`} onClick={() => setJudges(x.id)}>I have looked at it</Button>}</Point>}</Few></section>}
                {rest.length > 0 && <section aria-label="Other points" className="mt-6"><h2 className="mb-3 text-2xl">{waits.length > 0 ? 'The others' : 'What was found'}</h2><Few all={rest} most={3} what="points">{(x) => <Point key={x.id} p={x} />}</Few></section>}
                {p.dangers && <Dangers all={p.threats} sum={p.dangers} onPick={begin} />}</>}
        </main>
    );
}

export default function Reviewer({ page }: { page: ReviewerPage | null }) {
    return page === null ? <Door /> : <Open p={page} />;
}
