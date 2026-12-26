import { say as sayIt, say, t as tr } from '@bwm/domain/words';
import { newKey } from '@bwm/domain/bill';
import { doneOf, homeRules, homeTimes, listWords, weekdays, whenWords, type HomeList, type HomePage, type HomeRow, type HomeTime, type TaskSaid } from '@bwm/domain/home-care';
import { router, useForm } from '@inertiajs/react';
import { Check, CircleStop, HandHeart, Pencil, Phone, Pill as PillIcon, Plus, ShieldCheck, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import { ColumnChart, ChartCard } from '@/kit/charts';
import { day } from '@/kit/money';
import { MyShell, shortDay } from '@/kit/MyShell';
import { chip } from '@/kit/passport';
import { Button, Card, Field, Pill } from '@/kit/ui';

const wrong = (text?: string) => text && <p role="alert" className="mt-1.5 font-semibold text-bad">{text}</p>;
const empty: TaskSaid = { what: '', medicine: false, times: ['morning'], days: [] };
const small = '!min-h-11 !px-3.5 !text-base';
const plus = (iso: string, days: number) => { const d = new Date(`${iso}T12:00:00Z`); d.setUTCDate(d.getUTCDate() + days); return d.toISOString().slice(0, 10); };

/** A new list, or an old one that changes. */
function ListForm({ home: h, list, onDone }: { home: HomePage; list: HomeList | null; onDone: () => void }) {
    const form = useForm({ person: h.people[0]?.id ?? '', name: '', phone: '', call_name: '', call_phone: '', until: list?.until ?? plus(h.today, 30), asked: false, tasks: list ? list.tasks.map(({ id: _, ...t }) => t) : [empty] });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const who = h.people.find((p) => p.id === (list?.personId ?? d.person));
    const task = (i: number, part: Partial<TaskSaid>) => { form.setData('tasks', d.tasks.map((t, j) => (j === i ? { ...t, ...part } : t))); form.clearErrors(); };
    const text = (key: 'name' | 'phone' | 'call_name' | 'call_phone', type = 'text') => ({ id: key, type, autoComplete: 'off', maxLength: 80, value: d[key], onChange: (e: { target: { value: string } }) => { form.setData(key, e.target.value); form.clearErrors(key); } });
    const add = (t: TaskSaid) => form.setData('tasks', [...d.tasks.filter((x) => x.what.trim() !== ''), t]);
    const send = () => { const options = { preserveState: true, onSuccess: (p: { props: Record<string, unknown> }) => { window.scrollTo(0, 0); if ((p.props.message as { kind?: string } | null)?.kind === 'done') onDone(); } }; if (list) form.put(`/me/home/${list.id}`, options); else form.post('/me/home', options); };
    return (
        <Card className="mt-4 max-w-4xl" title={list ? tr`The list of ${list.helper?.name}` : tr`A list for who helps`} note={tr`Your words. Who helps sees only this`}>
            <form noValidate className="grid gap-5" onSubmit={(e) => { e.preventDefault(); send(); }}>
                {!list && <>
                    <fieldset><legend className="mb-1.5 font-semibold">{tr`Who gets help?`}</legend><div className="flex flex-wrap gap-2">{h.people.map((p) => <button key={p.id} type="button" aria-pressed={d.person === p.id} className={chip(d.person === p.id)} onClick={() => { form.setData('person', p.id); form.clearErrors(); }}>{p.name}</button>)}</div>{wrong(errors.person)}</fieldset>
                    {who?.otherAdult && <label className="flex min-h-11 items-center gap-3 rounded-2xl bg-k-tint p-3.5 font-normal"><input type="checkbox" className="!size-6 shrink-0" checked={d.asked} onChange={(e) => form.setData('asked', e.target.checked)} /><b>{tr`I asked ${who.name}, and the answer was yes`}</b></label>}
                    <div className="grid gap-4 sm:grid-cols-2"><Field label={tr`Name of who helps`} htmlFor="name" error={errors.name}><input {...text('name')} /></Field><Field label={tr`Phone of who helps`} htmlFor="phone" error={errors.phone}><input {...text('phone', 'tel')} /></Field><Field label={tr`Call this person if something is wrong`} htmlFor="call_name" error={errors.call_name}><input {...text('call_name')} placeholder={tr`For example: daughter Zanele`} /></Field><Field label={tr`Phone number to call`} htmlFor="call_phone" error={errors.call_phone}><input {...text('call_phone', 'tel')} /></Field></div>
                </>}
                <div className="grid gap-3"><h3 className="text-xl">{tr`What to do`}</h3>
                    {d.tasks.map((t, i) => (
                        <fieldset key={i} className="grid gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><legend className="sr-only">{tr`Number ${i + 1}`}</legend>
                            <div className="flex items-end gap-2"><div className="min-w-0 flex-1"><Field label={tr`Number ${i + 1}`} htmlFor={`what-${i}`} error={errors[`tasks.${i}.what`]}><input id={`what-${i}`} maxLength={160} autoComplete="off" value={t.what} onChange={(e) => task(i, { what: e.target.value })} placeholder={tr`For example: walk to the gate`} /></Field></div>{d.tasks.length > 1 && <button type="button" aria-label={tr`Take number ${i + 1} away`} className="grid size-12 shrink-0 place-items-center rounded-xl hover:bg-k-tint" onClick={() => form.setData('tasks', d.tasks.filter((_, j) => j !== i))}><Trash2 size={20} aria-hidden /></button>}</div>
                            <div><div role="group" aria-label={tr`When, number ${i + 1}`} className="flex flex-wrap gap-2">{(Object.keys(homeTimes) as HomeTime[]).map((k) => <button key={k} type="button" aria-label={tr`Number ${i + 1}: ${sayIt(homeTimes[k])}`} aria-pressed={t.times.includes(k)} className={chip(t.times.includes(k))} onClick={() => task(i, { times: t.times.includes(k) ? t.times.filter((x) => x !== k) : [...t.times, k] })}>{sayIt(homeTimes[k])}</button>)}</div>{wrong(errors[`tasks.${i}.times`])}</div>
                            <div role="group" aria-label={tr`Days, number ${i + 1}`} className="flex flex-wrap gap-1.5"><button type="button" aria-label={tr`Number ${i + 1}: each day`} aria-pressed={t.days.length === 0} className={chip(t.days.length === 0)} onClick={() => task(i, { days: [] })}>{tr`Each day`}</button>{weekdays.map((w, j) => <button key={w} type="button" aria-label={tr`Number ${i + 1}: ${w}`} aria-pressed={t.days.includes(j + 1)} className={chip(t.days.includes(j + 1))} onClick={() => task(i, { days: t.days.includes(j + 1) ? t.days.filter((x) => x !== j + 1) : [...t.days, j + 1].sort() })}>{w}</button>)}</div>
                        </fieldset>
                    ))}
                    {wrong(errors.tasks)}
                    {d.tasks.length < homeRules.mostTasks && <div className="flex flex-wrap gap-2"><Button quiet icon={Plus} className={small} onClick={() => form.setData('tasks', [...d.tasks, empty])}>{tr`One more`}</Button>{who?.medicines.filter((m) => !d.tasks.some((t) => t.what === m)).map((m) => <Button key={m} quiet icon={PillIcon} className={small} onClick={() => add({ ...empty, what: m.slice(0, 160), medicine: true })}>{m}</Button>)}</div>}
                    <p className="text-mute">{tr`For a medicine, copy the words from the box. We change nothing and check nothing.`}</p>
                </div>
                <Field label={tr`Last day`} htmlFor="until" error={errors.until}><input id="until" type="date" className="max-w-xs" min={h.today} max={plus(h.today, h.mostDays)} value={d.until} onChange={(e) => form.setData('until', e.target.value)} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>{tr`Back`}</Button><Button type="submit" icon={Check} disabled={form.processing}>{list ? tr`Save the list` : tr`Give the list`}</Button></div>
            </form>
        </Card>
    );
}

/** One line of today, for who helps. */
function TickLine({ list, r, on }: { list: string; r: HomeRow; on: string }) {
    const [noting, setNoting] = useState(false);
    const [note, setNote] = useState('');
    const say = (state: 'done' | 'not') => router.post(`/me/home/${list}/ticks`, { task: r.task, day: on, time: r.time, state, note, key: newKey(), at: new Date().toISOString() }, { preserveScroll: true, onSuccess: () => { setNoting(false); setNote(''); } });
    const name = `${r.what}, ${sayIt(homeTimes[r.time]).toLowerCase()}`;
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5">
            <div className="flex flex-wrap items-center gap-3"><span className="min-w-40 flex-1"><b className="block font-head text-lg break-words">{r.what}</b><span className="text-mute">{sayIt(homeTimes[r.time])}{r.state && `. ${r.state === 'done' ? tr`Done` : tr`Not done`}${r.at ? tr` at ${r.at}` : ''}`}</span>{r.note && <span className="block break-words">{r.note}</span>}</span>
                {!noting && <span className="flex flex-wrap gap-2">{r.state !== 'done' && <Button icon={Check} className={small} aria-label={tr`Done: ${name}`} onClick={() => say('done')}>{tr`Done`}</Button>}<Button quiet className={small} aria-label={tr`Note or not done: ${name}`} onClick={() => setNoting(true)}>{r.state ? tr`Change` : tr`Note`}</Button></span>}</div>
            {noting && <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5"><Field label={tr`A short note`} unit={tr`if you want`} htmlFor={`note-${r.task}-${r.time}`}><input id={`note-${r.task}-${r.time}`} maxLength={300} autoComplete="off" value={note} onChange={(e) => setNote(e.target.value)} /></Field><div className="flex flex-wrap gap-2"><Button icon={Check} className={small} onClick={() => say('done')}>{tr`It is done`}</Button><Button quiet icon={X} className={small} onClick={() => say('not')}>{tr`It was not done`}</Button><Button quiet className={small} onClick={() => setNoting(false)}>{tr`Back`}</Button></div></div>}
        </li>
    );
}

function Helping({ list: l, home }: { list: HomeList; home: HomePage }) {
    const [sure, setSure] = useState(false);
    const today = l.days[0];
    const n = doneOf(today);
    if (l.state === 'asked') return <Card area="day" className="mt-4" title={tr`${l.person} asks for your help at home`} note={tr`Until ${day(l.until)}`}><p>{tr`You get a list for each day. You see nothing else of ${l.person}: no illness, no papers, no visits. You can stop at any time.`}</p><div className="mt-3 flex flex-wrap gap-2.5"><Button icon={HandHeart} onClick={() => router.post(`/me/home/${l.id}/yes`)}>{tr`Yes, I help`}</Button><Button quiet onClick={() => router.post(`/me/home/${l.id}/no`)}>{tr`No, thank you`}</Button></div></Card>;
    return (
        <Card area="money" className="mt-4" title={tr`Today with ${l.person}`} note={tr`${n.done} of ${n.all} done. The list runs until ${day(l.until)}`}>
            <div className="mb-4 rounded-2xl bg-[#fde7ea] p-3.5"><b>{tr`Breathes badly, does not wake up, falls, has strong pain, or you are not sure?`}</b>{' '}{tr`Call now:`}{' '}{home.emergency.map((e) => <a key={e.number} href={`tel:${e.number}`} className="mr-4 inline-flex min-h-11 items-center gap-1.5 font-bold underline underline-offset-4">{e.title} {e.number}</a>)}{l.call && <span className="block">{tr`Then call ${l.call.name}:`}{' '}<a href={`tel:${l.call.phone}`} className="inline-flex min-h-11 items-center gap-1.5 font-bold underline underline-offset-4"><Phone size={18} aria-hidden />{l.call.phone}</a></span>}</div>
            {n.all === 0 ? <p>{tr`Nothing stands here for today.`}</p> : <ul className="grid gap-2.5">{today!.rows.map((r) => <TickLine key={r.task + r.time} list={l.id} r={r} on={today!.day} />)}</ul>}
            {sure ? <div className="mt-4 rounded-2xl bg-k-tint p-3.5"><p>{tr`The family sees that you stopped. Tell them too, so nobody waits.`}</p><div className="mt-3 flex flex-wrap gap-2.5"><Button quiet onClick={() => setSure(false)}>{tr`Go on helping`}</Button><Button icon={CircleStop} onClick={() => router.post(`/me/home/${l.id}/stop`)}>{tr`Yes, I stop`}</Button></div></div> : <Button quiet className={`mt-4 ${small}`} onClick={() => setSure(true)}>{tr`I cannot help any more`}</Button>}
        </Card>
    );
}

function Given({ list: l, onChange }: { list: HomeList; onChange: () => void }) {
    const [sure, setSure] = useState(false);
    const [all, setAll] = useState(false);
    const on = ['asked', 'on'].includes(l.state);
    const today = doneOf(l.days[0]);
    const days = [...l.days].reverse();
    const labels = days.map((d) => shortDay(d.day).slice(0, 3));
    const count = (state: 'done' | 'open') => days.map((d) => d.rows.filter((r) => (r.state === 'done') === (state === 'done')).length);
    const notes = l.days.flatMap((d) => d.rows.filter((r) => r.note || r.state === 'not').map((r) => ({ d, r })));
    return (
        <Card title={tr`${l.helper?.name} helps ${l.person}`} note={tr`Until ${day(l.until)}${l.looked ? tr`. Looked at it on ${day(l.looked)}` : ''}`} action={<Pill area={l.state === 'on' ? 'money' : l.state === 'asked' ? 'day' : 'setup'}>{say(listWords[l.state])}</Pill>}>
            {l.state === 'on' && <p className="mb-3 text-lg"><b>{tr`Today: ${today.done} of ${today.all} done`}</b></p>}
            {l.state === 'on' && days.length > 1 && <ChartCard className="mb-4" title={tr`Last 7 days`} note={tr`Things on the list`} labels={labels} series={[{ name: tr`Done`, values: count('done') }, { name: tr`Open`, values: count('open') }]}><ColumnChart label={tr`Done and open per day`} labels={labels} series={[{ name: tr`Done`, values: count('done') }, { name: tr`Open`, values: count('open') }]} /></ChartCard>}
            {notes.length > 0 && <div className="mb-3"><b>{tr`Notes`}</b><ul className="grid gap-1.5">{notes.slice(0, 8).map(({ d, r }) => <li key={d.day + r.task + r.time} className="break-words"><span className="text-mute">{shortDay(d.day)}, {sayIt(homeTimes[r.time]).toLowerCase()}: </span>{r.what}. {r.state === 'not' ? tr`Not done. ` : ''}{r.note}</li>)}</ul></div>}
            {all && <ul className="mb-3 grid gap-1.5">{l.tasks.map((t) => <li key={t.id} className="break-words"><b>{t.what}</b>, {whenWords(t).toLowerCase()}</li>)}</ul>}
            {on && (sure ? <div className="rounded-2xl bg-k-tint p-3.5"><p>{tr`${l.helper?.name} sees nothing any more, from this moment.`}</p><div className="mt-3 flex flex-wrap gap-2.5"><Button quiet onClick={() => setSure(false)}>{tr`Keep it`}</Button><Button icon={CircleStop} onClick={() => router.post(`/me/home/${l.id}/stop`)}>{tr`Yes, close it`}</Button></div></div>
                : <div className="flex flex-wrap gap-2"><Button quiet className={small} aria-expanded={all} onClick={() => setAll(!all)}>{all ? tr`Hide the list` : tr`See the list`}</Button><Button quiet icon={Pencil} className={small} aria-label={tr`Change the list of ${l.helper?.name}`} onClick={onChange}>{tr`Change`}</Button><Button quiet icon={CircleStop} className={small} aria-label={tr`Close the list of ${l.helper?.name}`} onClick={() => setSure(true)}>{tr`Close it`}</Button></div>)}
        </Card>
    );
}

/** Lists that I gave, and lists of people whom I help. */
export default function HomeCare({ home: h }: { home: HomePage }) {
    const [form, setForm] = useState<HomeList | 'new' | null>(null);
    const helps = h.helping.length > 0;
    return (
        <MyShell at="home" title={tr`Help at home`} under={tr`A list for each day`}>
            {h.helping.map((l) => <Helping key={l.id} list={l} home={h} />)}
            {(h.may || h.given.length > 0 || !helps) && <section className={`hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7 ${helps ? 'mt-4' : ''}`}>
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{h.may ? tr`Does somebody help you?` : tr`Your centre does not have this yet`}</h2><p className="mt-1 text-lg">{h.may ? tr`Give a neighbour, a child or a carer a list for each day. You see what is done.` : tr`Ask there. When somebody gives you a list, it stands here.`}</p></div>
                {h.may && form !== 'new' && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setForm('new')}>{tr`Make a list`}</Button>}
            </section>}
            {form && <ListForm key={form === 'new' ? 'new' : form.id} home={h} list={form === 'new' ? null : form} onDone={() => setForm(null)} />}
            {h.given.length > 0 && <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">{h.given.map((l) => <Given key={l.id} list={l} onChange={() => { setForm(l); window.scrollTo(0, 0); }} />)}</div>}
            <p className="mt-5 flex items-start gap-2 text-mute"><ShieldCheck size={20} aria-hidden className="mt-0.5 shrink-0" />{tr`Who helps sees the list, the first name and whom to call. Nothing from your doctor.`}</p>
        </MyShell>
    );
}
