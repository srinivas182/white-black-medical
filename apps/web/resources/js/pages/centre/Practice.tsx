import type { PracticePage } from '@bwm/domain/start';
import { router } from '@inertiajs/react';
import { Check, GraduationCap, LogIn, MessageSquareOff, RefreshCw, ShieldCheck, Users } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, IconBox, Pill } from '@/kit/ui';

export default function Practice({ page: p, ...frame }: CentreFrame & { page: PracticePage }) {
    const [sure, setSure] = useState(false);
    const [busy, setBusy] = useState(false);
    const send = (path: string) => router.post(path, {}, { onStart: () => setBusy(true), onFinish: () => { setBusy(false); setSure(false); } });
    const mine = p.tasks.filter((t) => t.mine).length;
    if (!p.inside) return (
        <CentreShell at="practice" title="Practice" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">Try it with made-up patients</h2><p className="mt-1 text-lg">A second centre, only for you and your team. Make mistakes: that is what it is for.</p></div>
                <Button icon={LogIn} className="min-h-14 max-sm:w-full" disabled={busy} onClick={() => send('/practice/enter')}>{busy ? 'One moment' : 'Go and practise'}</Button>
            </section>
            <div className="mt-4 grid gap-4 md:grid-cols-3">
                {([[ShieldCheck, 'money', 'Apart from your real files', 'It is a centre of its own. Nothing you do there can reach a real patient.'], [MessageSquareOff, 'store', 'Nothing is sent', 'No SMS, no WhatsApp, no bill, no order. The program shows what it would have sent.'], [GraduationCap, 'day', 'Always marked', 'A yellow bar stands on every page, and a sign on every paper.']] as const).map(([icon, area, title, text]) => <Card key={title} area={area}><IconBox icon={icon} area={area} /><h3 className="mt-3 text-xl">{title}</h3><p className="mt-1">{text}</p></Card>)}
            </div>
        </CentreShell>
    );
    return (
        <CentreShell at="practice" title="Practice" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{mine === p.of ? 'You have tried everything' : mine ? `${mine} of ${p.of} tried` : 'Begin with one of these'}</h2><p className="mt-1 text-lg">Take the ones of your own work first.</p></div>
            </section>
            <Tiles tiles={[
                { area: 'money', icon: Check, value: `${mine} of ${p.of}`, label: 'You have tried' }, { area: 'centres', icon: Users, value: String(p.people.length), label: 'People of your team here' },
                { area: 'support', icon: GraduationCap, value: String(p.tasks.filter((t) => t.done).length), label: 'Tried by your team' }, { area: 'day', icon: RefreshCw, value: p.since ? day(p.since).replace(/ \d{4}$/, '') : 'Today', label: 'Begun on' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title="Try this" note="The tick comes by itself">
                    <ul className="grid gap-3">{p.tasks.map((t) => (
                        <li key={t.key} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5">
                            {t.mine ? <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-[#e2f5ec] text-[#0b6b45]"><Check size={24} aria-hidden /></span> : <IconBox icon={GraduationCap} area="day" />}
                            <div className="min-w-40 flex-1"><b className="font-head text-lg">{t.title}</b><p className="text-mute">{t.who}</p></div>
                            {t.mine ? <Pill area="money">You did it</Pill> : <Button quiet className={small} aria-label={`Try: ${t.title}`} onClick={() => router.visit(t.path)}>Try it</Button>}
                        </li>))}</ul>
                </Card>
                <div className="grid gap-4">
                    <Card title="Your team" note={`How many of the ${p.of} each has tried`}><BarList max={p.of} rows={p.people.map((x) => ({ name: x.name, value: x.done }))} /></Card>
                    <Card title="Begin anew" note="For your whole team">
                        <p>All made-up patients are as on the first day. What anybody typed here is gone.</p>
                        {sure ? <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet onClick={() => setSure(false)}>Back</Button><Button icon={RefreshCw} disabled={busy} onClick={() => send('/practice/fresh')}>Yes, begin anew</Button></div> : <Button quiet icon={RefreshCw} className="mt-3" onClick={() => setSure(true)}>Begin anew</Button>}
                    </Card>
                </div>
            </div>
        </CentreShell>
    );
}
