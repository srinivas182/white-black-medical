import { decisionWords, wishTopics, type Decision, type StayWordsPage, type WishTopic } from '@bwm/domain/close-care';
import { newKey } from '@bwm/domain/bill';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil, Signature } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Wish({ p, topic, onDone }: { p: StayWordsPage; topic: WishTopic; onDone: () => void }) {
    const old = p.wishes[topic]?.[0];
    const form = useForm({ topic, words: old?.words ?? '', by: old?.said ?? '', key: newKey() });
    return (
        <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${p.id}/words`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="In the words of this person" htmlFor="w-words" error={form.errors.words}><textarea id="w-words" rows={3} maxLength={1000} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors(); }} /></Field>
            <Field label="Who said it?" unit="the patient, or somebody close" htmlFor="w-by" error={form.errors.by}><input id="w-by" maxLength={100} autoComplete="off" value={form.data.by} onChange={(e) => { form.setData('by', e.target.value); form.clearErrors(); }} /></Field>
            {topic === 'paper' && <p className="rounded-2xl bg-[#fff1cf] p-3.5">Write what the paper is, and where it lies. If it counts is for the doctor, and in doubt for a lawyer.</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Decide({ p, onDone }: { p: StayWordsPage; onDone: () => void }) {
    const form = useForm({ words: '', talked: '', until: '', key: newKey() });
    const set = (k: 'words' | 'talked' | 'until') => ({ id: `d-${k}`, value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(); } });
    return (
        <Card area="control" title="Write down a decision" note="In whole sentences. No letters that somebody can read in two ways" className="mb-4"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${p.id}/words/decisions`, { onSuccess: (x) => { if (taken(x)) { onDone(); window.scrollTo(0, 0); } } }); }}>
            <Field label="What was decided, and what goes on?" htmlFor="d-words" error={form.errors.words}><textarea {...set('words')} rows={4} maxLength={1000} /></Field>
            <Field label="With whom did you talk, and what did this person say?" htmlFor="d-talked" error={form.errors.talked}><textarea {...set('talked')} rows={3} maxLength={500} /></Field>
            <Field label="Look at it again until" htmlFor="d-until" error={form.errors.until}><input {...set('until')} type="date" min={p.today} /></Field>
            <p className="text-mute">We propose no words and no day. What the law wants, your hospital has settled.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="flex-1" disabled={form.processing}>Save for the second doctor</Button></div></form></Card>
    );
}

function One({ p, d }: { p: StayWordsPage; d: Decision }) {
    const w = decisionWords(d.state);
    const [off, setOff] = useState(false);
    const form = useForm({ read: false as boolean, key: newKey() });
    const path = `/centre/stays/${p.id}/words/decisions/${d.id}`;
    return (
        <li data-area={w.area} className={`rounded-2xl border-2 p-4 ${d.state === 'off' ? 'border-line' : 'border-k'}`}><Pill area={w.area}>{w.title}</Pill><p className={`mt-3 text-lg break-words whitespace-pre-line ${d.state === 'off' ? 'text-mute line-through' : 'font-semibold'}`}>{d.words}</p><p className="mt-2 break-words whitespace-pre-line"><b>Talked with:</b> {d.talked}</p><p className="mt-2 text-mute">{d.by}, {at(d.at)}{d.second && `. ${d.second.by} agreed, ${at(d.second.at)}`}. Look at it again until {day(d.until)}</p>
            {d.off && <p className="mt-2 rounded-2xl bg-k-tint p-3 break-words"><b>Taken away by {d.off.by}, {at(d.off.at)}:</b> {d.off.why}</p>}
            {d.state === 'waits' && p.open && p.can.round && (d.byId === p.me ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Another doctor has to read it and agree.</p> : <form noValidate className="mt-3 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`${path}/agree`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every word and seen this person, and I agree</Tick>{wrong(form.errors.read)}<Button type="submit" icon={Signature} disabled={form.processing}>I agree, with my name</Button></form>)}
            {d.state !== 'off' && p.open && (off ? <WordsForm name="words" path={`${path}/off`} label="Why does it not count any more?" button="Take it away now" more={{ key: form.data.key }} onDone={() => setOff(false)} /> : <Button quiet className={`${small} mt-3`} onClick={() => setOff(true)}>It does not count any more</Button>)}
        </li>
    );
}

/** What matters to this person, in own words. And what doctors decided together with this person. */
export default function StayWords({ page: p, ...frame }: CentreFrame & { page: StayWordsPage }) {
    const [does, setDoes] = useState<WishTopic | 'decide' | null>(null);
    const now = p.decisions.find((d) => d.state !== 'off');
    return (
        <CentreShell at="beds" title="Wishes" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/stays/${p.id}`)}>The stay</Button>{frame.new.includes('hour-chart') && <Button quiet onClick={() => router.visit(`/centre/stays/${p.id}/hours`)}>By the hour</Button>}</div>
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.patient.name}</h2><p className="mt-1 text-lg">{p.place ?? (p.died ? 'Has died' : 'No bed')}</p><p>File {p.patient.number}, {p.patient.age} years, born {day(p.patient.birthDate)}</p></section>
            {does === 'decide' && <Decide p={p} onDone={() => setDoes(null)} />}
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <Card area="support" title="What this person says" note="Ask, listen, and write it in the same words"><ul className="grid gap-4">{(Object.keys(wishTopics) as WishTopic[]).map((k) => { const all = p.wishes[k] ?? []; const w = all[0]; return (
                    <li key={k} className="border-b border-line pb-4 last:border-0 last:pb-0"><h3 className="font-head text-lg font-bold">{wishTopics[k]}</h3>{w ? <><p className="mt-1 text-lg break-words whitespace-pre-line">"{w.words}"</p><p className="text-mute">{w.said}. Written by {w.by}, {at(w.at)}</p></> : <p className="mt-1 text-mute">Nobody has asked, or nobody has written it.</p>}
                        {all.length > 1 && <details><summary className="min-h-11 cursor-pointer py-2 font-semibold">What was said before</summary>{all.slice(1).map((o, i) => <p key={i} className="mb-2 break-words text-mute">"{o.words}" {o.said}, {at(o.at)}</p>)}</details>}
                        {p.open && (does === k ? <Wish p={p} topic={k} onDone={() => setDoes(null)} /> : <Button quiet icon={Pencil} className={`${small} mt-2`} aria-label={`${w ? 'Write it new' : 'Write it down'}: ${wishTopics[k]}`} onClick={() => setDoes(k)}>{w ? 'Write it new' : 'Write it down'}</Button>)}</li>); })}</ul></Card>
                <Card area="control" title="What was decided" note="Two doctors, with names. The page decides nothing">{p.decisions.length === 0 ? <p><b>Nothing is written here.</b> This page then says nothing about what to do. Ask the doctor.</p> : <ul className="grid gap-4">{p.decisions.map((d) => <One key={d.id} p={p} d={d} />)}</ul>}{p.can.round && p.open && does !== 'decide' && <Button quiet={!!now} icon={Pencil} className="mt-4" onClick={() => { setDoes('decide'); window.scrollTo(0, 0); }}>Write down a decision</Button>}</Card>
            </div>
        </CentreShell>
    );
}
