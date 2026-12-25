import type { ShopLine } from '@bwm/domain/shop';
import { router } from '@inertiajs/react';
import { ArrowLeft, ListChecks, ShoppingBasket } from 'lucide-react';
import { BuyBar, CompareBar, CompareToggle, setAmount, useCompare } from '@/kit/buy';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { ProductCard } from '@/kit/store';
import { Button, Card } from '@/kit/ui';

export default function Need({ title, items, basket, ...frame }: CentreFrame & { title: string; items: { title: string; products: ShopLine[] }[]; basket: number }) {
    const compare = useCompare();
    const found = items.filter((i) => i.products.length > 0).length;
    return (
        <CentreShell at="store" title={title} frame={frame}>
            <BuyBar count={basket}><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/store')}>Back to the store</Button></BuyBar>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><span className="grid size-14 shrink-0 place-items-center rounded-2xl bg-white"><ListChecks size={28} aria-hidden /></span><div className="min-w-52 flex-1"><h2 className="text-3xl">{title}</h2><p className="mt-1 text-lg">{found} of {items.length} things are in the store. This is a start, not a full list. You decide what your centre needs.</p></div></section>
            {items.map((i) => <Card key={i.title} title={i.title} note={i.products.length ? 'In stock first, then the lowest price' : undefined} className="mt-4">{i.products.length === 0 ? <p>No vendor has this yet.</p> : <ul className="grid gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3">{i.products.map((p) => <li key={p.id} className="flex min-w-0 flex-col"><div className="flex-1"><ProductCard p={p} go={() => router.visit(`/centre/store/${p.id}`)} /></div><div className="grid grid-cols-2 gap-2"><CompareToggle p={p} c={compare} /><Button icon={ShoppingBasket} className="mt-1.5 !min-h-11 !px-2 !text-base" aria-label={`Put ${p.name} of ${p.vendor.name} in the basket`} onClick={() => setAmount(p.id, 1, false)}>Basket</Button></div></li>)}</ul>}</Card>)}
            <CompareBar c={compare} />
        </CentreShell>
    );
}
