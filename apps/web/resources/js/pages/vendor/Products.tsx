import { groupTitle, stockWords } from '@bwm/domain/shop';
import { router } from '@inertiajs/react';
import { BadgeCheck, Clock, Package, PackageX, PencilLine, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { List } from '@/kit/List';
import { money } from '@/kit/money';
import { Photo } from '@/kit/store';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';
import { ProductState, VendorShell, type ProductLine, type VendorFrame } from '@/kit/VendorShell';

export default function Products({ products, ...frame }: VendorFrame & { products: ProductLine[] }) {
    const [find, setFind] = useState('');
    const count = (test: (p: ProductLine) => boolean) => String(products.filter(test).length);
    const rows = products.filter((p) => `${p.name} ${p.brand} ${p.number}`.toLowerCase().includes(find.trim().toLowerCase()));
    return (
        <VendorShell at="products" title="Products" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{products.length === 0 ? 'Add your first product' : 'Your products'}</h2><p className="mt-1 text-lg">Words and photos need our yes. Price and stock you change yourself.</p></div>
                <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/vendor/products/new')}>Add a product</Button>
                <Button quiet icon={PackageX} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/vendor/recalls')}>Call back</Button>
            </section>
            <Tiles tiles={[
                { area: 'money', icon: BadgeCheck, value: count((p) => p.state === 'open'), label: 'In the store' }, { area: 'day', icon: Clock, value: count((p) => p.stage === 'waiting'), label: 'Being checked' },
                { area: 'setup', icon: PencilLine, value: count((p) => p.stage === 'draft'), label: 'Not sent yet' }, { area: 'support', icon: X, value: count((p) => p.stage === 'refused'), label: 'To correct' },
            ]} />
            <Card title="All products" className="mt-4">
                {products.length > 6 && <div className="mb-4 max-w-md"><label htmlFor="find">Find</label><input id="find" type="search" value={find} onChange={(e) => setFind(e.target.value)} placeholder="Name, brand or number" /></div>}
                <List rows={rows} id={(p) => p.id} caption="Products" empty={find ? 'Nothing found.' : 'No products yet.'} columns={[
                    { title: 'Product', cell: (p) => <span className="flex min-w-0 items-center gap-3"><Photo src={p.photo} alt="" group={p.group} className="size-14 shrink-0 rounded-xl !object-cover" /><span className="min-w-0"><b className="font-head text-lg break-words">{p.name}</b><span className="block text-mute">{groupTitle(p.group)}</span></span></span> },
                    { title: 'Price', right: true, cell: (p) => <b>{money(p.price)}</b> },
                    { title: 'Stock', cell: stockWords },
                    { title: 'State', cell: (p) => <ProductState p={p} /> },
                    { title: '', right: true, cell: (p) => <Button quiet icon={Package} className="!min-h-11" aria-label={`Open ${p.name}`} onClick={() => router.visit(`/vendor/products/${p.id}`)}>Open</Button> },
                ]} />
            </Card>
        </VendorShell>
    );
}
