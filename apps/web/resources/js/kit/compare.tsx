import { newKey } from '@bwm/domain/bill';
import { answersFor, answerWords, homeSources, lineWords, momentWords, orderWords, patientHow, type HomeSource, type ListAnswer, type MedicineSheet, type PairRow, type Told } from '@bwm/domain/stay-medicines';
import { router, useForm } from '@inertiajs/react';
import { Check, House, Pencil, Plus, Smartphone, X } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from './calls';
import { day } from './money';
import { sourceChips } from './medicines';
import { Chips, small, taken, WordsForm, wrong } from './special';
import { Button, Card, Field, Pill } from './ui';

function HomeForm({ s, told, onDone }: { s: MedicineSheet; told?: Told; onDone: () => void }) {
    const form = useForm<{ key: string; name: string; strength: string; how: string; source: HomeSource | '' }>({ key: newKey(), name: told?.name ?? '', strength: told?.strength ?? '', how: told?.how ?? '', source: told?.source ?? '' });
    const field = (k: 'name' | 'strength' | 'how', label: string, unit: string, most: number) => <Field label={label} unit={unit || undefined} htmlFor={`home-${k}`} error={form.errors[k]}><input id={`home-${k}`} maxLength={most} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <form noValidate className="grid gap-3.5 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${s.id}/medicines/home`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <p>Also from a shop, a healer or a neighbour. One line for each medicine.</p>
            <div className="grid gap-3.5 sm:grid-cols-2">{field('name', 'Name', '', 80)}{field('strength', 'Strength', 'can stay empty', 40)}</div>{field('how', 'How did the patient take it?', 'can stay empty', 200)}
            <Chips label="From where do you know it?" options={sourceChips} value={form.data.source} onPick={(source) => { form.setData('source', source); form.clearErrors('source'); }} error={form.errors.source} />
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Answer({ s, r, onDone }: { s: MedicineSheet; r: PairRow; onDone: () => void }) {
    const form = useForm<{ key: string; answer: ListAnswer | ''; medicine: string; words: string; doctor: string }>({ key: newKey(), answer: '', medicine: r.medicine ?? '', words: '', doctor: '' });
    const d = form.data;
    const pick = r.home !== null && r.medicine === null && (d.answer === 'changed' || (d.answer === 'go' && s.phase === 'in'));
    const errors = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="grid gap-3.5 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ key: x.key, phase: s.phase, home: r.home?.id ?? null, medicine: r.home !== null && x.answer === 'stopped' ? null : pick || r.medicine ? x.medicine || null : null, answer: x.answer || null, words: x.words || null, doctor: x.doctor || null }) as never); form.post(`/centre/stays/${s.id}/medicines/answers`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="What happens with it?" options={answersFor(r, s.phase).map((a) => [a, answerWords(a, s.phase)] as [ListAnswer, string])} value={d.answer} onPick={(answer) => { form.setData('answer', answer); form.clearErrors(); }} error={errors.answer} />
            {pick && (s.medicines.length === 0 ? <p>No medicine of the hospital stands here yet. A doctor writes it first.</p> : <Chips label="Which medicine of the hospital belongs to it?" options={s.medicines.map((m) => [m.id, `${m.name} ${m.strength}`] as [string, string])} value={d.medicine} onPick={(medicine) => { form.setData('medicine', medicine); form.clearErrors(); }} />)}
            {d.answer !== '' && <Field label="Why?" unit={d.answer === 'go' ? 'can stay empty' : undefined} htmlFor="answer-words" error={errors.words}><input id="answer-words" maxLength={200} autoComplete="off" value={d.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>}
            {!s.can.order && <Chips label="Which doctor decided this?" options={s.doctors.map((x) => [x.id, x.name] as [string, string])} value={d.doctor} onPick={(doctor) => { form.setData('doctor', doctor); form.clearErrors('doctor'); }} error={errors.doctor} />}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Pair({ s, r }: { s: MedicineSheet; r: PairRow }) {
    const [does, setDoes] = useState<'' | 'answer' | 'gone'>('');
    const m = s.medicines.find((x) => x.id === r.medicine);
    const name = r.home?.name ?? m?.name ?? '';
    return (
        <li className={`grid gap-3 rounded-2xl border-2 p-3.5 ${r.answer ? 'border-line' : 'border-k-light'}`}>
            <div className="grid gap-3 sm:grid-cols-2">
                <div className="min-w-0"><p className="font-semibold text-mute">At home</p>{r.home ? <p className="break-words"><b className="font-head text-lg">{r.home.name} {r.home.strength}</b><span className="block">{r.home.how || 'Nobody wrote down how'}</span><span className="block text-mute">{homeSources[r.home.source]}. {r.home.by}</span></p> : <p>Not on the list from home</p>}</div>
                <div className="min-w-0"><p className="font-semibold text-mute">In hospital</p>{m ? <p className="break-words"><b className="font-head text-lg">{m.name} {m.strength}</b><span className="block">{orderWords(m)}</span></p> : <p>Not on the list of the hospital</p>}</div>
            </div>
            {r.answer ? <p className="rounded-2xl bg-k-tint p-3 break-words"><b>{answerWords(r.answer.is, s.phase)}</b>{r.answer.words && `: ${r.answer.words}`}<span className="block text-mute">Decided by {r.answer.doctor}, {at(r.answer.at)}{r.answer.by !== r.answer.doctor && `, written by ${r.answer.by}`}</span></p> : does === '' && !s.can.compare && <p className="text-mute">Waits for a doctor or the pharmacist</p>}
            {does === 'answer' && <Answer s={s} r={r} onDone={() => setDoes('')} />}
            {does === 'gone' && r.home && <WordsForm path={`/centre/stays/${s.id}/medicines/home/${r.home.id}/gone`} name="words" label="Why is this line wrong?" button="Cross it out" onDone={() => setDoes('')} />}
            {s.open && does === '' && <div className="flex flex-wrap gap-2.5">{s.can.compare && <Button quiet={r.answer !== null} icon={r.answer ? Pencil : Check} className={small} aria-label={`${r.answer ? 'Change the answer' : 'Answer'}: ${name}`} onClick={() => setDoes('answer')}>{r.answer ? 'Change the answer' : 'Answer'}</Button>}{r.home && !r.answer && <Button quiet icon={X} className={small} aria-label={`Cross out ${name}`} onClick={() => setDoes('gone')}>Written by mistake</Button>}</div>}
        </li>
    );
}

function Finish({ s }: { s: MedicineSheet }) {
    const none = !s.rows.some((r) => r.home);
    const form = useForm<{ key: string; source: HomeSource | ''; nothing: boolean }>({ key: newKey(), source: '', nothing: false });
    return (
        <form noValidate className="mt-4 grid gap-3.5 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${s.id}/medicines/compared`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.reset(); } }); }}>
            <Chips label="Whom or what did you ask last?" options={sourceChips} value={form.data.source} onPick={(source) => { form.setData('source', source); form.clearErrors(); }} error={form.errors.source} />
            {none && <Tick on={form.data.nothing} onFlip={() => { form.setData('nothing', !form.data.nothing); form.clearErrors(); }}>I asked. This person takes nothing at home, also nothing from a shop or a healer</Tick>}{wrong(form.errors.nothing)}
            <Button type="submit" icon={Check} className="min-h-14 justify-self-start max-sm:w-full" disabled={form.processing}>Both lists are compared</Button>
        </form>
    );
}

/** What somebody took at home beside what the hospital gives. A line without an answer stands on top. */
export function Compare({ s }: { s: MedicineSheet }) {
    const [adds, setAdds] = useState<Told | true | null>(null);
    const open = s.rows.filter((r) => !r.answer).length;
    const title = s.needs ? momentWords[s.needs] : { title: 'Both lists are compared', text: 'Later changes open a line again.' };
    return (
        <Card area="control" title={title.title} note={title.text} action={s.open && adds === null ? <Button quiet icon={Plus} className={`${small} whitespace-nowrap`} onClick={() => setAdds(true)}>From home</Button> : undefined}>
            {adds !== null && <div className="mb-4"><HomeForm key={adds === true ? 'new' : adds.words} s={s} told={adds === true ? undefined : adds} onDone={() => setAdds(null)} /></div>}
            {s.open && s.told.length > 0 && adds === null && <div className="mb-4 rounded-2xl bg-[#e8ecff] p-3.5"><p><b>Written down somewhere already.</b> Ask the patient, then take it over.</p><ul className="mt-2 grid gap-2">{s.told.map((x, i) => <li key={i} className="flex flex-wrap items-center gap-2.5"><span className="min-w-40 flex-1 break-words">{x.words}<span className="block text-mute">{homeSources[x.source]}, {day(x.day)}</span></span><Button quiet className={small} aria-label={`Take over: ${x.name}`} onClick={() => setAdds(x)}>Take over</Button></li>)}</ul></div>}
            {s.rows.length === 0 ? <p>Nothing stands on either list yet.</p> : <><p className="mb-3"><b>{open === 0 ? 'Every line has an answer.' : open === 1 ? 'One line needs an answer of a doctor.' : `${open} lines need an answer of a doctor.`}</b> We put the same words side by side. Look yourself: one medicine can have two names.</p><ul className="grid gap-3">{s.rows.map((r) => <Pair key={`${r.home?.id ?? ''}${r.medicine ?? ''}${s.phase}`} s={s} r={r} />)}</ul></>}
            {s.open && s.needs && s.can.compare && open === 0 && <Finish s={s} />}
            {s.gone.length > 0 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Crossed out ({s.gone.length})</summary><ul className="grid gap-1.5">{s.gone.map((g) => <li key={g.id} className="break-words"><s>{g.name} {g.strength}</s>: {g.why}</li>)}</ul></details>}
            {s.compared.length > 0 && <ul className="mt-3 grid gap-1.5 border-t border-line pt-3">{s.compared.map((c, i) => <li key={i} className="text-mute">{{ in: 'Coming in', move: 'Another ward', out: 'Going home' }[c.moment]}: {c.lines} {c.lines === 1 ? 'line' : 'lines'}, {c.differences} different. {c.by}, {at(c.at)}</li>)}</ul>}
        </Card>
    );
}

function ReleaseForm({ s, onDone }: { s: MedicineSheet; onDone: () => void }) {
    const draft = s.draft!;
    const form = useForm({ key: newKey(), read: false as boolean, lines: draft.lines.map((l) => { const m = s.medicines.find((x) => x.id === l.medicine); return { home: l.home, medicine: l.medicine, stopped: l.state === 'stopped', how: l.state === 'stopped' ? '' : m ? patientHow(m) : l.how, for: l.for }; }) });
    const errors = form.errors as Record<string, string | undefined>;
    const set = (i: number, more: { how?: string; for?: string }) => { form.setData('lines', form.data.lines.map((l, k) => (k === i ? { ...l, ...more } : l))); form.clearErrors(); };
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/stays/${s.id}/medicines/lists`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <p className="rounded-2xl bg-[#e8ecff] p-3.5"><b>{draft.kind === 'home' ? 'The list for home.' : 'The list for the time in hospital.'}</b> Write it as you would say it to the patient. No short words, no Latin.</p>
            {draft.lines.map((l, i) => <fieldset key={`${l.home}${l.medicine}`} className="grid min-w-0 gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="px-1 font-head text-lg font-bold break-words">{l.name}</legend><p><Pill area={l.state === 'stopped' ? 'store' : l.state === 'new' || l.state === 'changed' ? 'day' : 'money'}>{l.state === 'now' ? 'In hospital' : answerWords(l.state, 'out')}</Pill></p>
                {l.state !== 'stopped' && <Field label="How to take it" htmlFor={`list-how-${i}`} error={errors[`lines.${i}.how`]}><input id={`list-how-${i}`} maxLength={200} autoComplete="off" value={form.data.lines[i]!.how} onChange={(e) => set(i, { how: e.target.value })} /></Field>}
                <Field label={l.state === 'stopped' ? 'Why not any more?' : 'What is it for?'} htmlFor={`list-for-${i}`} error={errors[`lines.${i}.for`]}><input id={`list-for-${i}`} maxLength={200} autoComplete="off" value={form.data.lines[i]!.for} onChange={(e) => set(i, { for: e.target.value })} /></Field></fieldset>)}
            <Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors('read'); }}>I have read every line, and the patient knows what each medicine is for</Tick>{wrong(form.errors.read)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Smartphone} disabled={form.processing}>Show it to the patient</Button></div>
        </form>
    );
}

/** What the patient reads on the phone. */
export function ForPatient({ s }: { s: MedicineSheet }) {
    const [writes, setWrites] = useState(false);
    const l = s.list;
    const may = s.draft !== null && s.draft.lines.length > 0;
    return (
        <Card area="money" title="What the patient reads" note={s.patient.inApp ? 'On the phone, only after a person has released it' : 'This person has no app. Print it, or read it out'}>
            {writes ? <ReleaseForm s={s} onDone={() => setWrites(false)} /> : <>
                {l === null ? <p>Nothing yet.</p> : <><p className="mb-2"><b>{l.kind === 'home' ? 'The list for home' : 'The list for the time in hospital'}</b>, released by {l.by}, {at(l.at)}</p>{l.old && <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>Something has changed since.</b> The phone says so too. Release a new list.</p>}
                    <ul className="grid gap-2">{l.lines.map((x, i) => <li key={i} className="rounded-2xl bg-k-tint p-3 break-words"><b>{x.name}</b>: {x.state === 'stopped' ? lineWords('stopped') : x.how}<span className="block text-mute">{x.for}</span></li>)}</ul></>}
                {s.ready && s.draft?.kind === 'now' && <p className="mt-3 flex items-start gap-2"><House size={22} aria-hidden className="mt-0.5 shrink-0" />The list for home comes after both lists are compared for going home.</p>}
                <div className="mt-3 flex flex-wrap gap-2.5">{may && <Button quiet={l !== null && !l.old} icon={Smartphone} onClick={() => setWrites(true)}>{l === null ? 'Write the list' : 'Write a new list'}</Button>}{l !== null && s.open && s.can.compare && <Button quiet icon={X} className={small} onClick={() => router.post(`/centre/stays/${s.id}/medicines/lists/${l.id}/back`, {}, { preserveScroll: true })}>Take it back</Button>}</div></>}
        </Card>
    );
}
