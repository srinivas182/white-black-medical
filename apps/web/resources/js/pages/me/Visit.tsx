import { say as sayIt, say, t } from '@bwm/domain/words';
import { checkInWords } from '@bwm/domain/queue';
import { healthQuestions, type Health, type OwnWords } from '@bwm/domain/visit';
import { router, useForm, usePoll } from '@inertiajs/react';
import { Ban, CalendarClock, CalendarPlus, Check, DoorOpen, Pencil, Phone, ReceiptText, Video } from 'lucide-react';
import { useState } from 'react';
import type { VisitCosts } from '@bwm/domain/patient-money';
import { day, money } from '@/kit/money';
import { LikelyCost } from '@/kit/ownMoney';
import { HealthLines } from '@/kit/Health';
import { Emergency, MyShell, shortDay, type MyVisit } from '@/kit/MyShell';
import { Button, Card, Field, Steps } from '@/kit/ui';
import { VisitPill } from '@/kit/VisitList';

interface Full extends MyVisit { cost?: VisitCosts | null; /** The bill of this visit. */ bill?: string | null; phone: string; town: string; checked: boolean; mayChange: boolean; changeHours: number; mayFill: boolean; health: Health | null; own: OwnWords | null; checkIn: 'now' | keyof typeof checkInWords | null; queue: MyPlace | null; emergency: { title: string; number: string }[] }
interface MyPlace { number: number; ahead: number; minutes: number; called: boolean; where: string | null }

/** Looks again by itself, so nobody has to ask the desk. */
function InQueue({ place: p }: { place: MyPlace }) {
    usePoll(10_000, { only: ['visit'] });
    return (
        <section data-area={p.called ? 'money' : 'support'} aria-live="polite" className="hero mt-4 flex flex-wrap items-center gap-5 rounded-3xl p-5 lg:p-7">
            <span className="num grid size-28 shrink-0 place-items-center rounded-[2rem] bg-white text-6xl text-k-ink"><span className="sr-only">{t`Your number is`}{' '}</span>{p.number}</span>
            <div className="min-w-52 flex-1">
                <h2 className="text-3xl">{p.called ? t`Go to ${p.where} now` : p.ahead === 0 ? t`You are next` : t`${p.ahead} ${p.ahead === 1 ? t`person` : t`people`} before you`}</h2>
                <p className="mt-1.5 text-lg">{p.called ? t`The doctor or nurse waits for you.` : t`${p.minutes ? t`About ${p.minutes} minutes. ` : ''}Your number shows here and on the screen when it is your turn.`}</p>
                {!p.called && <p className="mt-1.5 text-mute">{t`Somebody who cannot wait may go first. Do you feel worse? Tell the desk at once.`}</p>}
            </div>
        </section>
    );
}

function CheckIn({ visit: v }: { visit: Full }) {
    const form = useForm({ code: '' });
    if (v.checkIn !== 'now') return v.checkIn && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4 text-lg">{say(checkInWords[v.checkIn])}</p>;
    return (
        <Card title={t`Are you there?`} note={t`Type the 4 numbers from the screen in the waiting room. You can also go to the desk.`} className="mt-4 lg:max-w-3xl">
            <form noValidate className="flex flex-wrap items-start gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/me/visits/${v.link}/${v.id}/arrive`, { preserveScroll: true }); }}>
                <div className="min-w-40 flex-1"><Field label={t`Number of today`} htmlFor="arrive" error={form.errors.code}><input id="arrive" inputMode="numeric" autoComplete="off" maxLength={6} value={form.data.code} onChange={(e) => form.setData('code', e.target.value)} className="!text-2xl" /></Field></div>
                <Button type="submit" icon={DoorOpen} className="mt-7 max-sm:mt-0 max-sm:w-full" disabled={form.processing}>{t`I am here`}</Button>
            </form>
        </Card>
    );
}

const order = ['booked', 'arrived', 'inside', 'done'];

function Before({ visit: v, onDone }: { visit: Full; onDone: () => void }) {
    const form = useForm<{ medicines: string; allergies: string; more: string }>(v.health ?? { medicines: v.own?.medicines ?? '', allergies: v.own?.allergies ?? '', more: '' });
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.put(`/me/visits/${v.link}/${v.id}/form`, { onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') onDone(); } }); }}>
            {!v.health && (v.own?.medicines || v.own?.allergies) && <p className="rounded-2xl bg-[#e8ecff] p-3.5"><b>{t`From your passport.`}</b>{' '}{t`Read it once more. The doctor gets it only when you tap the button.`}</p>}
            {(Object.keys(healthQuestions) as (keyof Health)[]).map((k) => <Field key={k} label={sayIt(healthQuestions[k].ask)} htmlFor={k} error={form.errors[k]}><textarea id={k} rows={2} maxLength={1000} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} placeholder={sayIt(healthQuestions[k].hint)} /></Field>)}
            <div className="flex flex-wrap gap-2.5">{v.health && <Button quiet onClick={onDone}>{t`Back`}</Button>}<Button type="submit" icon={Check} className="flex-1 sm:flex-none" disabled={form.processing}>{t`Give this to the doctor`}</Button></div>
        </form>
    );
}

