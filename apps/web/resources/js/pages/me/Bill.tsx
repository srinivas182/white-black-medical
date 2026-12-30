import { moneyStates, type MyBill } from '@bwm/domain/patient-money';
import { paperKinds, paperLines, type MyProof } from '@bwm/domain/proof';
import { myStayWords, myUnit } from '@bwm/domain/stay-final';
import { say, t } from '@bwm/domain/words';
import { router } from '@inertiajs/react';
import { ArrowLeft, CreditCard, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { day, money } from '@/kit/money';
import { MyShell } from '@/kit/MyShell';
import { AskDesk, ClaimSteps } from '@/kit/ownMoney';
import { Looks } from '@/kit/proof';
import { Button, Card } from '@/kit/ui';

/** Read first, then yes or no. And who at the medical aid looked. */
function Papers({ path, p }: { path: string; p: MyProof }) {
    const [busy, setBusy] = useState(false);
    const say_ = (ask: string, yes: boolean) => router.post(`${path}/papers`, { ask, yes }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <Card area="control" title={t`Papers for your medical aid`} note={t`It asked for more about this claim. You decide.`}>
            {p.asks.map((a) => <section key={a.id} aria-label={t`Papers from ${day(a.day)}`} className="mb-3 rounded-2xl border-[1.5px] border-line p-3.5">
                <ul className="grid gap-3">{a.papers.map((x) => <li key={x.kind}><b className="font-head text-lg">{say(paperKinds[x.kind].title)}</b>{paperLines(x.kind, x.body).map((l, i) => <span key={i} className="block break-words whitespace-pre-line">{l}</span>)}</li>)}</ul>
                <p className="mt-3 font-semibold">{a.agreed === 'yes' ? (a.given ? t`You said yes. Given on ${day(a.given)}.` : t`You said yes. The centre can give them now.`) : a.agreed === 'no' ? t`You said no. These papers stay at the centre.` : t`May the centre give these papers to your medical aid?`}</p>
                {a.agreed === null && <p className="mt-1 text-mute">{t`Without them it may pay less. Then the centre asks you for the rest.`}</p>}
                <div className="mt-3 flex flex-wrap gap-2.5">{a.agreed !== 'yes' && !a.given && <Button disabled={busy} onClick={() => say_(a.id, true)}>{t`Yes, they may`}</Button>}{a.agreed !== 'no' && <Button quiet disabled={busy} onClick={() => say_(a.id, false)}>{a.agreed === 'yes' ? t`Stop it` : t`No`}</Button>}</div>
            </section>)}
            {p.doors.map((d) => <div key={d.id} className="mt-3 rounded-2xl bg-k-tint p-3.5"><Looks d={d} /></div>)}
        </Card>
    );
}

/** One bill: what to do now, where the claim is, and what stands on it. Never the code of the illness. */
export default function Bill({ page: { bill: b } }: { page: { bill: MyBill } }) {
    const [busy, setBusy] = useState(false);
    const s = moneyStates[b.state];
    const path = `/me/money/${b.link}/${b.id}`;
    const stay = b.stay ? myStayWords(b.stay, b.due + b.payments.reduce((n, p) => n + (p.aid ? 0 : p.amount), 0), money, day) : null;
    return (
        <MyShell at="home" title={t`Bill ${b.number}`} under={`${b.who}, ${day(b.day)}, ${b.centre}`}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/me/money')}>{t`My bills`}</Button></div>
            <section data-area={s.area} className="rounded-3xl bg-k-tint p-5 lg:p-7">
                <p className="text-lg font-semibold">{say(s.title)}</p><h2 className="num text-5xl">{money(b.due > 0 ? b.due : b.total)}</h2>
                <p className="mt-2 text-lg">{say(s.text)}</p>
                {stay && <p className="mt-1 text-lg">{stay.stay}</p>}{stay?.told && <p className="mt-1 text-lg">{stay.told}</p>}{b.stay?.words && <p className="mt-1 text-lg break-words">{b.stay.words}</p>}
                {b.part && <p className="mt-1 text-lg break-words"><b>{say(b.part.why)}.</b>{b.part.words && ` ${b.part.words}`}</p>}
                {b.due > 0 && (b.online ? <><Button icon={CreditCard} className="mt-4 min-h-14 text-xl max-sm:w-full" disabled={busy} onClick={() => router.post(`${path}/pay`, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{t`Pay ${money(b.due)}`}</Button>
                    <p className="mt-3 flex items-start gap-2.5"><ShieldCheck size={20} aria-hidden className="mt-0.5 shrink-0" />{t`The money goes straight to the centre. We never see your card.`}</p></> : <p className="mt-3 font-semibold">{t`This centre takes no payment online. Pay at the desk.`}</p>)}
                {b.byAid && b.state !== 'cancelled' && <div className="mt-6"><ClaimSteps state={b.state} /></div>}
            </section>
            {b.due > 0 && (b.ways ?? []).length > 0 && <Card area="day" title={t`Other ways to pay`} note={t`The money goes straight to the centre.`} className="mt-4"><ul className="grid gap-3 sm:grid-cols-2">{b.ways!.map((w) => <li key={w.id} className="rounded-2xl bg-k-tint p-3.5 break-words"><b className="block font-head text-lg">{w.title}</b>{w.numberName}: <b className="num text-xl">{w.number}</b><span className="block">{t`In the name of ${w.name}`}</span><span className="block">{t`Write: bill ${b.number}`}</span></li>)}</ul><p className="mt-3">{t`Is another name shown when you pay? Stop, and call the centre.`}</p></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title={t`What stands on it`}>
                    <ul className="grid gap-2.5">{b.lines.map((l, i) => <li key={i} className="flex justify-between gap-3 border-b border-line pb-2.5"><span className="min-w-0 break-words">{l.name}{(b.stay ? myUnit(l.quantity, l.unit, money(l.price ?? 0)) : l.quantity > 1) && <span className="block text-mute">{b.stay ? myUnit(l.quantity, l.unit, money(l.price ?? 0)) : t`${l.quantity} times`}</span>}</span><span className="tabular-nums">{money(l.amount)}</span></li>)}</ul>
                    <p className="mt-3 flex justify-between gap-3 font-head text-xl font-bold"><span>{t`Whole bill`}</span><span className="num">{money(b.total)}</span></p>
                    {b.payments.map((p) => <p key={p.id} className="mt-2 flex justify-between gap-3"><span>{p.aid ? t`Paid by the medical aid` : t`Paid by you`}<span className="block text-mute">{day(p.day)}</span></span><span className="tabular-nums">{money(-p.amount)}</span></p>)}
                    {b.stay && <p className="mt-3 text-mute">{t`Everything of the hospital for this stay stands on this one bill. Doctors with their own practice may send their own.`}</p>}
                    {b.sent && <p className="mt-3 text-mute">{b.scheme ? t`Sent to ${b.scheme} on ${day(b.sent)}.` : t`Sent to the medical aid on ${day(b.sent)}.`}</p>}
                </Card>
                {b.proof && <Papers path={path} p={b.proof} />}
                <AskDesk path={path} lines={b.talk} phone={b.phone} />
            </div>
        </MyShell>
    );
}
