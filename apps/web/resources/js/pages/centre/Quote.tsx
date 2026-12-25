import { payWays, type PayWayKey } from '@bwm/domain/order';
import { quoteWords, under, type AskFile, type CentreQuote } from '@bwm/domain/quotes';
import { router } from '@inertiajs/react';
import { ArrowLeft, Check, ClipboardList, Clock, Hand, PiggyBank, Truck, X } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Pairs } from '@/kit/machines';
import { day, money } from '@/kit/money';
import { SayWhy } from '@/kit/order';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Choice, Pill } from '@/kit/ui';

function One({ q }: { q: CentreQuote }) {
    const [open, setOpen] = useState<'' | 'yes' | 'no'>('');
    const [way, setWay] = useState(q.ways.length === 1 ? q.ways[0]! : '');
    const [error, setError] = useState<string>();
    const w = quoteWords[q.stage];
    const post = (path: string, data: Record<string, string | number> = {}) => router.post(`/centre/quotes/one/${q.id}/${path}`, data, { preserveScroll: true, onSuccess: () => setOpen(''), onError: (e) => setError(e.way ?? e.reason) });
    const mine = payWays.filter((p) => q.ways.includes(p.key));
    return (
        <Card area={w.area} title={q.vendor.name} note={q.by ? `From ${q.by}. Number ${q.number}` : `Number ${q.number}`} action={<Pill area={w.area}>{q.over && q.stage === 'sent' ? 'Ended' : w.centre}</Pill>}>
            <div className="grid gap-4">
                {q.total === null ? q.stage === 'asked' && <p>They answer within 2 working days. You get a message.</p> : <>
                    <div className="hero rounded-3xl p-5"><p className="num text-4xl font-bold">{money(q.total)}</p><p>{q.vat === null ? 'No VAT' : `With ${money(q.vat)} VAT`}</p><span className="mt-2 flex flex-wrap gap-1.5">{q.cheapest && <Pill area="money" icon={PiggyBank}>Lowest price</Pill>}{q.fastest && <Pill area="centres" icon={Truck}>There first</Pill>}{q.saved > 0 && <Pill area="store">{money(q.saved)} under the store</Pill>}</span></div>
                    <ul className="grid gap-2" aria-label={`What ${q.vendor.name} sends`}>{q.lines.map((l) => <li key={l.product} className="rounded-2xl bg-k-tint px-3.5 py-2.5"><b className="break-words">{l.amount} × {l.name}</b><span className="flex flex-wrap justify-between gap-x-3"><span>{money(l.price)} {l.unit}{under(l.store, l.price) > 0 && <span className="text-mute">, {under(l.store, l.price)}% less</span>}</span><b className="num">{money(l.amount * l.price)}</b></span></li>)}</ul>
                    <Pairs rows={[['There in', q.days === 0 ? 'The same day' : `${q.days} ${q.days === 1 ? 'day' : 'days'}`], ['Good until', q.until && day(q.until)], ['You can pay', mine.map((p) => p.title).join(', ')], ['Send back unopened', q.returnDays === 0 ? 'Not possible' : `Within ${q.returnDays} days`], ['They write', q.words]]} />
                </>}
                {q.reason && <Pairs rows={[['Why', q.reason]]} />}
                {open === 'no' ? <SayWhy label="Why not?" hint="The vendor can read it" button="Say no" icon={X} busy={false} error={error} onSend={(reason) => post('no', { reason })} onBack={() => setOpen('')} />
                    : open === 'yes' ? <div className="grid gap-3 rounded-2xl bg-k-tint p-4"><p className="font-semibold">How do you pay {q.vendor.name}?</p>{mine.map((p) => <Choice key={p.key} on={way === p.key} title={p.title} note={p.key === 'later' ? `Within ${q.payDays} days after it came` : undefined} onPick={() => { setWay(p.key); setError(undefined); }} />)}{error && <p role="alert" className="font-semibold text-bad">{error}</p>}<div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={Check} className="min-h-14" onClick={() => post('yes', { version: q.version, total: q.total!, way: way as PayWayKey })}>Order for {money(q.total!)}</Button><Button quiet className="min-h-14" onClick={() => setOpen('')}>Back</Button></div></div>
                        : <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                            {q.stage === 'sent' && !q.over && (q.mayYes ? <Button icon={Check} className="min-h-14" onClick={() => setOpen('yes')}>Take this one</Button> : <Button icon={Hand} className="min-h-14" disabled={q.asked} onClick={() => post('ask')}>{q.asked ? 'They have a message' : 'Ask for a yes'}</Button>)}
                            {['asked', 'sent'].includes(q.stage) && <Button quiet icon={X} className="min-h-14" onClick={() => setOpen('no')}>{q.stage === 'sent' ? 'No' : 'Not needed any more'}</Button>}
                            {q.order && <Button icon={ClipboardList} onClick={() => router.visit(`/centre/store/orders/${q.order!.id}`)}>Order {q.order.number}</Button>}
                        </div>}
            </div>
        </Card>
    );
}

/** What each vendor writes, side by side. */
export default function Quote({ ask: a, ...frame }: CentreFrame & { ask: AskFile }) {
    const sent = a.quotes.filter((q) => q.stage === 'sent').length;
    const yes = a.quotes.find((q) => q.stage === 'accepted');
    return (
        <CentreShell at="store" title="Compare prices" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/quotes')}>Prices for you</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{yes ? `You took the price of ${yes.vendor.name}` : sent === 0 ? 'The vendors write now' : sent === 1 ? 'One price is there' : `${sent} prices are there`}</h2><p className="mt-1 text-lg break-words">{a.need}</p><p className="mt-1 flex items-center gap-2"><Clock size={18} aria-hidden />Asked {a.at}</p></section>
            <div className={`mt-4 grid items-start gap-4 ${a.quotes.length > 1 ? 'lg:grid-cols-2' : 'max-w-3xl'} ${a.quotes.length > 2 ? '2xl:grid-cols-3' : ''}`}>{a.quotes.map((q) => <One key={`${q.id}-${q.version}`} q={q} />)}</div>
        </CentreShell>
    );
}
