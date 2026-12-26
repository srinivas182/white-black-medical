import { t } from '@bwm/domain/words';
import { newKey } from '@bwm/domain/bill';
import type { MyOffer, MyPackage } from '@bwm/domain/package';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CreditCard, Package, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { day, money } from '@/kit/money';
import { MyShell } from '@/kit/MyShell';
import { Dots, PackagePill, Points } from '@/kit/packages';
import { Button, Card } from '@/kit/ui';

function Buy({ o, onBack }: { o: MyOffer; onBack: () => void }) {
    const form = useForm({ expected: o.total, key: newKey(), agree: false });
    return (
        <Card area="money" title={t`${o.name} for ${o.who}`} note={t`${o.centre}. ${o.visits} times ${o.service}, ${money(o.price)} each.`} className="mt-4 max-w-4xl">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/me/packages/${o.link}/buy/${o.id}`, { preserveState: true }); }}>
                <Points />
                <label className="flex min-h-11 items-center gap-3 rounded-2xl bg-k-tint p-3.5 font-normal"><input type="checkbox" checked={form.data.agree} onChange={(e) => { form.setData('agree', e.target.checked); form.clearErrors(); }} className="!size-6 shrink-0" /><b>{t`I have read this`}</b></label>
                {form.errors.agree && <p role="alert" className="font-semibold text-bad">{form.errors.agree}</p>}
                <p className="text-lg">{t`You pay ${o.centre}`}{' '}<b className="num text-2xl">{money(o.total)}</b>{t`, not us.`}</p>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>{t`Back`}</Button><Button type="submit" icon={CreditCard} className="flex-1 sm:flex-none" disabled={form.processing}>{t`Buy it`}</Button></div>
            </form>
        </Card>
    );
}

function Mine({ p }: { p: MyPackage }) {
    const [sure, setSure] = useState(false);
    const at = `/me/packages/${p.link}/${p.id}`;
    return (
        <Card title={p.name} note={t`For ${p.who}, ${p.centre}`}>
            <div className="grid gap-3">
                <span><PackagePill state={p.state} /></span>
                {['open', 'unpaid'].includes(p.state) && <><Dots left={p.left} visits={p.visits} /><p className="text-lg"><b>{t`${p.left} of ${p.visits} left`}</b>, {p.service}</p></>}
                {p.uses.length > 0 && <div><b>{t`Used`}</b><ul>{p.uses.map((u) => <li key={u.id}>{day(u.day)}, {u.person}</li>)}</ul></div>}
                {p.state === 'unpaid' && <Button icon={CreditCard} className="max-sm:w-full sm:justify-self-start" onClick={() => router.post(`${at}/pay`)}>{t`Pay ${money(p.toPay)}`}</Button>}
                {p.asked && p.state === 'open' && <p className="rounded-2xl bg-[#fff1cf] p-3.5">{t`You asked for the rest on ${day(p.asked)}. ${p.centre} gives you ${money(p.back)} back.`}</p>}
                {p.state === 'open' && !p.asked && (sure ? (
                    <div className="grid gap-3 rounded-2xl bg-k-tint p-3.5"><p>{t`You get back ${money(p.back)} for ${p.left} ${p.left === 1 ? t`visit` : t`visits`}. You do not have to say why.`}</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setSure(false)}>{t`Keep it`}</Button><Button icon={Undo2} className="flex-1 sm:flex-none" onClick={() => router.post(`${at}/back`, {}, { preserveScroll: true })}>{t`Yes, ask for it`}</Button></div></div>
                ) : <Button quiet icon={Undo2} className="max-sm:w-full sm:justify-self-start" aria-label={t`I want the rest back of ${p.name}`} onClick={() => setSure(true)}>{t`I want the rest back`}</Button>)}
            </div>
        </Card>
    );
}

/** Visits that I paid ahead, at every centre. */
export default function Packages({ mine, offers }: { mine: MyPackage[]; offers: MyOffer[] }) {
    const [buying, setBuying] = useState<MyOffer | null>(null);
    const left = mine.filter((p) => p.state === 'open').reduce((sum, p) => sum + p.left, 0);
    return (
        <MyShell at="visits" title={t`Visits paid ahead`} under={t`Use them when you need them`}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{left === 0 ? t`No visits paid ahead` : t`${left} ${left === 1 ? t`visit is` : t`visits are`} paid`}</h2><p className="mt-1 text-lg">{t`They do not run out. What you do not use, you get back.`}</p></div><Button quiet icon={ArrowLeft} className="max-sm:w-full" onClick={() => router.visit('/me/visits')}>{t`My visits`}</Button></section>
            {buying && <Buy key={buying.link + buying.id} o={buying} onBack={() => setBuying(null)} />}
            <div className="mt-4 grid items-start gap-4 md:grid-cols-2">{mine.map((p) => <Mine key={p.id} p={p} />)}</div>
            {offers.length > 0 && !buying && <Card title={t`You can buy`} className="mt-4"><ul className="grid gap-2.5 md:grid-cols-2">{offers.map((o) => (
                <li key={o.link + o.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-40 flex-1"><b className="font-head text-lg break-words">{o.name}</b><span className="block text-mute break-words">{t`For ${o.who}, ${o.centre}`}</span><b className="num text-xl">{money(o.total)}</b></span><Button quiet icon={Package} aria-label={t`Look at ${o.name} for ${o.who}`} onClick={() => { setBuying(o); window.scrollTo(0, 0); }}>{t`Look`}</Button></li>
            ))}</ul></Card>}
            {mine.length === 0 && offers.length === 0 && <p className="mt-4">{t`Your centres do not offer this. You pay after each visit.`}</p>}
        </MyShell>
    );
}
