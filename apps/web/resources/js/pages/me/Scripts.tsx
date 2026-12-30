import { t } from '@bwm/domain/words';
import { shownCode, type MyScript } from '@bwm/domain/script';
import { myOrder, spoken } from '@bwm/domain/repeat';
import { newKey } from '@bwm/domain/bill';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Bike, CalendarCheck, Info, MessageCircleQuestion, PackageCheck, Phone, Pill as PillIcon, Send, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { day } from '@/kit/money';
import { MyShell } from '@/kit/MyShell';
import { StatePill } from '@/kit/scripts';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

/** What lies ready or is on the way, with the code that only the patient sees. */
function Parcel({ s }: { s: MyScript }) {
    const p = s.parcel!;
    const [other, setOther] = useState(false);
    const form = useForm({ name: p.receiver });
    const base = `/me/scripts/${s.link}/${s.id}`;
    const head = p.state === 'ready' ? t`Ready at ${p.pharmacy}` : p.state === 'sent' ? t`${p.bringer} brings it to you` : p.state === 'miss' ? t`It could not be handed over` : p.state === 'done' ? t`You have it` : t`It went back to the pharmacy`;
    const save = (name: string) => { form.transform(() => ({ name })); form.post(`${base}/receiver`, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) setOther(false); } }); };
    return (
        <section data-area={p.state === 'miss' ? 'support' : p.state === 'done' ? 'money' : 'centres'} className="mt-4 rounded-3xl bg-k-tint p-4">
            <h3 className="flex items-start gap-3 font-head text-xl font-bold">{p.state === 'sent' ? <Bike aria-hidden className="mt-0.5 shrink-0" /> : <PackageCheck aria-hidden className="mt-0.5 shrink-0" />}<span className="min-w-0 break-words">{head}</span></h3>
            <p className="mt-1 break-words">{p.names.join(', ')}</p>
            {p.state === 'miss' && <p className="mt-1">{t`It goes back and is kept safe. Call the pharmacy and say when you are at home.`}</p>}
            {p.state === 'done' && p.taker && <p className="mt-1 break-words">{t`${p.taker} took it for you.`}</p>}
            {p.code && <><p className="mt-3">{t`Say this code only when you get it`}</p><p className="font-head text-4xl font-bold tracking-wider tabular-nums">{spoken(p.code)}</p>
                {p.receiver && !other && <p className="mt-2 break-words">{t`${p.receiver} may take it for you too.`}</p>}
                {other ? <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); save(form.data.name); }}><Field label={t`Who may take it for you?`} htmlFor={`other-${s.id}`} error={form.errors.name}><input id={`other-${s.id}`} maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors(); }} /></Field><p>{t`With this you say yes in writing. This person sees that you get medicine.`}</p><div className="flex flex-wrap gap-2.5"><Button type="submit" className={small} disabled={form.processing}>{t`Yes, this person may`}</Button>{p.receiver && <Button quiet className={small} onClick={() => save('')}>{t`Only me`}</Button>}<Button quiet className={small} onClick={() => setOther(false)}>{t`Back`}</Button></div></form>
                    : <Button quiet icon={UserPlus} className={`mt-3 ${small}`} onClick={() => setOther(true)}>{t`Somebody else takes it`}</Button>}</>}
            {p.phone && p.state !== 'done' && <a href={`tel:${p.phone.replace(/\s/g, '')}`} className="mt-2 flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"><Phone size={18} aria-hidden />{p.pharmacy}, {p.phone}</a>}
        </section>
    );
}

