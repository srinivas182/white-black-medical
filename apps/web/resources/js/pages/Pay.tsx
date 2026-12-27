import { Head, router } from '@inertiajs/react';
import { Check, CreditCard, Hourglass, LinkIcon, ShieldCheck } from 'lucide-react';
import { useEffect, useState } from 'react';
import { MiniFlower } from '@/kit/Flower';
import { OwnLogo, ownStyle, type OwnLook } from '@/kit/look';
import { money } from '@/kit/money';
import { useMessage } from '@/kit/page';
import { Button, Notice } from '@/kit/ui';

interface Props { bill: null | { centre: string; /** Only when the centre shows itself with another name. */ registered: string | null; look: OwnLook; number: number; total: number; open: number; /** Only the own part. */ part: boolean; /** The medical aid comes first. */ later: boolean; cancelled: boolean; possible: boolean; waits: boolean; practice: boolean; word: string }; back?: boolean }

/** For the patient, without signing in. Only the centre and the amount: the link may be read by somebody else. */
export default function Pay({ bill: b, back }: Props) {
    const message = useMessage();
    const [busy, setBusy] = useState(false);
    const [rounds, setRounds] = useState(0);
    const waiting = !!b && !!back && b.waits && b.open > 0;
    // Back from the bank: the answer can take a moment. After two minutes the page stops asking.
    useEffect(() => {
        if (!waiting || rounds > 24) return;
        const timer = setTimeout(() => router.reload({ only: ['bill'], onFinish: () => setRounds((n) => n + 1) }), 5000);
        return () => clearTimeout(timer);
    }, [waiting, rounds]);

    const [title, text] = !b ? ['This link does not work any more', 'Ask your centre for a new one.']
        : b.cancelled ? ['This bill is cancelled', 'You do not have to pay it.']
        : b.later ? ['Nothing to pay now', 'The medical aid looks at this bill first. The centre tells you if you pay a part.']
        : b.open === 0 ? ['Paid. Thank you', `Bill ${b.number} is paid in full.`]
        : waiting ? ['We wait for the answer', 'It can take a minute. Please do not pay a second time.']
        : back ? ['Nothing was paid', 'You can try again, or pay at the centre.'] : [`${money(b.open)} to pay`, b.part ? `Your part of bill ${b.number}, which is ${money(b.total)}.` : b.open < b.total ? `Of ${money(b.total)}. The rest is paid already.` : `Bill ${b.number}`];
    const paid = !!b && b.open === 0 && !b.cancelled && !b.later;
    return (
        <main data-area="money" style={ownStyle(b?.look.colour)} className="mx-auto grid min-h-dvh w-full max-w-xl content-center px-4 py-8 sm:px-8">
            <Head title={b ? `Pay ${b.centre}` : 'Pay'} />
            {b && <header className="mb-4 flex flex-wrap items-center gap-x-4 gap-y-2"><OwnLogo logo={b.look.logo} className="h-16 max-w-56 !p-0" /><div className="min-w-0"><p className="font-head text-2xl font-bold break-words">{b.centre}</p>{b.registered && <p className="text-mute">Registered as {b.registered}</p>}</div></header>}
            {b?.practice && <p className="mb-4 rounded-2xl bg-[#fff1cf] p-3.5">This is for practice. No real money moves.</p>}
            <Notice message={message} />
            <section className="hero rounded-3xl p-6 text-center sm:p-9" aria-live="polite">
                <span className="mx-auto mb-4 grid size-20 place-items-center">{paid ? <MiniFlower /> : <span className="vivid grid size-16 place-items-center rounded-3xl text-white">{!b ? <LinkIcon size={32} aria-hidden /> : waiting ? <Hourglass size={32} aria-hidden /> : <CreditCard size={32} aria-hidden />}</span>}</span>
                <h1 className="text-4xl">{title}</h1>
                <p className="mt-2 text-lg">{text}</p>
                {b && b.open > 0 && !waiting && (b.possible
                    ? <Button icon={Check} className="mt-6 min-h-14 w-full text-xl" disabled={busy} onClick={() => router.post(`/pay/${b.word}`, {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{busy ? 'One moment' : `Pay ${money(b.open)}`}</Button>
                    : <p className="mt-4">Online payment is off at the moment. Ask the centre how you can pay.</p>)}
                {b && waiting && rounds > 24 && <p className="mt-4">This takes longer than usual. You can close this page. The centre sees it as soon as it is paid.</p>}
            </section>
            {b && b.open > 0 && b.possible && <p className="mt-5 flex items-start gap-3"><ShieldCheck aria-hidden className="mt-0.5 shrink-0 text-k" /><span>You pay on the page of a payment service. The money goes straight to {b.registered ?? b.centre}. We never see your card number.</span></p>}
        </main>
    );
}
