import { newKey } from '@bwm/domain/bill';
import { everyWords, lateWords, lineWords, yesWords, type DoseHow, type PlanFile, type PlanStep } from '@bwm/domain/programmes';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarPlus, Check, CircleStop, ClipboardCheck, MessageSquareText, RefreshCw, TriangleAlert } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { PlanPill, Sources } from '@/kit/plans';
import { Button, Card, Choice, Field } from '@/kit/ui';

const wrong = (text?: string) => text && <p role="alert" className="mt-1.5 font-semibold text-bad">{text}</p>;
const small = '!min-h-11 !px-3.5 !text-base';
interface DoseSaid { how: DoseHow | ''; day: string; batch: string; stock: string; why: string }

function DoneForm({ at, s, plan, today, onDone }: { at: string; s: PlanStep; plan: PlanFile; today: string; onDone: () => void }) {
    const form = useForm({ key: newKey(), day: today, words: '', because: '', doses: Object.fromEntries(s.doses.map((d) => [d.key, { how: plan.ready ? '' : 'before', day: '', batch: '', stock: '', why: '' }])) as Record<string, DoseSaid> });
    const errors = form.errors as Record<string, string | undefined>;
    const set = (key: string, part: Partial<DoseSaid>) => { form.setData('doses', { ...form.data.doses, [key]: { ...form.data.doses[key]!, ...part } }); form.clearErrors(); };
    const early = s.doses.some((d) => d.fits && !d.stop && form.data.doses[d.key]?.how === 'here');
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`${at}/done`, { preserveScroll: true, onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') onDone(); } }); }}>
            {s.doses.map((d) => {
                const said = form.data.doses[d.key]!;
                const options: [DoseHow, string][] = [['here', 'Given now'], ['before', 'Stands in the booklet'], ['not', 'Not given']];
                return (
                    <fieldset key={d.key} className="grid gap-3 rounded-2xl bg-white p-3.5">
                        <legend className="float-left mb-1 w-full font-head text-lg font-bold">{d.title}</legend>
                        {d.fits && said.how !== 'before' && <p className="clear-both flex items-start gap-2 rounded-2xl bg-[#fff1cf] p-3"><TriangleAlert size={20} aria-hidden className="mt-0.5 shrink-0" />{d.fits}</p>}
                        <div className="clear-both flex flex-wrap gap-2">{options.filter(([k]) => !(k === 'here' && d.stop)).map(([k, t]) => <button key={k} type="button" aria-label={`${d.title}: ${t}`} aria-pressed={said.how === k} className={chip(said.how === k)} onClick={() => set(d.key, { how: k })}>{t}</button>)}</div>
                        {wrong(errors[`doses.${d.key}.how`])}
                        {said.how === 'here' && plan.stock && plan.stock.length > 0 && <Field label="From the shelf" htmlFor={`${s.id}-${d.key}-stock`}><select id={`${s.id}-${d.key}-stock`} value={said.stock} onChange={(e) => set(d.key, { stock: e.target.value, batch: '' })}><option value="">Not from the shelf, I type the batch</option>{plan.stock.map((x) => <option key={x.id} value={x.id}>{x.name}, batch {x.batch}, {x.left} left</option>)}</select></Field>}
                        {said.how === 'here' && !said.stock && <Field label={`Batch of ${d.title}`} htmlFor={`${s.id}-${d.key}-batch`}><input id={`${s.id}-${d.key}-batch`} className="max-w-xs" autoComplete="off" maxLength={40} value={said.batch} onChange={(e) => set(d.key, { batch: e.target.value })} /></Field>}
                        {said.how === 'before' && <Field label={`Day of ${d.title}`} htmlFor={`${s.id}-${d.key}-day`} error={errors[`doses.${d.key}.day`]}><input id={`${s.id}-${d.key}-day`} type="date" className="max-w-xs" max={today} value={said.day} onChange={(e) => set(d.key, { day: e.target.value })} /></Field>}
                        {said.how === 'not' && <Field label="Why?" htmlFor={`${s.id}-${d.key}-why`}><select id={`${s.id}-${d.key}-why`} value={said.why} onChange={(e) => set(d.key, { why: e.target.value })}><option value="">Choose</option>{Object.entries(plan.whys).map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select></Field>}
                    </fieldset>
                );
            })}
            {early && <Field label="Why must it be today?" htmlFor={`${s.id}-because`}><input id={`${s.id}-because`} maxLength={300} autoComplete="off" value={form.data.because} onChange={(e) => form.setData('because', e.target.value)} /></Field>}
            {s.doses.length === 0 && <Field label="When was it?" htmlFor={`${s.id}-day`} error={errors.day}><input id={`${s.id}-day`} type="date" className="max-w-xs" max={today} value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors(); }} /></Field>}
            <Field label="A few words" unit="if you want" htmlFor={`${s.id}-words`} error={errors.words}><input id={`${s.id}-words`} maxLength={500} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save and sign</Button></div>
        </form>
    );
}

