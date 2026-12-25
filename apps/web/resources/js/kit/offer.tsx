import type { Area } from '@bwm/design';
import { payTitle, payWays, type OfferFile, type PayWayKey } from '@bwm/domain/order';
import { router } from '@inertiajs/react';
import { Check, Clock, Repeat2, TriangleAlert, X } from 'lucide-react';
import { useState } from 'react';
import { money } from './money';
import { SayWhy } from './order';
import { Photo } from './store';
import { Button, Card, Choice, Pill } from './ui';

const stages: Record<OfferFile['stage'], [Area, typeof Clock, string]> = { open: ['day', Clock, 'The centre decides'], taken: ['money', Check, 'Taken'], no: ['support', X, 'The centre said no'], ended: ['control', Clock, 'Over'] };

/** Another vendor for a late order. With a path the centre can answer it here. */
export function OfferCard({ f, path, late }: { f: OfferFile; path?: string; /** Name of the first vendor and what was ordered there. */ late?: { vendor: string; total: number } }) {
    const [way, setWay] = useState<PayWayKey | ''>(f.ways.length === 1 ? f.ways[0]! : '');
    const [read, setRead] = useState(false);
    const [no, setNo] = useState(false);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [area, icon, words] = stages[f.stage];
    const send = (word: 'yes' | 'no', data: Record<string, string | number | boolean>) => router.post(`${path}/${f.id}/${word}`, data, { onStart: () => { setBusy(true); setErrors({}); }, onError: setErrors, onFinish: () => setBusy(false) });
    const answers = !!path && f.may;
    return (
        <Card area="centres" title={answers ? `${f.vendor} can deliver it` : `Offer of ${f.vendor}`} note={f.stage === 'open' ? `Found by Black and White Medicals. Good until ${f.until}.` : undefined} action={answers ? undefined : <Pill area={area} icon={icon}>{words}</Pill>} className="mt-4">
            <p className="rounded-2xl bg-k-tint p-3.5 break-words">{f.why}</p>
            <ul className="mt-3 grid gap-3">{f.lines.map((l) => <li key={l.product.id} className="flex items-center gap-3"><Photo src={l.product.photo} alt="" className="size-14 shrink-0 rounded-xl !object-cover" /><span className="min-w-0 flex-1"><b className="block break-words">{l.amount} × {l.product.name}</b><span className="text-mute break-words">{money(l.product.price)}, {l.product.unit}, there in {l.product.days} days. In place of {l.for}{l.before !== null && `. It was ${money(l.before)} when we offered it`}</span></span><b className="num shrink-0">{money(l.sum)}</b></li>)}</ul>
            <p className="mt-3 flex flex-wrap items-baseline justify-between gap-x-4 font-head text-xl font-bold"><span>Total</span><span className="num">{money(f.total)}</span></p>
            {late && f.stage === 'open' && <p className="text-mute">{late.vendor} asked {money(late.total)}.</p>}
            {f.answer && <p className="mt-3 break-words"><b>The centre:</b> {f.answer}</p>}
            {answers && (no ? <div className="mt-4"><SayWhy label="Why not?" hint="We look for something better" button="Stay with the first vendor" icon={X} busy={busy} error={errors.reason} onSend={(reason) => send('no', { reason })} onBack={() => setNo(false)} /></div> : <div className="mt-4 grid gap-4">
                <fieldset><legend className="mb-2 font-semibold">How do you pay {f.vendor}?</legend><div className="grid gap-2.5 sm:grid-cols-3">{payWays.filter((w) => f.ways.includes(w.key)).map((w) => <Choice key={w.key} on={way === w.key} title={payTitle(w.key)} note={w.note} onPick={() => { setWay(w.key); setErrors({}); }} />)}</div>{errors.way && <p role="alert" className="mt-2 font-semibold text-bad">{errors.way}</p>}</fieldset>
                {f.paid && <div className="rounded-2xl bg-[#fff1cf] p-3.5"><p className="flex items-start gap-3"><TriangleAlert aria-hidden className="mt-0.5 shrink-0" /><span><b>You have paid {late?.vendor ?? 'the first vendor'} already.</b> That vendor has to give {late ? money(late.total) : 'the money'} back to you. The new vendor is paid by itself. We hold no money and cannot move it.</span></p><label className="mt-2 flex min-h-11 items-center gap-3 font-semibold"><input type="checkbox" checked={read} onChange={(e) => setRead(e.target.checked)} className="!size-6 shrink-0" />I have read this</label></div>}
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={Repeat2} className="min-h-14" disabled={busy || (f.paid && !read)} onClick={() => send('yes', { total: f.total, way, understood: read })}>Yes, buy there for {money(f.total)}</Button><Button quiet icon={X} className="min-h-14" onClick={() => setNo(true)}>No, thank you</Button></div>
                <p className="text-mute">With your yes the late order is cancelled free, in the same moment.</p>
            </div>)}
        </Card>
    );
}
