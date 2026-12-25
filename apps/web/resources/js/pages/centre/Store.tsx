import type { Area } from '@bwm/design';
import { groupTitle, shopSorts, type ShopPage } from '@bwm/domain/shop';
import { router } from '@inertiajs/react';
import { BadgePercent, ListChecks, Package, PackageCheck, Search, Sparkles, Store as StoreIcon, X } from 'lucide-react';
import { useState } from 'react';
import { BuyBar, CompareBar, CompareToggle, useCompare } from '@/kit/buy';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { groupIcons, ProductCard } from '@/kit/store';
import { Tiles } from '@/kit/Tiles';
import { Button } from '@/kit/ui';

const chip = (on: boolean) => `inline-flex min-h-11 items-center gap-2 rounded-full border-2 px-4 font-semibold ${on ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`;

export default function Store({ basket, needs, groups, products, found, page, pages, vendor, filters: f, numbers: n, ...frame }: CentreFrame & ShopPage & { basket: number; needs: { key: string; title: string; area: Area }[] }) {
    const compare = useCompare();
    const [find, setFind] = useState(f.find);
    const ask = (change: Partial<typeof f> & { page?: number }) => {
        const next = { ...f, find, page: 1, ...change };
        router.get('/centre/store', Object.fromEntries(Object.entries({ ...next, here: next.here ? 1 : '', sort: next.sort === 'new' ? '' : next.sort, page: next.page > 1 ? next.page : '' }).filter(([, v]) => v !== '')), { preserveState: true, preserveScroll: !change.page });
    };
    const narrowed = !!(f.find || f.group || f.vendor || f.here);
    return (
        <CentreShell at="store" title="Store" frame={frame}>
            <BuyBar count={basket}>{frame.new.includes('quotes') && <Button quiet icon={BadgePercent} onClick={() => router.visit('/centre/quotes')}>Your own price</Button>}</BuyBar>
            <section className="hero rounded-3xl p-5 lg:p-7">
                <h2 className="text-3xl">{vendor ? vendor.name : 'What do you need?'}</h2>
                <p className="mt-1 text-lg">Every vendor and every product here was checked by us. You pay the vendor, and we take nothing.</p>
                <form role="search" className="mt-4 flex max-w-2xl flex-wrap items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); ask({}); }}>
                    <div className="min-w-52 flex-1"><label htmlFor="find">Name, brand or use</label><input id="find" type="search" className="!min-h-14" value={find} onChange={(e) => setFind(e.target.value)} placeholder="For example: gloves" /></div>
                    <Button type="submit" icon={Search} className="min-h-14 max-sm:w-full">Find</Button>
                </form>
            </section>
            {!narrowed && <section aria-label="Lists for a job" className="mt-4 flex flex-wrap items-center gap-2"><span className="w-full font-semibold sm:w-auto sm:pr-1">Start with a list:</span>{needs.map((need) => <button key={need.key} type="button" data-area={need.area} onClick={() => router.visit(`/centre/store/needs/${need.key}`)} className="inline-flex min-h-11 items-center gap-2 rounded-full bg-k-tint px-4 font-semibold text-k-ink hover:brightness-95"><ListChecks size={18} aria-hidden />{need.title}</button>)}</section>}
            {!narrowed && <Tiles tiles={[
                { area: 'store', icon: Package, value: String(n.products), label: 'Products' }, { area: 'centres', icon: StoreIcon, value: String(n.vendors), label: 'Vendors', note: 'Company and licences checked' },
                { area: 'money', icon: PackageCheck, value: String(n.here), label: 'In stock', note: 'Can be sent now' }, { area: 'control', icon: Sparkles, value: String(n.newest), label: 'New', note: 'Last 30 days' },
            ]} />}
            {(groups.length > 0 || f.group) && <div role="group" aria-label="Groups" className="mt-4 flex flex-wrap gap-2">
                <button type="button" aria-pressed={!f.group} onClick={() => ask({ group: '' })} className={chip(!f.group)}>All</button>
                {(groups.some((g) => g.key === f.group) || !f.group ? groups : [...groups, { key: f.group, count: 0 }]).map((g) => { const Icon = groupIcons[g.key] ?? Package; return <button key={g.key} type="button" aria-pressed={f.group === g.key} onClick={() => ask({ group: f.group === g.key ? '' : g.key })} className={chip(f.group === g.key)}><Icon size={19} aria-hidden />{groupTitle(g.key)} <span className="font-normal">{g.count}</span></button>; })}
            </div>}
            <div className="mt-4 flex flex-wrap items-end justify-between gap-3">
                <p role="status" className="text-lg"><b>{found}</b> {found === 1 ? 'product' : 'products'}{f.find && <> for “{f.find}”</>}</p>
                <div className="flex flex-wrap items-center gap-2">
                    {vendor && <button type="button" onClick={() => ask({ vendor: '' })} className={chip(true)} aria-label={`Only ${vendor.name}. Show all vendors`}>{vendor.name}<X size={18} aria-hidden /></button>}
                    <button type="button" aria-pressed={f.here} onClick={() => ask({ here: !f.here })} className={chip(f.here)}>Only in stock</button>
                    <select aria-label="Order" className="!w-auto !min-h-11" value={f.sort} onChange={(e) => ask({ sort: e.target.value as typeof f.sort })}>{Object.entries(shopSorts).map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select>
                </div>
            </div>
            {products.length === 0
                ? <div className="mt-4 rounded-3xl bg-k-tint p-5"><p className="font-head text-xl font-bold">{narrowed ? 'Nothing found' : 'The store is still empty'}</p><p className="mt-1">{narrowed ? 'Try a shorter word, or another name for it.' : 'The first vendors are being checked.'}</p>{narrowed && <Button quiet className="mt-3" onClick={() => { setFind(''); router.get('/centre/store'); }}>Show everything</Button>}</div>
                : <ul className="mt-4 grid gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-4">{products.map((p) => <li key={p.id} className="flex min-w-0 flex-col"><div className="flex-1"><ProductCard p={p} go={() => router.visit(`/centre/store/${p.id}`)} /></div><CompareToggle p={p} c={compare} /></li>)}</ul>}
            {pages > 1 && <nav aria-label="Pages" className="mt-5 flex items-center justify-center gap-3"><Button quiet disabled={page <= 1} onClick={() => ask({ page: page - 1 })}>Back</Button><span>Page {page} of {pages}</span><Button quiet disabled={page >= pages} onClick={() => ask({ page: page + 1 })}>Next</Button></nav>}
            <CompareBar c={compare} />
        </CentreShell>
    );
}