/** A reason, and for moving a day. */
function WhyForm({ path, button, label, withDay, onDone }: { path: string; button: string; label: string; withDay?: string; onDone: () => void }) {
    const form = useForm({ why: '', day: withDay ?? '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') onDone(); } }); }}>
            {withDay !== undefined && <Field label="New day" htmlFor="new-day" error={form.errors.day}><input id="new-day" type="date" className="max-w-xs" value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors(); }} /></Field>}
            <Field label={label} htmlFor="why" error={form.errors.why}><input id="why" maxLength={200} autoComplete="off" value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>{button}</Button></div>
        </form>
    );
}

function StopForm({ plan: p, today, onDone }: { plan: PlanFile; today: string; onDone: () => void }) {
    const form = useForm({ why: '', words: '', day: today });
    const quiet = p.stops.find((s) => s.key === form.data.why)?.quiet;
    return (
        <Card className="mt-4 max-w-4xl" title="Why does it stop?" note="Reminders stop at once">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/programmes/${p.id}/stop`, { onSuccess: () => { onDone(); window.scrollTo(0, 0); } }); }}>
                <div role="group" aria-label="Why does it stop?" className="grid gap-2.5 sm:grid-cols-2">{p.stops.map((s) => <Choice key={s.key} on={form.data.why === s.key} onPick={() => { form.setData('why', s.key); form.clearErrors(); }} title={s.title} />)}</div>
                {wrong(form.errors.why)}
                {quiet && <p className="rounded-2xl bg-k-tint p-3.5">We send no message at all, also not for a visit that is booked. Look at the booked visits yourself, and call when the time is right.</p>}
                {form.data.why === 'born' && <Field label="Day of the birth" htmlFor="born"><input id="born" type="date" className="max-w-xs" max={today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field>}
                <Field label="A few words" unit="if you want" htmlFor="stop-words" error={form.errors.words}><input id="stop-words" maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={CircleStop} disabled={form.processing}>End the programme</Button></div>
            </form>
        </Card>
    );
}

export default function Plan({ plan: p, ...frame }: CentreFrame & { plan: PlanFile }) {
    const [open, setOpen] = useState<string | null>(null);
    const [old, setOld] = useState(false);
    const [base, setBase] = useState(p.base);
    const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60_000).toISOString().slice(0, 10);
    const at = `/centre/programmes/${p.id}`;
    const on = p.state === 'on';
    const active = p.steps.filter((s) => ['due', 'late'].includes(s.state));
    const next = active[0] ?? p.steps.find((s) => s.state === 'ahead');
    const done = p.steps.filter((s) => s.state === 'done').length;
    const counted = p.steps.filter((s) => s.state !== 'gone').length;
    const close = () => setOpen(null);
    const step = (s: PlanStep): ReactNode => {
        const busy = open?.startsWith(s.id);
        return (
            <li key={s.id} className={`rounded-2xl border-[1.5px] p-3.5 ${s.id === next?.id && on ? 'border-k' : 'border-line'}`}>
                <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><h3 className="text-lg">{s.title}</h3><p className="text-mute">{s.done ? `Done on ${day(s.done)}${s.by ? ` by ${s.by}` : ''}` : s.state === 'skip' ? `Left out${s.by ? ` by ${s.by}` : ''}` : `${day(s.due)}, in time until ${day(s.late)}`}{s.every > 0 && `. ${everyWords(s.every)}`}</p></div><PlanPill state={s.state} words={s.state === 'late' ? lateWords(Math.max(1, Math.round((Date.parse(today) - Date.parse(s.late)) / 86_400_000))) : undefined} /></div>
                {s.words && <p className="mt-1.5 break-words">{s.words}</p>}
                {s.state === 'done' && s.doses.length > 0 && <ul className="mt-2 grid gap-1">{s.doses.map((d) => <li key={d.key} className="break-words"><b>{d.title}</b>: {d.how === 'here' ? `given here, batch ${d.batch}` : d.how === 'before' ? `booklet, ${d.day ? day(d.day) : ''}` : `not given. ${d.why}`}</li>)}</ul>}
                {!s.done && s.state !== 'gone' && s.state !== 'skip' && s.doses.length > 0 && !busy && <p className="mt-1.5 break-words">{s.doses.map((d) => d.title).join('; ')}</p>}
                {on && !busy && <div className="mt-3 flex flex-wrap gap-2 max-sm:*:flex-auto">
                    {['due', 'late', 'ahead'].includes(s.state) && <><Button quiet={s.id !== next?.id} icon={Check} className={small} aria-label={`Write down: ${s.title}`} onClick={() => setOpen(`${s.id} done`)}>Write down</Button><Button quiet className={small} aria-label={`Move: ${s.title}`} onClick={() => setOpen(`${s.id} move`)}>Move</Button><Button quiet className={small} aria-label={`Leave out: ${s.title}`} onClick={() => setOpen(`${s.id} skip`)}>Leave out</Button></>}
                    {['done', 'skip'].includes(s.state) && <Button quiet className={small} aria-label={`Take back: ${s.title}`} onClick={() => setOpen(`${s.id} back`)}>Take back</Button>}
                </div>}
                {open === `${s.id} done` && <DoneForm at={`${at}/steps/${s.id}`} s={s} plan={p} today={today} onDone={close} />}
                {open === `${s.id} move` && <WhyForm path={`${at}/steps/${s.id}/move`} button="Move it" label="Why?" withDay={s.due > today ? s.due : today} onDone={close} />}
                {open === `${s.id} skip` && <WhyForm path={`${at}/steps/${s.id}/skip`} button="Leave it out" label="Why is it not needed?" onDone={close} />}
                {open === `${s.id} back` && <WhyForm path={`${at}/steps/${s.id}/back`} button="Take it back" label="What was wrong?" onDone={close} />}
            </li>
        );
    };
    const past = p.steps.filter((s) => ['done', 'skip', 'gone'].includes(s.state));
    const ahead = p.steps.filter((s) => !['done', 'skip', 'gone'].includes(s.state));
    return (
        <CentreShell at="programmes" title={p.title} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/programmes')}>All</Button><Button quiet onClick={() => router.visit(`/centre/patients/${p.patient.id}`)}>File of the patient</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1">
                    <h2 className="text-3xl break-words">{p.patient.name}</h2><p className="mt-1">Born {day(p.patient.birthDate)}, file {p.patient.number}</p>
                    <p className="mt-2 text-lg">{!on ? `${p.ended?.title}${p.ended?.at ? `, ${day(p.ended.at)}` : ''}. ${p.ended?.words ?? ''}` : p.booked ? `Has a visit on ${day(p.booked)}.` : next ? `Next: ${next.title}, ${day(next.due)}` : 'Nothing is open.'}</p>
                </div>
                {on && <Button icon={CalendarPlus} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/patients/${p.patient.id}/visit`)}>Book a visit</Button>}
            </section>
            {on && p.moved && <Card area="support" className="mt-4" title="The birth date in the file has changed"><p>This programme counts from {day(p.base)}. In the file stands {day(p.moved)} now. No reminder goes out until you count again.</p><Button icon={RefreshCw} className="mt-3" onClick={() => router.post(`${at}/recount`)}>Count again</Button></Card>}
            {on && !p.ready && <Card area="control" className="mt-4" title="First the booklet"><p>Take the Road to Health booklet. Write down at each step what stands there, with its day. No reminder goes out before you finish.</p><Button icon={ClipboardCheck} className="mt-3" onClick={() => router.post(`${at}/booklet`)}>All of it is copied</Button></Card>}
            {open === 'stop' && <StopForm plan={p} today={today} onDone={close} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title="Steps" note={p.counts || p.kind === 'vaccines' ? `${done} of ${counted} done` : `${done} done`}>
                    {counted > 0 && (p.counts || p.kind === 'vaccines') && <div className="mb-4 h-3.5 overflow-hidden rounded-full bg-line" role="img" aria-label={`${done} of ${counted} done`}><div className="h-full rounded-full bg-k" style={{ width: `${(100 * done) / counted}%` }} /></div>}
                    <ol className="grid gap-2.5">{ahead.map(step)}</ol>
                    {past.length > 0 && <>{ahead.length > 0 && <Button quiet className="my-3" aria-expanded={old} onClick={() => setOld(!old)}>{old ? 'Hide' : 'Show'} what is over ({past.length})</Button>}{(old || ahead.length === 0) && <ol className="grid gap-2.5">{past.map(step)}</ol>}</>}
                </Card>
                <div className="grid gap-4">
                    <Card title="Messages and app">
                        <p>{p.remind ? (p.mayWrite ? 'Reminders go to the phone in the file.' : 'Reminders are on, but the file has no phone number or no yes to reminders. Somebody has to call.') : 'No reminders.'} {p.inApp ? 'It stands in the app of the patient.' : 'It does not stand in the app.'}</p>
                        {on && <div className="mt-3 flex flex-wrap gap-2"><Button quiet icon={MessageSquareText} className={small} onClick={() => router.post(`${at}/phone`, { remind: !p.remind, in_app: p.inApp }, { preserveScroll: true })}>{p.remind ? 'Turn reminders off' : 'Turn reminders on'}</Button><Button quiet className={small} onClick={() => router.post(`${at}/phone`, { remind: p.remind, in_app: !p.inApp }, { preserveScroll: true })}>{p.inApp ? 'Take it out of the app' : 'Show it in the app'}</Button></div>}
                    </Card>
                    <Card title="About this programme">
                        <dl className="mb-3 grid gap-2"><div><dt className="text-mute">{p.baseTitle}</dt><dd className="font-semibold">{day(p.base)}</dd></div><div><dt className="text-mute">Who said yes</dt><dd className="font-semibold break-words">{yesWords[p.agreed.by]}{p.agreed.because && `. ${p.agreed.because}`}</dd></div></dl>
                        {on && p.counts && (open === 'base' ? <div className="mb-3 grid gap-3 rounded-2xl bg-k-tint p-3.5"><Field label={p.baseTitle} htmlFor="new-base"><input id="new-base" type="date" value={base} onChange={(e) => setBase(e.target.value)} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={close}>Back</Button><Button onClick={() => router.post(`${at}/recount`, { base }, { onSuccess: close })}>Count again</Button></div></div> : <Button quiet icon={RefreshCw} className={`mb-3 ${small}`} onClick={() => setOpen('base')}>Change the day</Button>)}
                        <p className="mb-3">{p.about}</p><Sources sources={p.sources} version={p.version} approved={p.approved} />
                        {on && <Button quiet icon={CircleStop} className="mt-3" onClick={() => { setOpen('stop'); window.scrollTo(0, 0); }}>End the programme</Button>}
                    </Card>
                    <Card title="What happened" note="Nobody can change these lines"><ul className="grid gap-2">{p.lines.map((l) => <li key={l.id} className="border-b border-line pb-2 last:border-0"><b>{lineWords[l.kind] ?? l.kind}</b>{l.words && `: ${l.words}`}<span className="block text-mute">{day(l.at.slice(0, 10))}, {l.at.slice(11)}, {l.by}</span></li>)}</ul></Card>
                </div>
            </div>
        </CentreShell>
    );
}
