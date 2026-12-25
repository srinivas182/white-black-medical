import { payWays, type BasketVendor, type PayWayKey } from '@bwm/domain/order';
import { stockWords, type ShopLine } from '@bwm/domain/shop';
import { router } from '@inertiajs/react';
import { ClipboardList, Scale, ShoppingBasket, Trash2, TriangleAlert, X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { money } from './money';
import { Amount } from './order';
import { Photo } from './store';
import { Button, Card } from './ui';

/** On every page of the store: the way to the basket and to the orders. */
export function BuyBar({ count, inOrders, children }: { count: number; inOrders?: boolean; children?: ReactNode }) {
    return (
        <div className="mb-4 flex flex-wrap gap-2.5">
            {children}
            <span className="flex justify-end gap-2.5 max-sm:w-full max-sm:*:flex-1 sm:ml-auto">{!inOrders && <Button quiet icon={ClipboardList} onClick={() => router.visit('/centre/store/orders')}>Orders</Button>}<Button quiet={count === 0} icon={ShoppingBasket} onClick={() => router.visit('/centre/store/basket')}>Basket{count > 0 && ` (${count})`}</Button></span>
        </div>
    );
}

export const setAmount = (product: string, amount: number, quiet = true): void => router.put('/centre/store/basket', { product, amount, quiet }, { preserveScroll: true, preserveState: true });

const key = 'bwm-compare';
const read = (): ShopLine[] => { try { return JSON.parse(sessionStorage.getItem(key) ?? '[]') as ShopLine[]; } catch { return []; } };

/** Up to three products next to each other. The choice lasts while the window is open. */
export function useCompare() {
    const [chosen, setChosen] = useState<ShopLine[]>(read);
    const save = (next: ShopLine[]) => { setChosen(next); try { sessionStorage.setItem(key, JSON.stringify(next)); } catch { /* storage is blocked: it lasts for this page */ } };
    return { chosen, has: (id: string) => chosen.some((p) => p.id === id), toggle: (p: ShopLine) => save(chosen.some((c) => c.id === p.id) ? chosen.filter((c) => c.id !== p.id) : [...chosen, p].slice(-3)), clear: () => save([]) };
}
export type Compare = ReturnType<typeof useCompare>;

export function CompareBar({ c }: { c: Compare }) {
    if (c.chosen.length === 0) return null;
    return (
        <section aria-label="Compare" className="sticky bottom-24 z-10 mt-4 flex flex-wrap items-center gap-2.5 rounded-3xl border-[1.5px] border-line bg-white p-3 shadow-lg lg:bottom-4">
            <ul className="flex min-w-0 flex-1 flex-wrap gap-2">{c.chosen.map((p) => <li key={p.id} className="min-w-0"><button type="button" aria-label={`Take ${p.name} out of the comparison`} onClick={() => c.toggle(p)} className="flex min-h-11 max-w-56 items-center gap-2 rounded-full bg-k-tint px-3.5"><span className="truncate">{p.name}</span><X size={17} aria-hidden className="shrink-0" /></button></li>)}</ul>
            <Button icon={Scale} disabled={c.chosen.length < 2} onClick={() => router.visit(`/centre/store/compare?of=${c.chosen.map((p) => p.id).join(',')}`)}>{c.chosen.length < 2 ? 'Choose one more' : `Compare ${c.chosen.length}`}</Button>
        </section>
    );
}

export const CompareToggle = ({ p, c }: { p: ShopLine; c: Compare }) => <button type="button" aria-pressed={c.has(p.id)} aria-label={`Compare ${p.name}`} onClick={() => c.toggle(p)} className={`mt-1.5 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-2xl border-[1.5px] px-3 font-semibold ${c.has(p.id) ? 'border-k bg-k-tint text-k-ink' : 'border-line hover:border-k-light'}`}><Scale size={18} aria-hidden />{c.has(p.id) ? 'Chosen' : 'Compare'}</button>;

/** The goods of one vendor. One vendor is one order. */
export function VendorGoods({ v, amounts, onAmount, least = 0, way, onWay, error }: { v: BasketVendor; amounts?: Record<string, number>; onAmount?: (product: string, n: number) => void; least?: number; way?: PayWayKey | ''; onWay?: (w: PayWayKey) => void; error?: string }) {
    const of = (id: string, n: number) => amounts?.[id] ?? n;
    return (
        <Card area="store" title={v.vendor.name} note={`One order. The vendor answers within ${v.answerDays} working ${v.answerDays === 1 ? 'day' : 'days'}.`} action={<b className="num text-xl">{money(v.lines.reduce((sum, l) => sum + of(l.product.id, l.amount) * l.product.price, 0))}</b>}>
            <ul className="grid gap-3.5">{v.lines.map(({ product: p, amount, before }) => {
                const n = of(p.id, amount);
                return (
                    <li key={p.id} className={`flex flex-wrap items-center gap-3 border-b border-line pb-3.5 ${n === 0 ? 'opacity-60' : ''}`}>
                        <Photo src={p.photo} alt="" group={p.group} className="size-16 shrink-0 rounded-xl !object-cover" />
                        <span className="min-w-40 flex-1"><button type="button" onClick={() => router.visit(`/centre/store/${p.id}`)} className="flex min-h-11 items-center text-left font-head text-lg leading-tight font-bold break-words underline-offset-4 hover:underline">{p.name}</button><span className="text-mute">{money(p.price)} {p.unit}. {stockWords(p)}</span>{before !== null && <b className="mt-1 flex items-center gap-1.5 text-[#8a5200]"><TriangleAlert size={17} aria-hidden />The price was {money(before)}</b>}</span>
                        {onAmount ? <Amount value={n} least={least} name={p.name} onChange={(next) => onAmount(p.id, next)} /> : <span className="num">{n} ×</span>}
                        <b className="num w-20 text-right text-lg sm:w-24">{money(n * p.price)}</b>
                        {onAmount && least > 0 && <button type="button" aria-label={`Take ${p.name} out`} onClick={() => onAmount(p.id, 0)} className="grid size-11 place-items-center rounded-2xl border-[1.5px] border-line hover:bg-k-tint"><Trash2 size={19} aria-hidden /></button>}
                    </li>
                );
            })}</ul>
            {onWay && <fieldset className="mt-4"><legend className="mb-2 font-semibold">How you pay {v.vendor.name}</legend>
                <div className="grid gap-2.5 sm:grid-cols-3">{payWays.filter((w) => v.ways.includes(w.key)).map((w) => <label key={w.key} className={`flex min-h-14 cursor-pointer items-start gap-3 rounded-2xl border-2 p-3 font-normal ${way === w.key ? 'border-k bg-k-tint' : 'border-line'}`}><input type="radio" name={`way-${v.vendor.id}`} checked={way === w.key} onChange={() => onWay(w.key)} className="mt-1 !size-5 shrink-0" /><span><b className="block">{w.title}</b><span className="text-mute">{w.key === 'later' ? `Within ${v.payDays} days after it arrives` : w.note}</span></span></label>)}</div>
                {error && <p role="alert" className="mt-2 font-semibold text-bad">{error}</p>}
            </fieldset>}
        </Card>
    );
}
