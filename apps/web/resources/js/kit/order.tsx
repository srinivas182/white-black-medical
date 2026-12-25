import type { Area } from '@bwm/design';
import { orderStep, orderSteps, payStateTitle, payTitle, reasonTitle, returnTitle, stageTitle, type OrderFile, type OrderRow, type OrderStage, type ReturnFile, type ReturnStage } from '@bwm/domain/order';
import { BadgeCheck, Ban, Check, Clock, Gavel, Hourglass, MapPin, Minus, PackageCheck, Phone, Plus, RotateCcw, Truck, X, type LucideIcon } from 'lucide-react';
import { useId, useState, type ReactNode } from 'react';
import { WayCard } from './goods';
import { day, money } from './money';
import { Photo } from './store';
import { Button, Card, Field, IconBox, Pill, Steps } from './ui';

const stages: Record<OrderStage, [Area, LucideIcon]> = { sent: ['day', Hourglass], accepted: ['centres', BadgeCheck], on_way: ['store', Truck], received: ['money', PackageCheck], cancelled: ['control', Ban], refused: ['support', X] };
export function OrderPill({ o }: { o: Pick<OrderRow, 'stage'> }) { const [area, icon] = stages[o.stage]; return <Pill area={area} icon={icon}>{stageTitle(o.stage)}</Pill>; }
export function PayPill({ o }: { o: Pick<OrderRow, 'pay' | 'stage'> }) { const words = payStateTitle(o); return words && <Pill area={{ open: 'day', said: 'centres', paid: 'money' }[o.pay] as Area} icon={o.pay === 'paid' ? Check : Clock}>{words}</Pill>; }

/** How many. The server decides, and 0 takes it out. */
export function Amount({ value, least = 1, most = 999, name, onChange }: { value: number; least?: number; most?: number; name: string; onChange: (n: number) => void }) {
    const [typed, setTyped] = useState<string | null>(null);
    const id = useId();
    const go = (n: number) => { setTyped(null); if (n !== value) onChange(Math.max(least, Math.min(most, n))); };
    const button = 'grid size-11 shrink-0 place-items-center rounded-2xl border-[1.5px] border-line bg-white hover:bg-k-tint disabled:opacity-40';
    return (
        <span role="group" aria-label={`How many: ${name}`} className="inline-flex items-center gap-1.5">
            <button type="button" className={button} disabled={value <= least} aria-label={`One less of ${name}`} onClick={() => go(value - 1)}><Minus size={19} aria-hidden /></button>
            <input id={id} aria-label={`Number of ${name}`} inputMode="numeric" className="num !min-h-11 !w-16 !px-1 text-center" value={typed ?? value} onChange={(e) => setTyped(e.target.value.replace(/\D/g, '').slice(0, 3))} onBlur={() => typed !== null && go(typed === '' ? value : Number(typed))} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); e.currentTarget.blur(); } }} />
            <button type="button" className={button} disabled={value >= most} aria-label={`One more of ${name}`} onClick={() => go(value + 1)}><Plus size={19} aria-hidden /></button>
        </span>
    );
}

