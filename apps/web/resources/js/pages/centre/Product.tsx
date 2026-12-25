import type { ShopProduct } from '@bwm/domain/shop';
import { router } from '@inertiajs/react';
import { ArrowLeft, BadgePercent, ShoppingBasket, Store } from 'lucide-react';
import { useState } from 'react';
import { BuyBar } from '@/kit/buy';
import { CentreShell } from '@/kit/CentreShell';
import { money } from '@/kit/money';
import { Amount } from '@/kit/order';
import type { CentreFrame } from '@/kit/page';
import { ProductCard, ProductFace } from '@/kit/store';
import { Button, Card } from '@/kit/ui';

export default function Product({ product: p, basket, ...frame }: CentreFrame & { product: ShopProduct; basket: number }) {
    const [amount, setMany] = useState(1);
    const [busy, setBusy] = useState(false);
    const put = () => router.put('/centre/store/basket', { product: p.id, amount }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <CentreShell at="store" title="Product" frame={frame}>
            <BuyBar count={basket}><Button quiet icon={ArrowLeft} onClick={() => (window.history.length > 1 ? window.history.back() : router.visit('/centre/store'))}>Back</Button><Button quiet icon={Store} onClick={() => router.visit(`/centre/store?vendor=${p.vendor.id}`)}>All of {p.vendor.name}</Button></BuyBar>
            <section aria-label="Buy" className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-k-tint p-4"><Amount value={amount} name={p.name} onChange={setMany} /><b className="num text-xl">{money(amount * p.price)}</b><Button icon={ShoppingBasket} className="min-h-14 flex-1 max-sm:w-full sm:max-w-sm" disabled={busy} onClick={put}>Put in the basket</Button>{frame.new.includes('quotes') && <Button quiet icon={BadgePercent} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/quotes/new?product=${p.id}&amount=${amount}`)}>Ask for a price</Button>}</section>
            <Card><ProductFace key={p.id} p={p} /></Card>
            {p.similar.length > 0 && <Card title="Similar products" note="Same group, near this price" className="mt-4"><ul className="grid gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-4">{p.similar.map((s) => <li key={s.id} className="min-w-0"><ProductCard p={s} go={() => router.visit(`/centre/store/${s.id}`)} /></li>)}</ul></Card>}
        </CentreShell>
    );
}
