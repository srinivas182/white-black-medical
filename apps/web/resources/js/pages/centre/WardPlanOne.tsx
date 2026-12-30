import { newKey } from '@bwm/domain/bill';
import { oneHead, planMissing, storyWords, wardStates, type WardOnePage } from '@bwm/domain/ward-plan';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, Check, CirclePlay, PenLine, Send, UserPlus, X } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { Questions } from '@/kit/wardplan';

function DayForm({ p, base, onDone }: { p: WardOnePage; base: string; onDone: () => void }) {
    const form = useForm({ on: p.ward.goes && !p.ward.late ? p.ward.goes : '', doctor: p.leads?.doctorId ?? '', nurse: p.leads?.nurseId ?? '', why: '', key: newKey() });
    const put = (k: 'on' | 'doctor' | 'nurse' | 'why', v: string) => { form.setData(k, v); form.clearErrors(k); };
    const person = (k: 'doctor' | 'nurse', label: string, list: WardOnePage['team']) => <Field label={label} htmlFor={`d-${k}`} error={form.errors[k]}><select id={`d-${k}`} value={form.data[k]} onChange={(e) => put(k, e.target.value)}><option value="">Choose a person</option>{list.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`${base}/date`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="Which day?" htmlFor="d-on" error={form.errors.on}><input id="d-on" type="date" min={p.today} className="sm:!w-56" value={form.data.on} onChange={(e) => put('on', e.target.value)} /></Field>
            <div className="grid gap-4 sm:grid-cols-2">{person('doctor', 'Who signs for the doctors?', p.doctors)}{person('nurse', 'Who signs for the nurses?', p.nurses)}</div>
            {p.ward.goes && <Field label="Why does the day move?" htmlFor="d-why" error={form.errors.why}><input id="d-why" maxLength={300} autoComplete="off" value={form.data.why} onChange={(e) => put('why', e.target.value)} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write the day down</Button></div>
        </form>
    );
}

function Sign({ p, base }: { p: WardOnePage; base: string }) {
    const form = useForm({ print: p.print, words: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, print: p.print })); form.post(`${base}/sign`, { preserveScroll: true }); }}>
            <p><b>{p.may.sign === 'doctor' ? 'You sign for the doctors.' : 'You sign for the nurses.'}</b> Go to the ward first, and talk with the people. This page cannot know if they are ready.</p>
            <Field label="What did you look at, and what do you think?" htmlFor="s-words" error={form.errors.words}><textarea id="s-words" rows={3} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <Button type="submit" icon={PenLine} className="justify-self-start max-sm:w-full" disabled={form.processing}>Put my name under it</Button>
        </form>
    );
}

function Name({ p, base, onDone }: { p: WardOnePage; base: string; onDone: () => void }) {
    const form = useForm({ who: '', shift: p.shifts.find((s) => !s.people.some((c) => c.yes))?.id ?? '' });
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`${base}/champions`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Chips label="In which shift?" options={p.shifts.map((s) => [s.id, s.name] as [string, string])} value={form.data.shift} onPick={(v) => { form.setData('shift', v); form.clearErrors('shift'); }} error={form.errors.shift} />
            <Field label="Who?" htmlFor="c-who" error={form.errors.who}><select id="c-who" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors('who'); }}><option value="">Choose a person</option>{p.team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Ask this person</Button></div>
        </form>
    );
}

function Ask({ base }: { base: string }) {
    const form = useForm({ words: '', key: newKey() });
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`${base}/questions`, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) form.setData({ words: '', key: newKey() }); } }); }}>
            <Field label="Your question" htmlFor="q-words" error={form.errors.words}><textarea id="q-words" rows={2} maxLength={400} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <Button type="submit" icon={Send} className="justify-self-start max-sm:w-full" disabled={form.processing}>Ask the champions</Button>
        </form>
    );
}

