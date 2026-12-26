import { say as sayIt, t } from '@bwm/domain/words';
import { myStateWords, type MyPlan } from '@bwm/domain/programmes';
import { router } from '@inertiajs/react';
import { CalendarCheck, CalendarPlus, Check, Clock, HandHeart } from 'lucide-react';
import { day } from '@/kit/money';
import { MyShell } from '@/kit/MyShell';
import { PlanPill } from '@/kit/plans';
import { Button, Card, IconBox } from '@/kit/ui';

/** What comes next. In simple words, and without a word of blame. */
export default function Care({ plans, may }: { plans: MyPlan[]; may: boolean }) {
    const next = plans.flatMap((p) => p.steps.filter((s) => s.state !== 'done').map((s) => ({ p, s }))).toSorted((a, b) => a.s.day.localeCompare(b.s.day))[0];
    return (
        <MyShell at="visits" title={t`What comes next`} under={t`Your care, step by step`}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{next ? `${next.s.title}, ${next.p.who}` : t`Nothing is planned here`}</h2><p className="mt-1 text-lg">{next ? (next.p.booked ? t`You have a visit on ${day(next.p.booked)}.` : next.s.state === 'ahead' ? t`Around ${day(next.s.day)}.` : t`It is time now. Come when it suits you.`) : t`When your centre plans regular visits with you, they stand here.`}</p></div>
                {next && !next.p.booked && <Button icon={CalendarPlus} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/me/book/${next.p.centreId}`)}>{t`Book a visit`}</Button>}
            </section>
            <div className="mt-4 grid items-start gap-4 md:grid-cols-2">{plans.map((p) => (
                <Card key={p.id} area={p.area} title={`${p.title}, ${p.who}`} note={p.centre}>
                    {p.all !== null && <><div className="mb-1 h-3.5 overflow-hidden rounded-full bg-line" role="img" aria-label={t`${p.done} of ${p.all} done`}><div className="h-full rounded-full bg-k" style={{ width: `${(100 * p.done) / Math.max(1, p.all)}%` }} /></div><p className="mb-3">{t`${p.done} of ${p.all} done`}</p></>}
                    <ol className="grid gap-2.5">{p.steps.map((s) => <li key={s.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3"><IconBox icon={s.state === 'done' ? Check : Clock} size={36} /><span className="min-w-32 flex-1"><b className="block font-head text-lg">{s.title}</b><span className="text-mute">{s.state === 'done' ? day(s.day) : t`Around ${day(s.day)}`}</span></span><PlanPill state={s.state === 'late' ? 'due' : s.state} words={sayIt(myStateWords(s.state))} /></li>)}</ol>
                    {p.booked ? <p className="mt-3 flex items-center gap-2"><CalendarCheck size={20} aria-hidden />{t`Your visit:`}{' '}<b>{day(p.booked)}</b></p> : <Button quiet icon={CalendarPlus} className="mt-3" aria-label={t`Book a visit for ${p.who}, ${p.title}`} onClick={() => router.visit(`/me/book/${p.centreId}`)}>{t`Book a visit`}</Button>}
                </Card>
            ))}</div>
            <p className="mt-4 text-mute">{t`These days come from your centre. If you feel unwell, do not wait for them: call your doctor.`}</p>
            {may && <Button quiet icon={HandHeart} className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/home')}>{t`Help at home`}</Button>}
        </MyShell>
    );
}
