import { newKey } from '@bwm/domain/bill';
import { gapHead, gapWhys, lateKinds, type GapPage, type GapPerson, type LateKind } from '@bwm/domain/ward-paper';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CheckCheck, ClipboardPenLine, FileCheck2, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import { PaperLine } from '@/kit/paperline';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

/** One line of the paper. Day and name stay for the next line. The time starts empty, so nobody keeps a wrong one by mistake. */
function LineForm({ g, p }: { g: GapPage; p: GapPerson }) {
    const kinds = (Object.entries(lateKinds) as [LateKind, string][]).filter(([k]) => k !== 'wrong' && (k !== 'task' || p.tasks.length > 0));
    const form = useForm<{ stay: string; kind: LateKind | ''; task: string; words: string; date: string; time: string; by: string; key: string; at?: string }>({ stay: p.id, kind: '', task: '', words: '', date: g.from.slice(0, 10), time: '', by: '', key: newKey() });
    const d = form.data;
    const pick = (k: 'kind' | 'task' | 'by') => (v: string) => { form.setData(k, v as never); form.clearErrors(k); };
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, at: x.time ? `${x.date}T${x.time}` : '', task: x.kind === 'task' ? x.task || null : null })); form.post(`/centre/beds/paper/gaps/${g.id}/lines`, { preserveScroll: true, onSuccess: (page) => { if (taken(page)) form.setData((x) => ({ ...x, task: '', words: '', time: '', key: newKey() })); } }); }}>
            <Chips label="What stands on the paper?" options={kinds} value={d.kind} onPick={pick('kind')} error={form.errors.kind} />
            {d.kind === 'task' && <Chips label="Which task?" options={p.tasks.map((t) => [t.id, t.words] as [string, string])} value={d.task} onPick={pick('task')} error={form.errors.task} />}
            <div className="grid gap-4 sm:grid-cols-[9rem_11rem_1fr]"><Field label="Time" unit="on the paper" htmlFor="late-time" error={form.errors.at}><input id="late-time" type="time" value={d.time} onChange={(e) => { form.setData('time', e.target.value); form.clearErrors('at'); }} /></Field>
                <Field label="Day" htmlFor="late-date"><input id="late-date" type="date" min={g.from.slice(0, 10)} max={g.until.slice(0, 10)} value={d.date} onChange={(e) => { form.setData('date', e.target.value); form.clearErrors('at'); }} /></Field>
                <Field label={d.kind === 'task' ? 'Words on the paper' : 'The words'} unit={d.kind === 'task' ? 'can stay empty' : 'as they stand there. No medicines'} htmlFor="late-words" error={form.errors.words}><textarea id="late-words" rows={2} maxLength={500} value={d.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field></div>
            <Field label="Whose name stands there?" htmlFor="late-by" error={form.errors.by}><select id="late-by" value={d.by} onChange={(e) => pick('by')(e.target.value)}><option value="">Choose</option>{g.team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
            {wrong(form.errors.stay)}
            <Button type="submit" className="justify-self-start max-sm:w-full" disabled={form.processing}>Type in this line</Button>
        </form>
    );
}

