import { cheapest, compareRows } from '@bwm/domain/order';
import { returnWords, stockWords, type ShopProduct } from '@bwm/domain/shop';
import { router } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck } from 'lucide-react';
import { useState } from 'react';
import { BuyBar, setAmount } from '@/kit/buy';
import { CentreShell } from '@/kit/CentreShell';
import { money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Photo } from '@/kit/store';
import { Button, Card } from '@/kit/ui';

export default function Compare({ products, basket, ...frame }: CentreFrame & { products: ShopProduct[]; basket: number }) {
    const [only, setOnly] = useState(false);
    const rows = compareRows(products, { money, stock: stockWords, back: returnWords });
    const best = cheapest(products);
    return (
        <CentreShell at="store" title="Compare" frame={frame}>
            <BuyBar count={basket}><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/store')}>Back to the store</Button></BuyBar>
            {products.length < 2 ? <Card title="Choose two or three products"><p>Tap Compare under a product in the store.</p></Card> : (
                <Card title="Next to each other" note="We checked the licences. What a vendor writes about a product is its own word." action={<Button quiet className="!min-h-11" aria-pressed={only} onClick={() => setOnly(!only)}>{only ? 'Show all rows' : 'Only what differs'}</Button>}>
                    {/* The name of a row stands above it, so three products fit on a phone. */}
                    <table className="w-full table-fixed text-left">
                        <caption className="sr-only">Products next to each other</caption>
                        <thead><tr>{products.map((p, i) => <th key={p.id} id={`p${i}`} scope="col" className="px-1.5 pb-3 align-top font-normal first:pl-0 last:pr-0"><Photo src={p.photos[0] ?? null} alt="" group={p.group} className="h-24 w-full rounded-2xl !object-cover sm:h-40" /><b className="mt-2 block font-head leading-tight break-words sm:text-lg">{p.name}</b>{p.id === best && <span className="mt-1.5 flex items-start gap-1 font-semibold text-[#0b6b45]"><BadgeCheck size={18} aria-hidden className="mt-0.5 shrink-0" />Lowest price</span>}</th>)}</tr></thead>
                        {rows.filter((r) => !only || !r.same).map((r, n) => <tbody key={r.title}>
                            <tr><th id={`r${n}`} scope="rowgroup" colSpan={products.length} className="border-t border-line pt-2.5 font-normal text-mute">{r.title}</th></tr>
                            <tr>{r.values.map((v, i) => <td key={products[i]!.id} headers={`r${n} p${i}`} className={`px-1.5 pt-0.5 pb-2.5 align-top break-words first:pl-0 last:pr-0 ${r.same ? '' : 'font-semibold'}`}>{v}</td>)}</tr>
                        </tbody>)}
                        <tfoot><tr>{products.map((p) => <td key={p.id} className="px-1.5 pt-2 first:pl-0 last:pr-0"><Button className="w-full !px-1" aria-label={`Put ${p.name} of ${p.vendor.name} in the basket`} onClick={() => setAmount(p.id, 1, false)}>Basket</Button><Button quiet className="mt-2 w-full !px-1" aria-label={`Open ${p.name} of ${p.vendor.name}`} onClick={() => router.visit(`/centre/store/${p.id}`)}>Open</Button></td>)}</tr></tfoot>
                    </table>
                </Card>
            )}
        </CentreShell>
    );
}
