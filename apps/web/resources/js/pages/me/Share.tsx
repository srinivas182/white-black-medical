import { t } from '@bwm/domain/words';
import { shareHours, shareRules, spoken, type NewShare, type ShareLine, type SharePage, type SharePart } from '@bwm/domain/share';
import { router, useForm } from '@inertiajs/react';
import { Check, Eye, FileText, Hand, HeartPulse, Hourglass, KeyRound, LockKeyhole, NotebookPen, Pill, ShieldCheck, Stethoscope, Syringe, X, type LucideIcon } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { MyShell } from '@/kit/MyShell';
import { chip } from '@/kit/passport';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill as Mark } from '@/kit/ui';

const icons: Record<SharePart, LucideIcon> = { basics: Pill, visits: Stethoscope, vitals: HeartPulse, treatments: Syringe, notes: NotebookPen, papers: FileText };

function Tick({ on, onTurn, children }: { on: boolean; onTurn: () => void; children: ReactNode }) {
    return <button type="button" role="checkbox" aria-checked={on} onClick={onTurn} className={`flex min-h-14 w-full items-center gap-3 rounded-2xl border-2 p-3 text-left font-semibold ${on ? 'border-k bg-k-tint' : 'border-line'}`}><span className={`grid size-7 shrink-0 place-items-center rounded-lg border-2 ${on ? 'border-k bg-k text-white' : 'border-[#8b94a8]'}`}>{on && <Check size={18} aria-hidden />}</span>{children}</button>;
}

function Choose({ people, question, onBack }: { people: SharePage['people']; question?: ShareLine; onBack: () => void }) {
    const form = useForm<NewShare>({ who: question?.person ?? people[0]!.id, shows: Object.keys(shareRules.shows) as SharePart[], hides: [], hours: 1, agreed: false, question: question?.id ?? null });
    const d = form.data;
    const who = people.find((p) => p.id === d.who) ?? people[0]!;
    const turn = <T extends string>(list: T[], one: T): T[] => (list.includes(one) ? list.filter((x) => x !== one) : [...list, one]);
    return (
        <Card title={question ? t`${question.centre} asks` : t`Share your passport`} note={question ? `${question.by}: ${question.reason}` : t`You choose. Then you get a code for your doctor.`} className="lg:p-7">
            <form noValidate className="grid gap-6" onSubmit={(e) => { e.preventDefault(); form.post('/me/share', { onSuccess: () => { onBack(); window.scrollTo(0, 0); } }); }}>
                {!question && people.length > 1 && <fieldset><legend className="mb-2 font-semibold">{t`Whose passport?`}</legend><div className="flex flex-wrap gap-2">{people.map((p) => <button key={p.id} type="button" aria-pressed={p.id === d.who} onClick={() => form.setData({ ...d, who: p.id, hides: [], agreed: false })} className={chip(p.id === d.who)}>{p.name}</button>)}</div></fieldset>}
                <fieldset><legend className="mb-2 font-semibold">{t`What may the doctor read?`}</legend>
                    <div className="grid gap-2.5 sm:grid-cols-2">{(Object.keys(shareRules.shows) as SharePart[]).map((k) => { const Icon = icons[k]; return <Tick key={k} on={d.shows.includes(k)} onTurn={() => { form.setData('shows', turn(d.shows, k)); form.clearErrors('shows'); }}><Icon size={21} aria-hidden className="shrink-0 text-k" />{shareRules.shows[k]}</Tick>; })}</div>
                    {!d.shows.includes('basics') && <p className="mt-2.5 rounded-2xl bg-[#fff1cf] p-3.5">{t`Without your allergies a doctor can give you something that hurts you. Tell them yourself.`}</p>}
                    {form.errors.shows && <p role="alert" className="mt-2 font-semibold text-bad">{form.errors.shows}</p>}
                </fieldset>
                {who.centres.length > 0 && <fieldset><legend className="mb-1 font-semibold">{t`From which centres?`}</legend><p className="mb-2 text-mute">{t`Take one out, and the doctor does not see that something is missing.`}</p><div className="grid gap-2.5 sm:grid-cols-2">{who.centres.map((c) => <Tick key={c.id} on={!d.hides.includes(c.id)} onTurn={() => form.setData('hides', turn(d.hides, c.id))}><span className="min-w-0 break-words">{c.name}</span></Tick>)}</div></fieldset>}
                <fieldset><legend className="mb-2 font-semibold">{t`For how long?`}</legend><div className="flex flex-wrap gap-2">{shareHours.map((h) => <button key={h.hours} type="button" aria-pressed={d.hours === h.hours} onClick={() => form.setData('hours', h.hours)} className={chip(d.hours === h.hours)}>{h.words}</button>)}</div><p className="mt-2 text-mute">{t`Then it closes by itself. You can stop it earlier.`}</p></fieldset>
                {who.private && <p className="rounded-2xl bg-k-tint p-3.5">{t`Only what you wrote about ${who.name} is shared. What a centre wrote stays private.`}</p>}
                {who.adult && <Tick on={d.agreed} onTurn={() => form.setData('agreed', !d.agreed)}>{t`${who.name} is an adult. I asked, and ${who.name} says yes.`}</Tick>}
                <div className="flex flex-wrap gap-2.5"><Button quiet className="min-h-14 max-sm:w-full" onClick={onBack}>{t`Back`}</Button><Button type="submit" icon={KeyRound} className="min-h-14 flex-1 max-sm:w-full" disabled={form.processing}>{t`Make the code`}</Button></div>
            </form>
        </Card>
    );
}