/** What was written on paper comes into the program: patient by patient, then a second person compares. */
export default function WardGap({ gap: g, ...frame }: CentreFrame & { gap: GapPage }) {
    const [who, setWho] = useState(g.people.find((p) => !p.mark)?.id ?? '');
    const [bad, setBad] = useState('');
    const end = useForm({ compared: false, lesson: '' });
    const head = gapHead(g);
    const left = g.people.filter((p) => !p.mark).length;
    const lines = g.people.flatMap((p) => p.lines).filter((l) => !l.wrong).length;
    const look = (stay: string, kind: 'in' | 'none' | 'again') => router.post(`/centre/beds/paper/gaps/${g.id}/looks`, { stay, kind, key: newKey() }, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setWho(kind === 'again' ? stay : g.people.find((x) => !x.mark && x.id !== stay)?.id ?? ''); } });
    return (
        <CentreShell at="beds" title={`${g.ward}, without network`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/paper')}>Without network</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><Pill area={head.area}>{gapWhys[g.why]}</Pill><h2 className="mt-2 text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p><p className="mt-1">From {at(g.from.replace('T', ' '))} until {at(g.until.replace('T', ' '))}{g.words && `. ${g.words}`}. Written down by {g.by}</p></section>
            <Tiles tiles={[
                { area: 'centres', icon: UsersRound, value: String(g.people.length), label: 'Lay on this ward' },
                { area: 'store', icon: ClipboardPenLine, value: String(left), label: 'Are missing' },
                { area: 'day', icon: FileCheck2, value: String(lines), label: 'Lines typed in' },
                { area: 'money', icon: CheckCheck, value: g.checked ? 'Yes' : 'Not yet', label: 'Second person compared', note: g.checked?.by },
            ]} />
            <ul className="mt-4 grid gap-3" aria-label="Patients">{g.people.map((p) => {
                const on = who === p.id;
                return (
                    <li key={p.id} aria-label={p.name} className={`rounded-3xl border-2 p-4 ${on ? 'border-k' : 'border-line'}`}>
                        <div className="flex flex-wrap items-center justify-between gap-3"><div className="min-w-0 break-words"><h3 className="text-xl">{p.name}</h3><p className="text-mute">{p.bed ? `Bed ${p.bed}, ` : ''}born {day(p.born)}</p></div><div className="flex flex-wrap items-center gap-2"><Pill area={p.mark ? 'money' : 'store'}>{p.mark ? (p.mark.kind === 'in' ? `All is in, ${p.mark.by}` : `Nothing stood on paper, ${p.mark.by}`) : 'Missing'}</Pill>{!g.checked && !p.mark && !on && <Button className={small} aria-label={`Type in the paper of ${p.name}`} onClick={() => setWho(p.id)}>Type it in</Button>}{!g.checked && p.mark && <Button quiet className={small} aria-label={`Open the paper of ${p.name} again`} onClick={() => look(p.id, 'again')}>Something is missing</Button>}</div></div>
                        {p.lines.length > 0 && <ol className="mt-3 grid gap-3" aria-label={`Lines of ${p.name}`}>{p.lines.map((l) => <li key={l.id} className="border-t border-line pt-3">{bad === l.id ? <WordsForm path={`/centre/beds/paper/gaps/${g.id}/lines/${l.id}/wrong`} more={{ key: newKey() }} label="What is wrong with it?" button="Mark it as wrong" onDone={() => setBad('')} /> : <PaperLine l={l} onWrong={g.checked ? undefined : () => setBad(l.id)} />}</li>)}</ol>}
                        {on && !p.mark && !g.checked && <div className="mt-3 grid gap-3"><LineForm key={p.id} g={g} p={p} /><div className="flex flex-wrap gap-2.5">{p.lines.some((l) => !l.wrong) ? <Button onClick={() => look(p.id, 'in')}>All is typed in</Button> : <Button quiet onClick={() => look(p.id, 'none')}>Nothing stood on the paper</Button>}</div></div>}
                    </li>
                );
            })}</ul>
            {!g.checked && left === 0 && !g.mine && <Card area="money" title="You compare" note="With the papers in your hand" className="mt-4"><form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); end.post(`/centre/beds/paper/gaps/${g.id}/finish`); }}>
                <Tick on={end.data.compared} onFlip={() => { end.setData('compared', !end.data.compared); end.clearErrors(); }}>Each line of each paper stands here, with the right time and name</Tick>{wrong(end.errors.compared)}
                <Field label="What do we learn from it?" unit="can stay empty" htmlFor="gap-lesson" error={end.errors.lesson}><textarea id="gap-lesson" rows={2} maxLength={500} value={end.data.lesson} onChange={(e) => end.setData('lesson', e.target.value)} /></Field>
                <Button type="submit" className="justify-self-start max-sm:w-full" disabled={end.processing}>Everything is in</Button></form></Card>}
            {g.checked?.lesson && <Card area="support" title="What we learned" note={`${g.checked.by}, ${at(g.checked.at)}`} className="mt-4"><p className="break-words">{g.checked.lesson}</p></Card>}
        </CentreShell>
    );
}
