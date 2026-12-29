import { newKey } from '@bwm/domain/bill';
import { allergyText, fromWords, lineTime, needTitles, sortLines, type MealRow, type StayDayPage } from '@bwm/domain/hospital-day';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Ban, Check, Eye, Plus, Utensils, X } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import { NeedCard, QuestionCard } from '@/kit/needs';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

/** Nothing goes to the phone by itself: a person writes it in words for the patient. */
function Release({ s, task, onDone }: { s: StayDayPage; task?: StayDayPage['tasks'][number]; onDone: () => void }) {
    const planned = task?.at && s.days.includes(task.at.slice(0, 10)) ? task.at : null;
    const form = useForm({ key: newKey(), words: '', day: planned?.slice(0, 10) ?? s.days[0]!, at: planned?.slice(11) ?? '', task: task?.id ?? null, read: false as boolean });
    const d = form.data;
    return (
        <form noValidate className="grid gap-3.5 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, at: x.at || null }) as never); form.post(`/centre/stays/${s.id}/day/lines`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {task && <p>For the task: <b className="break-words">{task.words}</b>. The patient does not see these words.</p>}
            <Field label="In words for the patient" unit="for example: somebody brings you to the X-ray" htmlFor="line-words" error={form.errors.words}><input id="line-words" maxLength={160} autoComplete="off" value={d.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="grid gap-3.5 sm:grid-cols-2"><Chips label="Which day?" options={[[s.days[0]!, 'Today'], [s.days[1]!, 'Tomorrow']]} value={d.day} onPick={(v) => { form.setData('day', v); form.clearErrors('day'); }} error={form.errors.day} /><Field label="About what time?" unit="can stay empty" htmlFor="line-at" error={form.errors.at}><input id="line-at" type="time" value={d.at} onChange={(e) => { form.setData('at', e.target.value); form.clearErrors('at'); }} /></Field></div>
            <Tick on={d.read} onFlip={() => { form.setData('read', !d.read); form.clearErrors('read'); }}>The patient knows about it already. No result and no bad news stands in it</Tick>{wrong(form.errors.read)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Eye} disabled={form.processing}>Show it to the patient</Button></div>
        </form>
    );
}

function Food({ s, onDone }: { s: StayDayPage; onDone: () => void }) {
    const form = useForm<{ key: string; eats: '' | 'yes' | 'no'; kind: string; words: string }>({ key: newKey(), eats: s.rule ? (s.rule.eats ? 'yes' : 'no') : '', kind: s.rule?.kind ?? '', words: s.rule?.words ?? '' });
    const d = form.data;
    return (
        <form noValidate className="grid gap-3.5 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ key: x.key, eats: x.eats === '' ? null : x.eats === 'yes', kind: x.kind || null, words: x.words }) as never); form.post(`/centre/stays/${s.id}/day/food`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="May this person eat and drink?" options={[['yes', 'Yes'], ['no', 'No, nothing by mouth']] as ['yes' | 'no', string][]} value={d.eats} onPick={(eats) => { form.setData('eats', eats); form.clearErrors('eats'); }} error={form.errors.eats} />
            {d.eats === 'yes' && (s.kinds.length ? <Chips label="Kind of food" options={[['', 'No special kind'], ...s.kinds.map((k) => [k.id, k.name] as [string, string])]} value={d.kind} onPick={(kind) => { form.setData('kind', kind); form.clearErrors('kind'); }} error={form.errors.kind} /> : <p className="text-mute">Your hospital has written no kinds of food yet.</p>)}
            <Field label="For the kitchen" unit="the patient does not see it. Can stay empty" htmlFor="food-words" error={form.errors.words}><input id="food-words" maxLength={200} autoComplete="off" value={d.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Meal({ s, m }: { s: StayDayPage; m: MealRow }) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ key: string; dish: string; sure: boolean }>({ key: newKey(), dish: m.choice ? m.choice.dish ?? 'none' : '', sure: false });
    const eats = s.rule?.eats ?? true;
    const same = m.dishes.find((d) => d.id === form.data.dish)?.same ?? [];
    return (
        <li className="grid gap-2.5 rounded-2xl border-[1.5px] border-line p-3.5">
            <div className="flex flex-wrap items-center gap-3"><span className="min-w-40 flex-1"><b className="font-head text-lg break-words">{m.name}</b>, {m.day === s.days[0] ? 'today' : 'tomorrow'} {m.at}<span className="block break-words">{!eats ? 'Nothing by mouth' : !m.choice ? 'Not chosen' : <>{m.choice.dish === null ? 'Does not want to eat' : m.choice.name}{m.choice.mine ? ', by the patient' : ', by the ward'}{!m.choice.fits && <b className="text-bad"> Does not fit any more</b>}</>}</span></span>{s.open && eats && !open && m.dishes.length > 0 && <Button quiet className={small} aria-label={`Choose ${m.name}, ${m.day === s.days[0] ? 'today' : 'tomorrow'}`} onClick={() => setOpen(true)}>{m.choice ? 'Change' : 'Choose'}</Button>}</div>
            {open && eats && <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ key: x.key, day: m.day, meal: m.meal, dish: x.dish === 'none' ? null : x.dish || 'x', sure: x.sure }) as never); form.post(`/centre/stays/${s.id}/day/meals`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setOpen(false); form.setData('key', newKey()); } } }); }}>
                <Chips label="Dish" options={[...m.dishes.map((d) => [d.id, `${d.name} (${d.words})`] as [string, string]), ['none', 'Does not want to eat']]} value={form.data.dish} onPick={(dish) => { form.setData((x) => ({ ...x, dish, sure: false })); form.clearErrors(); }} error={(form.errors as Record<string, string | undefined>).dish} />
                {same.length > 0 && <><p className="rounded-2xl bg-[#fde7ea] p-3.5"><b>The same word stands in the allergies: {same.join(', ')}.</b></p><Tick on={form.data.sure} onFlip={() => { form.setData('sure', !form.data.sure); form.clearErrors('sure'); }}>I have asked the patient and the kitchen, and this dish is right</Tick></>}{wrong(form.errors.sure)}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" disabled={form.processing}>Save the choice</Button></div></form>}
        </li>
    );
}

