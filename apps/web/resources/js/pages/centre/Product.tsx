import type { ShopProduct } from '@bwm/domain/shop';
import { router } from '@inertiajs/react';
import { ArrowLeft, Store } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { ProductCard, ProductFace } from '@/kit/store';
import { Button, Card } from '@/kit/ui';

export default function Product({ product: p, ...frame }: CentreFrame & { product: ShopProduct }) {
    return (
        <CentreShell at="store" title="Product" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => (window.history.length > 1 ? window.history.back() : router.visit('/centre/store'))}>Back</Button><Button quiet icon={Store} onClick={() => router.visit(`/centre/store?vendor=${p.vendor.id}`)}>All of {p.vendor.name}</Button></div>
            <Card><ProductFace key={p.id} p={p} /></Card>
            {p.similar.length > 0 && <Card title="Similar products" note="Same group, near this price" className="mt-4"><ul className="grid gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-4">{p.similar.map((s) => <li key={s.id} className="min-w-0"><ProductCard p={s} go={() => router.visit(`/centre/store/${s.id}`)} /></li>)}</ul></Card>}
        </CentreShell>
    );
}
