import { askOrder, askState, hospitalHead, hospitalTimes, nextPart, partLinks, partWords, timeWords, type HospitalPart, type MyHospitalPage } from '@bwm/domain/hospital-app';
import { t } from '@bwm/domain/words';
import { router } from '@inertiajs/react';
import { BedDouble, ChevronRight, Coins, House, Luggage, MessageCircleHeart, MessageCircleQuestion, Pill as PillIcon, ReceiptText, UsersRound, UtensilsCrossed, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { Emergency, MyShell, shortDay } from '@/kit/MyShell';
import { Button, Card, IconBox, Pill } from '@/kit/ui';

const icons: Record<HospitalPart, LucideIcon> = { stay: Luggage, operation: UtensilsCrossed, family: UsersRound, day: BedDouble, medicines: PillIcon, costs: Coins, home: House, says: MessageCircleHeart, money: ReceiptText };
const few = 4;

/** Before, in and after the hospital: one page, and the one thing to do now on top. */
export default function Hospital({ page: p }: { page: MyHospitalPage }) {
    const [all, setAll] = useState(false);
    const next = nextPart(p);
    const head = hospitalHead(p, shortDay);
    const place = p.now === 'inside' ? p.here : p.now === 'before' ? p.next : null;
    const asks = askOrder(p.asks);
    return (
        <MyShell at="help" title={t`My hospital`} under={t`Before, in and after`}>
            <section className="hero rounded-3xl p-5 lg:p-7">
                {place && <p className="font-semibold break-words">{place.who ? `${t`For ${place.who}`}. ` : ''}{place.centre}</p>}
                <h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p>
                {next && <Button icon={icons[next.key]} className="mt-4 max-sm:w-full" onClick={() => router.visit(partLinks[next.key].web)}>{partWords(next).title}</Button>}
            </section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[repeat(auto-fit,minmax(18rem,1fr))]">{hospitalTimes.filter((w) => p.parts.some((x) => x.when === w)).map((w) => (
                <Card key={w} title={timeWords(w)} note={w === p.now ? t`You are here now` : undefined}><ul className="grid gap-2.5">{p.parts.filter((x) => x.when === w).map((x) => { const say = partWords(x); return (
                    <li key={x.key} data-area={partLinks[x.key].area}><button type="button" onClick={() => router.visit(partLinks[x.key].web)} className={`flex min-h-16 w-full items-center gap-3 rounded-2xl bg-k-tint p-3 text-left ${x === next ? 'outline-2 outline-k' : ''}`}><IconBox icon={icons[x.key]} /><span className="min-w-0 flex-1"><b className="block font-head text-lg break-words">{say.title}</b><span className="break-words">{say.text}</span></span><ChevronRight size={20} aria-hidden className="shrink-0 text-k" /></button></li>
                ); })}</ul></Card>
            ))}</div>
            <Card area="day" title={t`My questions`} note={t`Everything that you asked, with the answers`} className="mt-4">
                {asks.length === 0 && <p>{t`You have not asked anything yet. In every part above there is a place for your question.`}</p>}
                <ul className="grid items-start gap-3 lg:grid-cols-2">{(all ? asks : asks.slice(0, few)).map((a) => <li key={a.id} data-area={a.answer ? 'money' : 'day'} data-testid="ask" className="min-w-0 rounded-2xl border-[1.5px] border-line p-3.5">
                    <div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-0 flex-1 font-head text-lg break-words">{a.words}</b><Pill area={a.answer ? 'money' : 'day'}>{askState(a)}</Pill></div>
                    <p className="text-mute">{a.who ? `${t`For ${a.who}`}. ` : ''}{a.centre}, {shortDay(a.at.slice(0, 10))}</p>
                    {a.answer && <div className="mt-2 rounded-xl bg-k-tint p-3"><p className="break-words whitespace-pre-line">{a.answer.words ?? t`You talked about it with a person.`}</p><p className="text-mute">{a.answer.by ? `${a.answer.by}, ` : ''}{shortDay(a.answer.at.slice(0, 10))}</p></div>}
                </li>)}</ul>
                {asks.length > few && !all && <Button quiet icon={MessageCircleQuestion} className="mt-3 max-sm:w-full" onClick={() => setAll(true)}>{t`Show all ${asks.length} questions`}</Button>}
            </Card>
            {p.now !== 'inside' && p.emergency.length > 0 && <div className="mt-4"><Emergency numbers={p.emergency} writing /></div>}
        </MyShell>
    );
}
