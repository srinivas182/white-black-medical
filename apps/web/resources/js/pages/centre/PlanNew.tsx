import { everyWords, yesWords, type PlanForm } from '@bwm/domain/programmes';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarHeart, Check } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { PlanPill, Sources } from '@/kit/plans';
import { Button, Card, Choice, Field } from '@/kit/ui';

/** Put a patient on a programme. */
export default function PlanNew({ form: f, kind, day: on, ...frame }: CentreFrame & { form: PlanForm; kind: string; day: string }) {
    const p = f.patient;
    const free = f.kinds.filter((k) => !f.on.includes(k.key));
    const first = free.find((k) => k.key === kind);
    const form = useForm({ kind: first?.key ?? '', base: on, months: Object.fromEntries((first?.tasks ?? []).map((t) => [t.key, t.first])) as Record<string, number>, by: f.young ? 'parent' : 'patient', because: '', agreed: false, remind: first?.remind ?? false, in_app: first?.app ?? false });
    const d = form.data;
    const about = free.find((k) => k.key === d.kind);
    const pick = (key: string) => { const k = free.find((x) => x.key === key)!; form.setData((old) => ({ ...old, kind: key, remind: k.remind, in_app: k.app, months: Object.fromEntries(k.tasks.map((t) => [t.key, t.first])) })); form.clearErrors(); };
    const wrong = (text?: string) => text && <p role="alert" className="mt-1.5 font-semibold text-bad">{text}</p>;
    const tick = 'flex min-h-11 items-center gap-3 rounded-2xl bg-k-tint p-3.5 font-normal';
    return (
        <CentreShell at="programmes" title="Care programmes" frame={frame}>
            <Button quiet icon={ArrowLeft} className="mb-4" onClick={() => router.visit(`/centre/patients/${p.id}`)}>Back to the file</Button>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.name}</h2><p className="mt-1 text-lg">Born {day(p.birthDate)}, {p.age} {p.age === 1 ? 'year' : 'years'} old, file {p.number}</p></section>
            {f.plans.length > 0 && <Card className="mt-4" title="Programmes of this patient"><ul className="grid gap-2.5 sm:grid-cols-2">{f.plans.map((x) => <li key={x.id}><button type="button" data-area={x.area} aria-label={`Open ${x.title}`} onClick={() => router.visit(`/centre/programmes/${x.id}`)} className="flex min-h-16 w-full flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5 text-left hover:border-k-light"><span className="min-w-0 flex-1"><b className="block font-head text-lg">{x.title}</b>{x.next && x.state !== 'ended' && <span className="text-mute">Next: {day(x.next)}</span>}</span><PlanPill state={x.state} /></button></li>)}</ul></Card>}
            {free.length === 0 ? <Card className="mt-4" title="Nothing to add"><p>No other programme fits the age and sex in the file.</p></Card> : (
                <Card className="mt-4 max-w-4xl" title="Put on a programme">
                    <form noValidate className="grid gap-5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/programmes/new/${p.id}`); }}>
                        <div><div role="group" aria-label="Which programme?" className="grid gap-2.5 sm:grid-cols-2">{free.map((k) => <Choice key={k.key} on={d.kind === k.key} onPick={() => pick(k.key)} title={k.title} icon={CalendarHeart} area={k.area} />)}</div>{wrong(form.errors.kind)}</div>
                        {about && <>
                            <p>{about.about}</p>
                            {['pregnancy', 'afterbirth'].includes(about.key) && <Field label={about.base} htmlFor="base" error={form.errors.base}><input id="base" type="date" className="max-w-xs" value={d.base} onChange={(e) => { form.setData('base', e.target.value); form.clearErrors('base'); }} /></Field>}
                            {about.key === 'vaccines' && <p className="rounded-2xl bg-k-tint p-3.5">It counts from <b>{day(p.birthDate)}</b>. Compare this day with the booklet now.</p>}
                            {about.tasks.map((t) => <fieldset key={t.key}><legend className="mb-1.5 font-semibold">{t.title}</legend><div className="flex flex-wrap gap-2">{t.months.map((m) => <button key={m} type="button" aria-pressed={d.months[t.key] === m} className={chip(d.months[t.key] === m)} onClick={() => form.setData('months', { ...d.months, [t.key]: m })}>{everyWords(m)}</button>)}</div></fieldset>)}
                            <fieldset><legend className="mb-1.5 font-semibold">Who said yes?</legend><div className="flex flex-wrap gap-2">{(Object.keys(yesWords) as (keyof typeof yesWords)[]).filter((k) => !(f.young && k === 'patient')).map((k) => <button key={k} type="button" aria-pressed={d.by === k} className={chip(d.by === k)} onClick={() => form.setData('by', k)}>{yesWords[k]}</button>)}</div>{wrong(form.errors.by)}</fieldset>
                            {!f.young && d.by !== 'patient' && <Field label="Why not the patient?" htmlFor="because" error={form.errors.because}><input id="because" maxLength={200} autoComplete="off" value={d.because} onChange={(e) => form.setData('because', e.target.value)} /></Field>}
                            <div><label className={tick}><input type="checkbox" className="!size-6 shrink-0" checked={d.agreed} onChange={(e) => { form.setData('agreed', e.target.checked); form.clearErrors('agreed'); }} /><b>I asked, and the answer was yes</b></label>{wrong(form.errors.agreed)}</div>
                            <label className={tick}><input type="checkbox" className="!size-6 shrink-0" checked={d.remind} onChange={(e) => form.setData('remind', e.target.checked)} /><span><b className="block">Send reminders to {p.phone ?? 'the phone in the file'}</b>Ask who else reads this phone. The message says only that it is time for a visit.</span></label>
                            <label className={tick}><input type="checkbox" className="!size-6 shrink-0" checked={d.in_app} onChange={(e) => form.setData('in_app', e.target.checked)} /><span><b className="block">Show it in the app of the patient</b>Others in the family may use the same phone number.</span></label>
                            <Sources sources={about.sources} version={f.version} approved={f.approved} />
                            <Button type="submit" icon={Check} className="sm:justify-self-start" disabled={form.processing}>Begin the programme</Button>
                        </>}
                    </form>
                </Card>
            )}
        </CentreShell>
    );
}
