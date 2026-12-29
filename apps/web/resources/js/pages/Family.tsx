import { newsText, type FamilyPage } from '@bwm/domain/family-news';
import { t } from '@bwm/domain/words';
import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound, LogOut, MessageCircleHeart } from 'lucide-react';
import type { ReactNode } from 'react';
import { MiniFlower } from '@/kit/Flower';
import { OwnLogo, ownStyle } from '@/kit/look';
import { shortDay } from '@/kit/MyShell';
import { useMessage } from '@/kit/page';
import { Button, Card, Field, Notice } from '@/kit/ui';
import { VisitCard } from '@/kit/visits';

const Frame = ({ children, colour }: { children: ReactNode; colour?: string | null }) => <main data-area="support" style={ownStyle(colour)} className="mx-auto min-h-dvh w-full max-w-xl px-4 py-6 sm:px-8"><Head title={t`News for you`} /><Notice message={useMessage()} />{children}</main>;

/** Says nothing about anybody before the code is right. */
function Door() {
    const form = useForm({ code: '' });
    return (
        <Frame>
            <header className="mb-4 flex items-center gap-3"><MiniFlower /><p className="font-head text-xl font-bold">Black and White Medicals</p></header>
            <section className="hero rounded-3xl p-6 sm:p-8"><h1 className="text-4xl">{t`There is news for you`}</h1><p className="mt-2 text-lg">{t`Type the six numbers that you were told. They never stand in the message.`}</p>
                <form noValidate className="mt-6 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/family/open', { onFinish: () => form.reset() }); }}>
                    <Field label={t`Your code`} htmlFor="family-code" error={form.errors.code}><input id="family-code" inputMode="numeric" autoComplete="one-time-code" maxLength={9} className="font-head !text-2xl !font-bold tracking-widest" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field>
                    <Button type="submit" icon={KeyRound} className="min-h-14 text-xl" disabled={form.processing}>{t`Read the news`}</Button>
                </form></section>
            <p className="mt-5">{t`No code? Ask the person who wants you to know, or call the hospital. Did you not expect this? Then close this page.`}</p>
        </Frame>
    );
}

/** For one person of the family: short news, and when to visit. */
export default function Family({ open: o }: { open: FamilyPage | null }) {
    if (!o) return <Door />;
    const last = o.news[0];
    return (
        <Frame colour={o.look.colour}>
            <header className="mb-4 flex flex-wrap items-center justify-between gap-3"><div className="flex min-w-0 items-center gap-3">{o.look.logo ? <OwnLogo logo={o.look.logo} /> : <MiniFlower />}<b className="font-head text-xl break-words">{o.centre}</b></div><Button quiet icon={LogOut} className="!min-h-11" onClick={() => router.post('/family/close')}>{t`Close`}</Button></header>
            <section className="hero rounded-3xl p-6"><p className="text-lg">{t`Hello ${o.person}`}</p><h1 className="mt-1 text-3xl break-words">{last ? newsText(last, o.patient) : t`No news yet`}</h1>{last && <p className="mt-2">{shortDay(last.at.slice(0, 10))}, {last.at.slice(11)}</p>}</section>
            {o.visits && <Card title={t`When you may visit`} className="mt-4"><VisitCard v={o.visits} today={o.today} /></Card>}
            {o.news.length > 1 && <Card title={t`Before`} className="mt-4"><ol className="grid gap-3">{o.news.slice(1).map((n) => <li key={n.id} className="border-b border-line pb-3 last:border-0 last:pb-0"><p className="text-lg break-words">{newsText(n, o.patient)}</p><p className="text-mute">{shortDay(n.at.slice(0, 10))}, {n.at.slice(11)}</p></li>)}</ol></Card>}
            <p className="mt-5 flex items-start gap-3"><MessageCircleHeart aria-hidden className="mt-0.5 shrink-0" /><span>{t`${o.patient} said that you may know this. Please keep it to yourself. For questions about health, call the hospital: that is never written here.`}</span></p>
        </Frame>
    );
}
