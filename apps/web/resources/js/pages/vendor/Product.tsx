import { groupTitle } from '@bwm/domain/shop';
import { coldWords } from '@bwm/domain/delivery';
import { router, useForm } from '@inertiajs/react';
import { Camera, Check, Eye, EyeOff, PencilLine, Send, Star, Trash2 } from 'lucide-react';
import { useRef, useState, type ChangeEvent } from 'react';
import { money } from '@/kit/money';
import { shrink } from '@/kit/photo';
import { StockPill } from '@/kit/store';
import { Button, Card, Choice, Pill } from '@/kit/ui';
import { ProductState, VendorShell, type ProductLine, type VendorFrame } from '@/kit/VendorShell';
import { OfferFields, type ProductWords } from './ProductForm';

interface Full extends ProductLine { words: ProductWords; photos: { id: string; address: string }[]; needs: { title: string; state: 'good' | 'waiting' | 'missing' }[]; views: number; changed: boolean }
const typed = (cents: number) => `${Math.floor(cents / 100)}${cents % 100 ? `,${String(cents % 100).padStart(2, '0')}` : ''}`;
const needWords = { good: 'Good', waiting: 'We look it up', missing: 'Missing' } as const;
const why: Partial<Record<ProductLine['state'], string>> = { off: 'You took it out of the store.', closed: 'It shows as soon as your shop is open.', licence: 'A licence is missing or has ended.' };

export default function Product({ product: p, cold, ...frame }: VendorFrame & { product: Full; cold: boolean }) {
    const pick = useRef<HTMLInputElement>(null);
    const [said, setSaid] = useState('');
    const [busy, setBusy] = useState(false);
    const offer = useForm({ price: typed(p.price), stock: p.stock as string, days: String(p.days), cold });
    const waits = p.stage === 'waiting';
    const post = (path: string, data: Record<string, boolean> = {}) => router.post(`/vendor/products/${p.id}/${path}`, data, { preserveScroll: path !== 'send', onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const take = async (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        e.target.value = '';
        if (!file) return;
        setSaid(''); setBusy(true);
        const small = await shrink(file);
        setBusy(false);
        if (!small) { setSaid('This browser cannot open the photo. Use JPG or PNG.'); return; }
        router.post(`/vendor/products/${p.id}/photos`, { picture: small.file }, { forceFormData: true, preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: (x) => setSaid(x.picture ?? '') });
    };
    const ready = p.photos.length > 0 && p.needs.every((n) => n.state !== 'missing');
    return (
        <VendorShell at="products" title={`Product ${p.number}`} frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{p.name}</h2><p className="mt-1 text-lg">{money(p.price)}, {p.words.unit}</p><p className="mt-2"><ProductState p={p} /></p>{why[p.state] && <p className="mt-1.5">{why[p.state]}</p>}</div>
                {(p.stage === 'draft' || p.stage === 'refused') && <Button icon={Send} className="min-h-14 max-sm:w-full" disabled={busy || !ready} onClick={() => post('send')}>{p.changed ? 'Send the change' : 'Send it to be checked'}</Button>}
            </section>
            {p.stage === 'refused' && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b className="block font-head text-lg">Please correct this and send it again</b>{p.reason}</p>}
            {!waits && !ready && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b className="block font-head text-lg">Before you can send it</b>{[p.photos.length === 0 && 'Add at least one photo.', p.needs.some((n) => n.state === 'missing') && 'Add the licence under Licences.'].filter(Boolean).join(' ')}</p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="centres" title="Photos" note={waits ? 'We are checking them now' : 'Up to 5. The first one is in the list.'}>
                    <input ref={pick} type="file" accept="image/*" className="hidden" aria-label="Photo of the product" onChange={(e) => void take(e)} />
                    <ul className="grid gap-3 sm:grid-cols-2">{p.photos.map((f, i) => <li key={f.id} className="overflow-hidden rounded-2xl border-[1.5px] border-line"><img src={f.address} alt={`Photo ${i + 1} of ${p.name}`} className="aspect-[5/4] w-full object-cover" />{!waits && <span className="flex items-center gap-2 p-2">{i === 0 ? <Pill area="money" icon={Star}>First</Pill> : <Button quiet icon={Star} className="!min-h-11 !px-3 !text-base" disabled={busy} aria-label={`Make photo ${i + 1} the first`} onClick={() => router.put(`/vendor/products/${p.id}/photos/${f.id}`, {}, { preserveScroll: true })}>First</Button>}<Button quiet icon={Trash2} className="ml-auto !min-h-11 !px-3" disabled={busy} aria-label={`Take photo ${i + 1} away`} onClick={() => router.delete(`/vendor/products/${p.id}/photos/${f.id}`, { preserveScroll: true })} /></span>}</li>)}</ul>
                    {said && <p role="alert" className="mt-3 font-semibold text-bad">{said}</p>}
                    {!waits && p.photos.length < 5 && <Button quiet={p.photos.length > 0} icon={Camera} className="mt-3 max-sm:w-full" disabled={busy} onClick={() => pick.current?.click()}>{busy ? 'One moment' : 'Add a photo'}</Button>}
                </Card>
                <div className="grid gap-4">
                    <Card area="money" title="Price and stock" note="Counts at once, you do not need us" action={<StockPill p={p} />}>
                        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); offer.put(`/vendor/products/${p.id}/offer`); }}>
                            <OfferFields data={offer.data} set={(k, v) => { offer.setData(k, v); offer.clearErrors(k); }} errors={offer.errors} />
                            {frame.new.includes('delivery-app') && <Choice on={offer.data.cold} title="Keep cold on the way" note={`${coldWords}. The app asks for the temperature when it is packed, loaded and handed over`} onPick={() => offer.setData('cold', !offer.data.cold)} />}
                            <Button type="submit" icon={Check} className="justify-self-start max-sm:w-full" disabled={offer.processing || !offer.isDirty}>Save price and stock</Button>
                        </form>
                    </Card>
                    <Card title="Words" action={!waits ? <Button quiet icon={PencilLine} className="!min-h-11 !px-3.5" onClick={() => router.visit(`/vendor/products/${p.id}/edit`)}>Change</Button> : undefined}>
                        <p className="break-words whitespace-pre-line">{p.words.about}</p>
                        <dl className="mt-3 grid gap-2">{[['Group', groupTitle(p.words.group)], ...(p.words.brand ? [['Brand', p.words.brand]] : []), ...p.words.facts.map((f) => [f.title, f.value])].map(([k, v], i) => <div key={i} className="flex flex-wrap justify-between gap-x-4 border-b border-line pb-2"><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}</dl>
                        {p.needs.map((n) => <p key={n.title} className="mt-3 flex flex-wrap items-center justify-between gap-2"><span>{n.title}</span><Pill area={n.state === 'good' ? 'money' : n.state === 'waiting' ? 'day' : 'support'}>{needWords[n.state]}</Pill></p>)}
                    </Card>
                    {p.state !== 'new' && <Card title="In the store" note={`${p.views} looks in the last 30 days`}><Button quiet icon={p.state === 'off' ? Eye : EyeOff} disabled={busy} onClick={() => post('turn', { off: p.state !== 'off' })}>{p.state === 'off' ? 'Put it back in the store' : 'Take it out of the store'}</Button></Card>}
                </div>
            </div>
        </VendorShell>
    );
}