/** Asks the centre for a new one. A person answers. */
function AskAgain({ s }: { s: MyScript }) {
    const free = (s.repeat ?? []).flatMap((r, n) => (r.can === 'ask' ? [n] : []));
    const [open, setOpen] = useState(false);
    const form = useForm({ lines: free, changed: null as boolean | null, words: '', key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    const a = s.asked;
    if (a && a.state !== 'yes') return (
        <section data-area={a.state === 'open' ? 'day' : 'support'} className="mt-4 rounded-3xl bg-k-tint p-4"><h3 className="font-head text-xl font-bold">{a.state === 'open' ? t`You have asked for a new one` : a.state === 'come' ? t`Please come first` : t`Not this time`}</h3>
            {a.state === 'open' ? <><p className="mt-1">{t`Your centre answers until ${day(a.until.slice(0, 10))}. Nothing left, or do you feel ill? Then call them now.`}</p><Button quiet className={`mt-3 ${small}`} onClick={() => router.post(`/me/scripts/${s.link}/${s.id}/off`, {}, { preserveScroll: true })}>{t`I do not need it any more`}</Button></>
                : <><p className="mt-1 break-words">“{a.answer}”</p><Button icon={CalendarCheck} className={`mt-3 ${small}`} onClick={() => router.visit('/me/book')}>{t`Book a visit`}</Button></>}</section>
    );
    if (free.length === 0 || a?.state === 'yes') return null;
    if (!open) return <Button icon={MessageCircleQuestion} className="mt-4 max-sm:w-full" aria-label={`${t`Ask for a new one`}: ${s.items[free[0]!]?.name}`} onClick={() => setOpen(true)}>{t`Ask for a new one`}</Button>;
    return (
        <form noValidate className="mt-4 grid gap-4 rounded-3xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/me/scripts/${s.link}/${s.id}/ask`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOpen(false); } }); }}>
            {free.length > 1 && <fieldset><legend className="mb-1.5 font-semibold">{t`What do you need?`}</legend>{free.map((n) => <label key={n} className="flex min-h-11 items-center gap-3"><input type="checkbox" className="!size-6 !min-h-0 shrink-0" checked={form.data.lines.includes(n)} onChange={(e) => form.setData('lines', e.target.checked ? [...form.data.lines, n].sort() : form.data.lines.filter((x) => x !== n))} /><span className="min-w-0 break-words">{s.items[n]?.name}</span></label>)}{wrong(errors.lines)}</fieldset>}
            <Chips label={t`Has something changed since the last time?`} options={[['no', t`No`], ['yes', t`Yes`]]} value={form.data.changed === null ? null : form.data.changed ? 'yes' : 'no'} onPick={(k) => { form.setData('changed', k === 'yes'); form.clearErrors(); }} error={errors.changed} />
            <p className="text-mute">{t`For example another medicine, an allergy, a baby on the way, or you feel different.`}</p>
            {form.data.changed && <Field label={t`What has changed?`} htmlFor={`words-${s.id}`} error={errors.words}><textarea id={`words-${s.id}`} rows={2} maxLength={300} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Send} disabled={form.processing}>{t`Send it to my centre`}</Button><Button quiet onClick={() => setOpen(false)}>{t`Back`}</Button></div>
        </form>
    );
}

/** One line under a medicine: what happens next. */
const next = (s: MyScript, n: number): string => {
    const r = s.repeat?.[n];
    return !r ? '' : r.can === 'left' && r.due && !s.parcel?.code ? t`The next one from ${day(r.due)}` : r.can === 'visit' ? t`For this one you need a visit each time.` : r.can === 'newer' ? t`There is a newer prescription for this.` : '';
};

function One({ s }: { s: MyScript }) {
    const [open, setOpen] = useState(false);
    return (
        <Card title={s.items.map((i) => i.name).join(', ')} note={t`For ${s.who}, ${day(s.day)}, ${s.by}, ${s.centre}`} action={<span className="max-sm:hidden"><StatePill state={s.state} /></span>}>
            <span className="mb-3 inline-block sm:hidden"><StatePill state={s.state} /></span>
            <ul className="grid gap-3">{s.items.map((i, n) => <li key={i.name} className="flex gap-3"><PillIcon aria-hidden className="mt-0.5 shrink-0 text-k" /><span className="min-w-0"><b className="break-words">{i.name}</b><span className="block break-words">{i.how}</span>{s.code && <span className="block text-mute">{i.left === 0 ? t`All collected` : t`${i.left} ${i.unit} left, until ${day(i.until)}`}{i.last && t`. Last time ${day(i.last)}`}</span>}{next(s, n) && <span className="block font-semibold">{next(s, n)}</span>}</span></li>)}</ul>
            {s.signed === 'practice' && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3">{t`Practice only. No pharmacy may use it.`}</p>}
            {s.parcel && <Parcel key={s.parcel.state + s.parcel.receiver} s={s} />}
            <AskAgain key={s.asked?.state ?? 'none'} s={s} />
            {s.code && (open ? (
                <div className="mt-4 rounded-3xl bg-k-tint p-5 text-center" data-area="money">
                    <span role="img" aria-label={t`Code for the pharmacy`} className="mx-auto block size-56 max-w-full rounded-2xl bg-white p-2 [&_svg]:size-full" dangerouslySetInnerHTML={{ __html: s.picture }} />
                    <p className="mt-3 font-head text-3xl font-bold tabular-nums">{shownCode(s.code)}</p>
                    <p className="mt-1">{t`Show this and tell the birth date. ${s.signed === 'paper' ? t`Bring the paper with the signature too.` : t`You need no paper.`}`}</p>
                    {s.state === 'open' && <p className="mt-1">{t`Go before ${day(s.present)}. After that you need a new one.`}</p>}
                    <Button quiet className="mt-3" onClick={() => setOpen(false)}>{t`Hide the code`}</Button>
                </div>
            ) : <Button quiet={!!s.parcel?.code} className="mt-4 max-sm:w-full" onClick={() => setOpen(true)} aria-label={`${s.parcel?.code ? t`Code for the next time` : t`Show the code`}: ${s.items[0]?.name}`}>{s.parcel?.code ? t`Code for the next time` : t`Show the code`}</Button>)}
        </Card>
    );
}

/** The codes for the pharmacy. */
export default function Scripts({ scripts }: { scripts: MyScript[] }) {
    const sorted = [...scripts].sort((a, b) => myOrder(a) - myOrder(b));
    const now = sorted.filter((s) => myOrder(s) < 7);
    const old = sorted.filter((s) => myOrder(s) >= 7);
    const first = now[0]?.parcel;
    return (
        <MyShell at="passport" title={t`My prescriptions`} under={t`For any pharmacy you like`}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/me/passport')}>{t`Health passport`}</Button></div>
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{first?.state === 'sent' ? t`Something is on the way to you` : first?.state === 'ready' ? t`Something is ready for you` : now.length === 0 ? t`Nothing to collect` : now.length === 1 ? t`One prescription is open` : t`${now.length} prescriptions are open`}</h2><p className="mt-1 text-lg">{first?.code ? t`Keep the six numbers ready.` : now.length === 0 ? t`A new prescription of your doctor stands here at once.` : t`You choose the pharmacy, also another one for the next time.`}</p></section>
            <div className="grid items-start gap-4 lg:grid-cols-2">{now.map((s) => <One key={s.id} s={s} />)}</div>
            {old.length > 0 && <><h2 className="mt-6 mb-3 flex flex-wrap items-center gap-2 text-2xl">{t`Before`}{' '}<Pill area="setup">{old.length}</Pill></h2><div className="grid items-start gap-4 lg:grid-cols-2">{old.map((s) => <One key={s.id} s={s} />)}</div></>}
            <p className="mt-4 flex items-start gap-3 rounded-3xl bg-[#e8ecff] p-4"><Info aria-hidden className="mt-0.5 shrink-0" /><span>{t`Whoever has the code and the birth date can collect the medicine. Do not send it to people you do not know. We tell you each time a pharmacy uses it.`}</span></p>
        </MyShell>
    );
}