/** The day of one patient, seen by the ward: what the phone shows, wishes, food and questions. */
export default function StayDay({ day: s, ...frame }: CentreFrame & { day: StayDayPage }) {
    const [does, setDoes] = useState<'' | 'line' | 'food' | string>('');
    const eats = s.rule?.eats ?? true;
    const kind = s.kinds.find((k) => k.id === s.rule?.kind)?.name;
    const shown = s.lines.filter((l) => !l.off);
    const open = s.needs.filter((n) => !n.done);
    const ended = s.needs.filter((n) => n.done);
    const back = () => setDoes('');
    return (
        <CentreShell at="beds" title="Day of the patient" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/day')}>Wishes and questions</Button><Button quiet onClick={() => router.visit(`/centre/stays/${s.id}/chart`)}>Chart and tasks</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{s.patient.name}</h2><p className="mt-1">Born {day(s.patient.birthDate)}, {s.patient.age} years old, file {s.patient.number}</p><p className="mt-1 font-head text-xl font-bold">{s.place ?? (s.open ? 'No bed' : 'This stay is over')}</p>
                <p className="mt-2 flex flex-wrap gap-1.5">{!eats && <Pill area="store" icon={Ban}>Nothing by mouth</Pill>}{kind && <Pill area="money" icon={Utensils}>{kind}</Pill>}{!s.patient.inApp && <Pill area="setup">No app: ask at the bed</Pill>}</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    {open.length > 0 && <Card area="support" title="Needs now"><ul className="grid gap-3">{open.map((n) => <NeedCard key={n.id} n={n} stay={s.id} eats={eats} />)}</ul></Card>}
                    <Card area="day" title="What the patient sees about the day" note="Only what somebody of the ward has released" action={s.open && does !== 'line' ? <Button quiet icon={Plus} className={small} onClick={() => setDoes('line')}>Write</Button> : undefined}>
                        {does === 'line' && <div className="mb-3"><Release s={s} onDone={back} /></div>}
                        {shown.length === 0 ? <p>Nothing yet. The phone says: the ward writes here what comes next.</p> : <ol className="grid gap-2.5">{sortLines(shown).map((l) => <li key={l.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-40 flex-1"><b className="font-head text-lg break-words">{l.words}</b><span className="block text-mute">{l.day === s.days[0] ? 'Today' : 'Tomorrow'}. {lineTime(l)}. Released by {l.by}</span></span>
                            {l.state !== 'done' && s.open && <span className="flex flex-wrap gap-2"><Button quiet icon={Check} className={small} aria-label={`Done: ${l.words}`} onClick={() => router.post(`/centre/stays/${s.id}/day/lines/${l.id}/done`, {}, { preserveScroll: true })}>Done</Button><Button quiet icon={X} className={small} aria-label={`Take away: ${l.words}`} onClick={() => router.post(`/centre/stays/${s.id}/day/lines/${l.id}/off`, {}, { preserveScroll: true })}>Take away</Button></span>}</li>)}</ol>}
                        {s.open && s.tasks.length > 0 && <><h3 className="mt-4 mb-2 text-lg">Tasks that the patient does not see</h3><ul className="grid gap-2">{s.tasks.map((t) => <li key={t.id} className="grid gap-2 border-b border-line pb-2 last:border-0">{does === t.id ? <Release s={s} task={t} onDone={back} /> : <span className="flex flex-wrap items-center gap-3"><span className="min-w-40 flex-1 break-words">{t.words}{t.at && <span className="block text-mute">{at(t.at)}</span>}</span><Button quiet icon={Eye} className={small} aria-label={`Tell the patient about: ${t.words}`} onClick={() => setDoes(t.id)}>Tell the patient</Button></span>}</li>)}</ul></>}
                    </Card>
                    {ended.length > 0 && <Card area="setup" title="Needs before" note="The last 24 hours"><ul className="grid gap-1.5">{ended.map((n) => <li key={n.id} className="flex flex-wrap justify-between gap-x-3 border-b border-line pb-1.5 last:border-0"><span>{needTitles[n.kind].title}</span><span className="text-mute">{n.done!.by ?? 'Taken back'}, {n.done!.at.slice(11)}</span></li>)}</ul></Card>}
                </div>
                <div className="grid gap-4">
                    <Card area="control" title="Questions for the round">{s.questions.length === 0 ? <p>No questions yet.</p> : <ul className="grid gap-3">{s.questions.map((q) => <QuestionCard key={q.id} q={q} stay={s.id} doctor={s.can.round && s.open} to="stay" />)}</ul>}</Card>
                    <Card area="money" title="Food" action={s.open && does !== 'food' ? <Button quiet className={small} onClick={() => setDoes('food')}>Change what is allowed</Button> : undefined}>
                        {does === 'food' && <div className="mb-3"><Food s={s} onDone={back} /></div>}
                        <p className={`mb-3 rounded-2xl p-3.5 text-lg ${eats ? 'bg-k-tint' : 'bg-[#fde7ea]'}`}><b>{eats ? kind ?? 'May eat, no special kind' : 'Nothing by mouth'}</b>{s.rule && <span className="block text-base text-mute">{s.rule.words && <span className="break-words">For the kitchen: {s.rule.words}. </span>}{s.rule.by}, {at(s.rule.at)}</span>}</p>
                        <p className="mb-3 rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>Allergies:</b> {allergyText(s.allergies)}{s.allergies.length === 0 ? '. Ask the patient.' : ` (${[...new Set(s.allergies.map((a) => fromWords[a.from]))].join(', ')})`}</p>
                        {s.meals.length === 0 ? <p>Your hospital has written no meals yet.</p> : <ul className="grid gap-2.5">{s.meals.map((m) => <Meal key={`${m.day}${m.meal}${m.choice?.dish ?? ''}`} s={s} m={m} />)}</ul>}
                    </Card>
                </div>
            </div>
        </CentreShell>
    );
}