function One({ s }: { s: ShareLine }) {
    const ready = s.state === 'ready';
    return (
        <li className="grid gap-3 rounded-2xl border-[1.5px] border-line p-4">
            <div className="flex flex-wrap items-start justify-between gap-2"><span className="min-w-0"><b className="font-head text-lg break-words">{s.centre ?? t`Whoever has your code`}</b><span className="block">{s.who}: {s.shows.join(', ')}</span>{s.hides.length > 0 && <span className="block text-mute">{t`Not from ${s.hides.join(', ')}`}</span>}<span className="block text-mute">{ready ? t`The code works until` : t`${s.by} opened it. Open until`} {s.until}</span></span>{ready ? <Mark area="day" icon={Hourglass}>{t`Code not used yet`}</Mark> : <Mark area="money" icon={Eye}>{t`Open now`}</Mark>}</div>
            {!ready && <Looks s={s} />}
            <Button icon={X} onClick={() => router.post(`/me/share/${s.id}/stop`)}>{ready ? t`Take the code back` : t`Stop it now`}</Button>
        </li>
    );
}
function Looks({ s }: { s: ShareLine }) {
    return <div><p className="font-semibold">{t`Who looked`}</p>{s.looks.length === 0 ? <p>{t`Nobody yet.`}</p> : <ul>{s.looks.map((l) => <li key={l.id} className="flex flex-wrap justify-between gap-x-4 border-b border-line py-1.5 last:border-0"><span>{l.name}</span><span className="text-mute">{l.at}</span></li>)}</ul>}</div>;
}

