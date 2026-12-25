import type { PayWayKey, RequestFile } from '@bwm/domain/order';
import { router } from '@inertiajs/react';
import { Ban, Check, ClipboardList, Hourglass, MapPin, RotateCcw, Truck, X } from 'lucide-react';
import { useState } from 'react';
import { VendorGoods } from '@/kit/buy';
import { CentreShell } from '@/kit/CentreShell';
import { money } from '@/kit/money';
import { SayWhy } from '@/kit/order';
import type { CentreFrame } from '@/kit/page';
import { Button, Card } from '@/kit/ui';

export default function Buy({ request: r, ...frame }: CentreFrame & { request: RequestFile }) {
    const [amounts, setAmounts] = useState<Record<string, number>>({});
    // One way only: nothing to choose.
    const [ways, setWays] = useState<Record<string, PayWayKey>>(() => Object.fromEntries(r.vendors.filter((v) => v.ways.length === 1).map((v) => [v.vendor.id, v.ways[0]!])));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [refusing, setRefusing] = useState(false);
    const waits = r.state === 'waiting';
    const lines = r.vendors.flatMap((v) => v.lines);
    const total = waits ? lines.reduce((sum, l) => sum + (amounts[l.product.id] ?? l.amount) * l.product.price, 0) : r.total;
    const open = r.vendors.filter((v) => v.lines.some((l) => (amounts[l.product.id] ?? l.amount) > 0));
    const send = (step: 'yes' | 'no' | 'withdraw', data: Record<string, unknown> = {}) => router.post(`/centre/store/requests/${r.id}/${step}`, data as never, { preserveScroll: 'errors', onStart: () => setBusy(true), onError: (e) => setErrors(e), onFinish: () => setBusy(false) });
    const buy = () => {
        const missing = Object.fromEntries(open.filter((v) => !ways[v.vendor.id]).map((v) => [v.vendor.id, `Choose how you pay ${v.vendor.name}.`]));
        setErrors(missing);
        if (Object.keys(missing).length === 0) send('yes', { total, ways: Object.fromEntries(open.map((v) => [v.vendor.id, ways[v.vendor.id]])), amounts });
    };
    const head = { waiting: r.mayAnswer ? [r.mine ? 'Check and buy' : `${r.asker} asks to buy`, r.why || 'Choose how to pay, then say yes.'] : ['Waits for a yes', 'You get an answer here. Nothing is ordered yet.'], approved: ['Ordered', `${r.answeredBy} said yes.`], refused: ['The answer is no', `${r.answeredBy}: ${r.reason}`], withdrawn: ['Taken back', 'Nothing was ordered.'] }[r.state] as [string, string];
    return (
        <CentreShell at="store" title="Buy" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ClipboardList} onClick={() => router.visit('/centre/store/orders')}>All orders</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <span className="grid size-14 shrink-0 place-items-center rounded-2xl bg-white">{waits ? <Hourglass size={28} aria-hidden /> : r.state === 'approved' ? <Check size={28} aria-hidden /> : <Ban size={28} aria-hidden />}</span>
                <div className="min-w-52 flex-1"><h2 className="text-3xl break-words">{head[0]}</h2><p className="mt-1 text-lg break-words">{head[1]}</p><p className="text-mute">{r.asker}, {r.at}</p></div>
                <b className="num text-4xl">{money(total)}</b>
            </section>
            <div className="mt-4 grid gap-4">
                {r.gone.length > 0 && <Card area="support" title="Not in the store any more" note={r.mine ? 'Take this request back, and ask again without it.' : 'Say no, so it can be asked again without it.'}><ul>{r.gone.map((g) => <li key={g.id}><b>{g.name}</b></li>)}</ul></Card>}
                {r.vendors.map((v) => <VendorGoods key={v.vendor.id} v={v} amounts={amounts} onAmount={r.mayAnswer ? (p, n) => setAmounts((a) => ({ ...a, [p]: n })) : undefined} way={ways[v.vendor.id] ?? ''} onWay={r.mayAnswer ? (w) => { setWays((o) => ({ ...o, [v.vendor.id]: w })); setErrors({}); } : undefined} error={errors[v.vendor.id] ?? errors[`ways.${v.vendor.id}`]} />)}
                {r.done.length > 0 && <Card title={r.state === 'approved' ? 'What was ordered' : 'What was asked'}><ul className="grid gap-2">{r.done.map((l) => <li key={l.name} className="flex justify-between gap-3"><span className="min-w-0 break-words">{l.amount} × {l.name}</span><b className="num shrink-0">{money(l.sum)}</b></li>)}</ul></Card>}
                {r.orders.length > 0 && <Card title="Orders" note="One for each vendor"><div className="flex flex-wrap gap-2.5 max-sm:*:w-full">{r.orders.map((o) => <Button key={o.id} quiet icon={Truck} onClick={() => router.visit(`/centre/store/orders/${o.id}`)}>Order {o.number}, {o.vendor}</Button>)}</div></Card>}
                {waits && <Card title="Where it goes"><p className="flex items-start gap-3"><MapPin size={22} aria-hidden className="mt-0.5 shrink-0" /><span className="min-w-0 break-words whitespace-pre-line"><b>{r.delivery.address}</b>{'\n'}{r.delivery.person}, {r.delivery.phone}{r.delivery.note && `\n${r.delivery.note}`}</span></p></Card>}
                {waits && (refusing
                    ? <SayWhy label="Why not?" hint="The person who asked can read it" button="Say no" icon={X} busy={busy} error={errors.reason} onSend={(reason) => send('no', { reason })} onBack={() => setRefusing(false)} />
                    : <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                        {r.mayAnswer && <Button icon={Check} className="min-h-14 sm:min-w-72" disabled={busy || r.gone.length > 0 || total === 0} onClick={buy}>Yes, order for {money(total)}</Button>}
                        {r.mine ? <Button quiet icon={RotateCcw} className="min-h-14" disabled={busy} onClick={() => send('withdraw')}>Take it back</Button> : r.mayAnswer && <Button quiet icon={X} className="min-h-14" onClick={() => setRefusing(true)}>No</Button>}
                    </div>)}
            </div>
        </CentreShell>
    );
}