/** One line of words before a step that the other side reads. */
export function SayWhy({ label, hint, button, icon, busy, error, start = '', onSend, onBack }: { label: string; hint: string; button: string; icon: LucideIcon; busy: boolean; error?: string; start?: string; onSend: (words: string) => void; onBack: () => void }) {
    const [words, setWords] = useState(start);
    const id = useId();
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); onSend(words); }}>
            <Field label={label} htmlFor={id} error={error}><input id={id} autoComplete="off" autoFocus maxLength={300} value={words} placeholder={hint} onChange={(e) => setWords(e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5 max-sm:*:flex-auto"><Button type="submit" icon={icon} disabled={busy}>{button}</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

const returnLook: Record<ReturnStage, [Area, LucideIcon]> = { asked: ['day', Hourglass], agreed: ['centres', BadgeCheck], no: ['support', X], settled: ['store', Check], closed: ['money', Check], withdrawn: ['control', RotateCcw], referee: ['setup', Gavel] };
const wantWords = (r: ReturnFile): string => (r.wants === 'new' ? 'New goods' : r.off ? `${money(r.amount)} comes off what is to pay` : `${money(r.amount)} back`);

/** Goods that go back, with what each side said. */
export function ReturnCard({ r, photo, children }: { r: ReturnFile; /** Where the photo of the goods is. */ photo?: string; children?: ReactNode }) {
    const [area, icon] = returnLook[r.stage];
    const said: [string, string | null][] = [['Centre', r.words || null], ['Vendor', r.how ?? r.answer], ['Centre to HQ', r.asked], ['Decision of HQ', r.judge]];
    return (
        <Card area={area} title={reasonTitle(r.reason)} note={`${r.lines.map((l) => `${l.amount} × ${l.name}`).join(', ')}. ${r.at}`} action={<Pill area={area} icon={icon}>{returnTitle(r.stage)}</Pill>} className="mt-4">
            <p><b>{wantWords(r)}</b>{r.due && ['asked', 'agreed'].includes(r.stage) && <span className="text-mute">. The vendor has time until {day(r.due)}.</span>}</p>
            <dl className="mt-2.5 grid gap-2">{said.filter(([, text]) => text).map(([who, text]) => <div key={who} className="rounded-2xl bg-k-tint px-3.5 py-2.5"><dt className="text-mute">{who}</dt><dd className="break-words">{text}</dd></div>)}</dl>
            {photo !== undefined && <WayCard w={r.way} photo={photo} />}
            {children && <div className="mt-3.5 grid gap-2.5">{children}</div>}
        </Card>
    );
}

export function OrderHead({ o, title, text, children }: { o: OrderFile; title: string; text: string; children?: ReactNode }) {
    const step = orderStep(o.stage);
    return (
        <section className="hero rounded-3xl p-5 lg:p-7">
            <div className="flex flex-wrap items-center gap-2"><OrderPill o={o} /><PayPill o={o} />{o.late && <Pill area="support" icon={Clock}>Late</Pill>}</div>
            <h2 className="mt-3 text-3xl break-words">{title}</h2>
            <p className="mt-1 text-lg break-words">{text}</p>
            {step !== null && <div className="mt-4 max-w-2xl"><Steps names={orderSteps} current={step} /></div>}
            {children && <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">{children}</div>}
        </section>
    );
}

export function OrderGoods({ o }: { o: OrderFile }) {
    return (
        <Card title="Goods" note={`Order ${o.number}, ${o.at}`}>
            <ul className="grid gap-3">{o.lines.map((l) => (
                <li key={l.id} className="flex items-center gap-3 border-b border-line pb-3 last:border-0">
                    <Photo src={l.photo} alt="" className="size-14 shrink-0 rounded-xl !object-cover" />
                    <span className="min-w-0 flex-1"><b className="block font-head text-lg leading-tight break-words">{l.name}</b><span className="text-mute break-words">{l.amount} × {money(l.price)}, {l.unit}{l.code && `, code ${l.code}`}{l.batch && `, batch ${l.batch}`}</span></span>
                    <b className="num shrink-0 text-lg">{money(l.sum)}</b>
                </li>
            ))}</ul>
            <p className="mt-3 flex items-baseline justify-between gap-3 font-head text-xl font-bold"><span>Total</span><span className="num">{money(o.total)}</span></p>
            <p className="text-mute">{o.vat === null ? 'This vendor charges no VAT.' : `With ${money(o.vat)} VAT inside.`} {payTitle(o.way)}.{o.invoice && ` Invoice of the vendor: ${o.invoice}.`}</p>
        </Card>
    );
}

export function OrderPlace({ o, side }: { o: OrderFile; side: 'centre' | 'vendor' }) {
    const d = o.delivery;
    if (!d.address) return null;
    const lines: [LucideIcon, Area, string, string][] = [
        [MapPin, 'store', d.address, d.note], [Phone, 'centres', d.person, d.phone],
        ...(o.deliverBy ? [[Truck, 'money', `At the latest ${day(o.deliverBy)}`, o.carrier ?? 'The day that the vendor promised']] as [LucideIcon, Area, string, string][] : []),
        ...(side === 'centre' ? [[Phone, 'support', `Call ${o.contact.name}`, o.contact.phone]] as [LucideIcon, Area, string, string][] : []),
    ];
    return <Card title="Where it goes"><ul className="grid gap-3">{lines.map(([icon, area, title, text]) => <li key={title + text} className="flex items-start gap-3"><IconBox icon={icon} area={area} size={36} /><span className="min-w-0"><b className="block break-words whitespace-pre-line">{title}</b><span className="break-words">{text}</span></span></li>)}</ul></Card>;
}

export const OrderEvents = ({ o }: { o: OrderFile }) => <Card title="What happened" note="Both sides read this" className="mt-4"><ol className="grid gap-3">{o.events.map((e) => <li key={e.id} className="break-words"><b>{e.actor}</b> {e.text}<span className="block text-mute">{e.at}</span></li>)}</ol></Card>;
