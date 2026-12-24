import type { ShopProduct } from '@bwm/domain/shop';
import { groupTitle } from '@bwm/domain/shop';
import { router } from '@inertiajs/react';
import { Check, X } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { ProductFace } from '@/kit/store';
import { Button, Card, Pill } from '@/kit/ui';
import type { VendorStage } from '@/kit/VendorShell';
import { SayNo } from './Vendor';

interface Full { id: string; stage: 'draft' | 'waiting' | 'approved' | 'refused'; reason: string | null; seen: string; words: string; radiation: boolean; vendorStage: VendorStage; now: ShopProduct; before: ShopProduct | null; needs: { title: string; state: 'good' | 'waiting' | 'missing' }[] }
const facts = (p: ShopProduct): [string, string][] => [
    ['Name', p.name], ['Brand', p.brand], ['Code', p.code], ['One is', p.unit], ['Group', groupTitle(p.group)], ['Class', p.kind], ['Sterile', p.sterile ? 'Yes' : 'No'], ['Set up by the vendor', p.setup ? 'Yes' : 'No'], ['Guarantee', `${p.warranty} months`], ['Photos', String(p.photos.length)], ['What it is', p.about], ['Facts', p.facts.map((f) => `${f.title}: ${f.value}`).join('; ')],
];
const look = ['The photo shows this product, and nothing else.', 'The words promise nothing that a maker cannot prove. No cure, no diagnosis.', 'The class fits. When you are not sure, ask for the papers of the maker.', 'No telephone number or website in words or photos.'];

export default function Product({ product: p, ...frame }: HqFrame & { product: Full }) {
    const [no, setNo] = useState(false);
    const [busy, setBusy] = useState(false);
    const old = p.before && new Map(facts(p.before));
    const changes = old ? facts(p.now).filter(([k, v]) => old.get(k) !== v) : [];
    const photos = p.before && p.before.photos.join() !== p.now.photos.join();
    const stops = p.vendorStage !== 'active' ? 'First answer the vendor.' : p.needs.some((n) => n.state !== 'good') ? 'First answer the licence.' : null;
    const path = `/hq/store/products/${p.id}/answer`;
    return (
        <HqShell at="store" title={`Product ${p.now.number}`} frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{p.stage === 'waiting' ? (p.before ? 'A change waits for you' : 'A new product waits for you') : p.stage === 'approved' ? 'This is in the store' : 'The vendor is working on it'}</h2><p className="mt-1 text-lg">{p.now.vendor.name}</p>{p.reason && <p className="mt-1">You said no: {p.reason}</p>}</div>
                <Button quiet className="max-sm:w-full" onClick={() => router.visit(`/hq/store/vendors/${p.now.vendor.id}`)}>Open the vendor</Button>
            </section>
            {p.stage === 'waiting' && (
                <Card title="Your answer" className="mt-4">
                    <div className="grid gap-5 lg:grid-cols-2">
                        <ul className="grid content-start gap-2">{look.map((l) => <li key={l} className="flex items-start gap-2.5"><Check size={20} aria-hidden className="mt-0.5 shrink-0 text-k" />{l}</li>)}</ul>
                        <div className="grid content-start gap-3">
                            {p.needs.map((n) => <p key={n.title} className="flex flex-wrap items-center justify-between gap-2"><span>{n.title}</span><Pill area={n.state === 'good' ? 'money' : 'support'}>{{ good: 'Good', waiting: 'Not looked up yet', missing: 'Missing' }[n.state]}</Pill></p>)}
                            {p.words && <p>Other names, for searching: <b>{p.words}</b></p>}
                            {p.radiation && <p>The vendor says: it gives off radiation.</p>}
                            {no ? <SayNo path={path} data={{ yes: false, seen: p.seen }} onBack={() => setNo(false)} /> : <div className="flex flex-wrap gap-2.5"><Button quiet icon={X} onClick={() => setNo(true)}>Say no</Button><Button icon={Check} className="flex-1" disabled={busy || stops !== null} onClick={() => router.post(path, { yes: true, seen: p.seen }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{stops ?? 'Yes, put it in the store'}</Button></div>}
                        </div>
                    </div>
                </Card>
            )}
            {p.before && (
                <Card area="day" title="What is different" note="Centres see the old words until you say yes" className="mt-4">
                    {changes.length === 0 && !photos && <p>Only the names for searching.</p>}
                    <dl className="grid gap-3">{changes.map(([k, v]) => <div key={k} className="grid gap-2 rounded-2xl border-[1.5px] border-line p-3.5 sm:grid-cols-[9rem_1fr_1fr]"><dt className="font-semibold">{k}</dt><dd className="min-w-0 break-words text-mute"><span className="block font-semibold">Before</span>{old?.get(k) || 'Empty'}</dd><dd className="min-w-0 break-words"><span className="block font-semibold">Now</span>{v || 'Empty'}</dd></div>)}</dl>
                    {photos && <p className="mt-3">The photos are different too.</p>}
                </Card>
            )}
            <Card title="As a centre will see it" className="mt-4"><ProductFace key={p.id} p={p.now} /></Card>
        </HqShell>
    );
}