export default function Share({ people, asked, open, old, looks, code }: SharePage) {
    const [form, setForm] = useState<ShareLine | 'new' | null>(null);
    const [seen, setSeen] = useState<string | null>(null);
    const running = open.filter((s) => s.state === 'open');
    if (people.length === 0) return <MyShell at="passport" title={t`Share`} under={t`First step`}><section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{t`First tell us who you are`}</h2><Button className="mt-4 max-sm:w-full" onClick={() => router.visit('/me?add')}>{t`Start`}</Button></section></MyShell>;
    return (
        <MyShell at="passport" title={t`Share`} under={t`You decide`}>
            {code && (
                <section aria-label={t`Your code`} className="hero mb-4 rounded-3xl p-5 text-center lg:p-8">
                    <h2 className="text-2xl">{t`Tell this code to your doctor`}</h2>
                    <p data-testid="share-code" className="my-3 font-head text-5xl font-bold tracking-wide tabular-nums sm:text-7xl">{spoken(code)}</p>
                    <p className="text-lg">{t`It works once, for ${shareRules.minutes} minutes. Only tell it to somebody who gives you care now. We never ask you for it.`}</p>
                </section>
            )}
            {form ? <Choose key={typeof form === 'string' ? form : form.id} people={people} question={typeof form === 'string' ? undefined : form} onBack={() => setForm(null)} /> : (
                <>
                    {asked.map((s) => (
                        <section key={s.id} aria-label={t`${s.centre} asks`} className="mb-4 flex flex-wrap items-center gap-4 rounded-3xl bg-[#fff1cf] p-5">
                            <span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-warn text-ink"><Hand size={26} aria-hidden /></span>
                            <div className="min-w-56 flex-1"><h2 className="text-2xl break-words">{t`${s.centre} asks for the passport of ${s.who}`}</h2><p className="mt-1">{t`${s.by}: ${s.reason}. A no is fine. Your care stays the same.`}</p></div>
                            <div className="flex flex-wrap gap-2.5 max-sm:w-full"><Button quiet icon={X} onClick={() => router.post(`/me/share/${s.id}/no`)}>{t`Say no`}</Button><Button icon={Check} className="flex-1" onClick={() => setForm(s)}>{t`Choose what to share`}</Button></div>
                        </section>
                    ))}
                    {!code && asked.length === 0 && <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl lg:text-4xl">{t`Show a doctor your story`}</h2><p className="mt-1.5 text-lg">{t`You choose what and for how long. You see who looked.`}</p></div><Button icon={KeyRound} className="min-h-14 max-sm:w-full" onClick={() => setForm('new')}>{t`Share my passport`}</Button></section>}
                    <Tiles tiles={[
                        { area: 'money', icon: ShieldCheck, value: String(running.length), label: t`Open now`, note: running.length ? t`You can stop it` : t`Nobody can look` },
                        { area: 'day', icon: Hand, value: String(asked.length), label: t`Ask you`, note: t`Goes away after a day` },
                        { area: 'centres', icon: Eye, value: String(looks), label: t`Looks`, note: t`In 30 days` },
                        { area: 'control', icon: LockKeyhole, value: String(old.length), label: t`Closed`, note: t`Ended or said no` },
                    ]} />
                    <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                        <Card title={t`Who can read it now`}>{open.length === 0 ? <p>{t`Nobody. Your passport is closed.`}</p> : <ul className="grid gap-3">{open.map((s) => <One key={s.id} s={s} />)}</ul>}{(code || asked.length > 0) && <Button quiet className="mt-4 w-full" onClick={() => setForm('new')}>{t`Share with somebody else`}</Button>}</Card>
                        <Card title={t`Before`} note={t`Who could read it, and who looked`}>
                            {old.length === 0 && <p>{t`Nothing yet.`}</p>}
                            <ul className="grid gap-2.5">{old.map((s) => (
                                <li key={s.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><b className="font-head text-lg break-words">{s.centre ?? t`Code not used`}</b><span className="block text-mute">{s.who}, {s.at}. {s.state === 'refused' ? t`You said no` : s.looks.length === 1 ? t`1 look` : t`${s.looks.length} looks`}</span>
                                    {s.looks.length > 0 && (seen === s.id ? <Looks s={s} /> : <Button quiet className="mt-2 !min-h-11" aria-label={t`Who looked at ${s.centre}, ${s.at}`} onClick={() => setSeen(s.id)}>{t`Who looked`}</Button>)}</li>
                            ))}</ul>
                        </Card>
                    </div>
                    <div className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e8ecff] p-4"><p className="min-w-56 flex-1"><b>{t`Other computer systems`}</b> {t`For example of a hospital. They read about you only when you say yes.`}</p><Button quiet onClick={() => router.visit('/me/systems')}>{t`Look and decide`}</Button></div>
                    <div className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4"><p className="min-w-56 flex-1"><b>{t`Papers for work`}</b> {t`Can you do your work? Your employer sees the paper only when you say yes.`}</p><Button quiet onClick={() => router.visit('/me/work')}>{t`Read them`}</Button></div>
                    <Button quiet className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/passport')}>{t`Back to my passport`}</Button>
                </>
            )}
        </MyShell>
    );
}