export default function Visit({ visit: v }: { visit: Full }) {
    const [writing, setWriting] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const form = useForm({ why: '' });
    const at = order.indexOf(v.state);
    return (
        <MyShell at="visits" title={t`Your visit`} under={v.centre}>
            <section className="hero rounded-3xl p-5 lg:p-7">
                <div className="flex flex-wrap items-center gap-4">
                    <div className="min-w-60 flex-1"><h2 className="text-3xl lg:text-4xl">{shortDay(v.day)}, {v.time}</h2><p className="mt-1.5 text-lg">{t`${v.who}, ${v.service} with ${v.staff}`}</p><p className="mt-2"><VisitPill state={v.state} /></p></div>
                    {v.mayChange && !cancelling && <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto"><Button quiet icon={Ban} onClick={() => setCancelling(true)}>{t`Cancel`}</Button><Button icon={CalendarClock} onClick={() => router.visit(`/me/visits/${v.link}/${v.id}/move`)}>{t`Move`}</Button></div>}
                    {!v.ahead && <Button icon={CalendarPlus} className="max-sm:w-full" onClick={() => router.visit(`/me/book/${v.centreId}`)}>{t`Book again`}</Button>}
                </div>
                {at >= 0 && <div className="mt-5"><Steps names={[t`Booked`, t`Arrived`, t`Inside`, t`Done`]} current={at} /></div>}
            </section>
            {v.video && v.state !== 'cancelled' && v.state !== 'missed' && <Card area="money" title={t`You stay at home`} note={t`This visit is online: video, voice, or only writing. You choose.`} className="mt-4"><Button icon={Video} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/me/visits/${v.link}/${v.id}/online`)}>{v.state === 'done' ? t`Read what was written` : t`Go to the online waiting room`}</Button></Card>}
            {v.cost && <LikelyCost cost={v.cost.now} className="mt-4 lg:max-w-3xl" />}
            {v.cost?.told && v.cost.now && v.cost.told.most !== v.cost.now.most && <p className="mt-2 text-mute">{t`When you booked on ${day(v.cost.told.on)}, it was up to ${money(v.cost.told.most)}.`}</p>}
            {v.bill && <div className="mt-4"><Button icon={ReceiptText} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/me/money/${v.link}/${v.bill}`)}>{t`See the bill`}</Button></div>}
            {v.queue && <InQueue place={v.queue} />}
            {v.checkIn && <CheckIn visit={v} />}
            {cancelling && (
                <Card title={t`Cancel this visit?`} note={t`Somebody else can have the time then.`} className="mt-4 lg:max-w-3xl">
                    <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/me/visits/${v.link}/${v.id}/cancel`); }}>
                        <Field label={t`Why?`} unit={t`you can leave this empty`} htmlFor="why" error={form.errors.why}><input id="why" autoComplete="off" value={form.data.why} onChange={(e) => form.setData('why', e.target.value)} /></Field>
                        <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setCancelling(false)}>{t`Keep it`}</Button><Button type="submit" className="flex-1 sm:flex-none" disabled={form.processing}>{t`Yes, cancel my visit`}</Button></div>
                    </form>
                </Card>
            )}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {(v.mayFill || v.health) && (
                    <Card title={t`Before the visit`} note={t`Only the doctor and nurse read this, not the desk.`} action={v.health && v.mayFill && !writing ? <Button quiet icon={Pencil} className="!min-h-11 !px-3 !text-base" onClick={() => setWriting(true)}>{t`Change`}</Button> : undefined}>
                        {v.mayFill && (writing || !v.health) ? <Before visit={v} onDone={() => setWriting(false)} /> : v.health && <HealthLines health={v.health} mine />}
                    </Card>
                )}
                <Card title={v.centre} note={v.town}>
                    <div className="grid gap-3">
                        {v.phone && <a href={`tel:${v.phone}`} className="inline-flex min-h-12 items-center gap-2 text-lg font-semibold underline underline-offset-4"><Phone size={20} aria-hidden />{v.phone}</a>}
                        {!v.checked && v.ahead && !v.video && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>{t`Bring your ID.`}</b>{' '}{t`The desk looks at it once. After that you can book more visits.`}</p>}
                        {v.state === 'booked' && !v.mayChange && <p>{t`To move or cancel, please call.`}</p>}
                        {v.mayChange && <p>{v.changeHours ? t`You can move or cancel here until ${v.changeHours} hours before.` : t`You can move or cancel here until it starts.`}</p>}
                    </div>
                </Card>
            </div>
            {v.ahead && <div className="mt-4"><Emergency numbers={v.emergency} /></div>}
            <Button quiet className="mt-2 max-sm:w-full" onClick={() => router.visit('/me/visits')}>{t`All visits`}</Button>
        </MyShell>
    );
}