/** One ward: its day, its list, its champions, and the two names. */
export default function WardPlanOne({ page: p, ...frame }: CentreFrame & { page: WardOnePage }) {
    const [does, setDoes] = useState<'' | 'day' | 'off' | 'back' | 'name'>('');
    const w = p.ward;
    const live = w.state === 'live';
    const base = `/centre/ward-plan/${w.id}`;
    const head = oneHead(p, day);
    const go = (path: string, data = {}) => router.post(path, data, { preserveScroll: true });
    const left = p.missing.filter((m) => m !== 'early');
    const helps = p.shifts.flatMap((s) => s.people.filter((c) => c.now).map((c) => c.name));
    const mine = p.may.sign && p.signs.some((s) => s.kind === p.may.sign && !s.old);
    return (
        <CentreShell at="beds" title={w.name} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/ward-plan')}>All wards</Button></div>
            <section data-area={wardStates[w.state].area} className="hero rounded-3xl p-5 lg:p-7"><p className="font-semibold">{wardStates[w.state].words}</p><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg break-words">{head.text}</p>
                {helps.length > 0 && <p className="mt-2 text-lg"><b>Ask now:</b> {[...new Set(helps)].join(', ')}</p>}
                {p.may.run && <div className="mt-4 flex flex-wrap gap-2.5">
                    {!live && p.missing.length === 0 && <Button icon={CirclePlay} className="min-h-14 max-sm:w-full" onClick={() => go(`${base}/begin`)}>The ward begins now</Button>}
                    {!live && does !== 'day' && <Button quiet={!!w.goes && !w.late} icon={CalendarDays} className="min-h-14 max-sm:w-full" onClick={() => setDoes('day')}>{w.goes ? 'Move the day' : 'Choose a day'}</Button>}
                </div>}</section>
            {!live && does === 'day' && <Card area="day" title={w.goes ? 'Move the day' : 'Choose a day'} note="Both leads look at the ward before that day" className="mt-4"><DayForm p={p} base={base} onDone={() => setDoes('')} /></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="support" title="Champions" note="Colleagues ask them first. They need time for it, and nobody is counted or compared">
                    {p.shifts.length === 0 && <p>Write your shifts under Beds first.</p>}
                    <ul className="grid gap-3">{p.shifts.map((s) => <li key={s.id} data-testid="shift"><p className="flex flex-wrap items-center gap-2"><b className="font-head text-lg">{s.name}</b><span className="text-mute">{s.hours}</span>{!s.people.some((c) => c.yes) && <Pill area="store">Nobody yet</Pill>}</p>
                        <ul className="grid gap-1.5">{s.people.map((c) => <li key={c.id} className="flex flex-wrap items-center gap-2"><span className="min-w-0 flex-1 break-words">{c.name}{c.now && <b> is here now</b>}{!c.yes && <span className="text-mute">, has not answered yet</span>}</span>
                            {c.mine && !c.yes && <Button className={small} aria-label={`Yes: ${s.name}`} onClick={() => go(`/centre/ward-plan/champions/${c.id}/yes`)}>Yes, I do it</Button>}
                            {(c.mine || p.may.run) && <Button quiet icon={X} className={small} aria-label={`Take out ${c.name}, ${s.name}`} onClick={() => go(`/centre/ward-plan/champions/${c.id}/no`)} />}</li>)}</ul></li>)}</ul>
                    {p.may.run && p.shifts.length > 0 && (does === 'name' ? <Name p={p} base={base} onDone={() => setDoes('')} /> : <Button quiet icon={UserPlus} className={`${small} mt-3`} onClick={() => setDoes('name')}>Ask somebody</Button>)}
                </Card>
                {!live && <Card area="centres" title="What has to be ready" note="Written by your hospital, the same for every ward">{p.ready.length === 0 ? <p>The list is not written yet. It stands on the page of all wards.</p> : <div className="grid gap-2">{p.ready.map((r) => <div key={r.key}><Tick on={!!r.done} off={!p.may.run} onFlip={() => go(`${base}/ready`, { ready: r.key, done: !r.done })}>{r.words}</Tick>{r.done && <p className="mt-1 pl-2 text-mute">{r.done.by}, {at(r.done.at)}</p>}</div>)}</div>}</Card>}
                {!live && <Card area="control" title="The two leads" note={p.leads ? `${p.leads.doctor} for the doctors, ${p.leads.nurse} for the nurses` : 'They are named together with the day'}>
                    {left.length > 0 && <ul className="grid gap-1.5">{left.map((m) => <li key={m} className="flex gap-2.5"><X size={20} aria-hidden className="mt-0.5 shrink-0 text-bad" />{planMissing[m]}</li>)}</ul>}
                    {p.signs.length > 0 && <ul className="mt-3 grid gap-2.5">{p.signs.map((s) => <li key={s.kind} className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="flex flex-wrap items-center gap-1.5"><b className="font-head text-lg">{s.name}</b><Pill area={s.old ? 'day' : 'money'}>{s.old ? 'Something is new since' : 'Counts'}</Pill></p><p className="break-words">{s.words}</p><p className="text-mute">{at(s.at)}</p></li>)}</ul>}
                    {p.may.sign && !mine && !p.missing.includes('list') && !p.missing.includes('ready') && <Sign p={p} base={base} />}
                    <p className="mt-3 text-mute">Two names open nothing. The page does not know if a ward is ready.</p>
                </Card>}
                {!live && <Card area="setup" title="What the program knows" note="It holds nobody back. Look at it all the same"><ul className="grid gap-2">{p.facts.map((f) => <li key={f.words} className="flex gap-2.5">{f.ok ? <Check size={20} aria-label="Yes" className="mt-0.5 shrink-0 text-good" /> : <X size={20} aria-label="Not yet" className="mt-0.5 shrink-0 text-bad" />}<span className="min-w-0 break-words"><b>{f.words}</b><span className="block text-mute">{f.note}</span></span></li>)}</ul></Card>}
                <Card area="day" title="Ask a champion" note="Without the name of a patient. Can it not wait? Go to a person"><Ask base={base} /></Card>
                {p.story.length > 0 && <Card title="What has happened"><ol className="grid gap-2.5">{p.story.map((s, i) => <li key={i} className="border-b border-line pb-2.5 break-words last:border-0 last:pb-0"><b className="font-head text-lg">{storyWords[s.kind]}{s.day && `: ${day(s.day)}`}</b>{s.words && <p>{s.words}</p>}<p className="text-mute">{s.by}, {at(s.at)}</p></li>)}</ol></Card>}
            </div>
            <Questions rows={p.questions} answer={p.may.answer} />
            {p.may.run && (live ? (does === 'back' ? <Card area="store" title="Back to the old way" note="What was written stays. The day and both names are over" className="mt-4"><WordsForm path={`${base}/back`} name="words" label="Why does the ward go back?" button="The ward goes back" onDone={() => setDoes('')} /></Card> : <Button quiet className={`${small} mt-4`} onClick={() => setDoes('back')}>Back to the old way</Button>)
                : w.goes && (does === 'off' ? <Card area="store" title="No day for now" className="mt-4"><WordsForm path={`${base}/no-date`} name="words" label="Why?" button="Take the day away" onDone={() => setDoes('')} /></Card> : <Button quiet className={`${small} mt-4`} onClick={() => setDoes('off')}>Take the day away</Button>))}
        </CentreShell>
    );
}
