import { land } from '@bwm/domain/place';
import { shopGroups } from '@bwm/domain/shop';
import { router, useForm } from '@inertiajs/react';
import { Check, Plus, X } from 'lucide-react';
import type { ChangeEvent } from 'react';
import { groupArea, groupIcons } from '@/kit/store';
import { Button, Card, Choice, Field } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

export interface ProductWords { name: string; brand: string; code: string; group: string; about: string; words: string; unit: string; kind: string; radiation: boolean; sterile: boolean; setup: boolean; warranty: number; facts: { title: string; value: string }[] }
interface Kind { key: string; title: string; note: string; needs: string[] }
const empty: ProductWords = { name: '', brand: '', code: '', group: '', about: '', words: '', unit: '', kind: '', radiation: false, sterile: false, setup: false, warranty: 0, facts: [] };

export function OfferFields({ data, set, errors }: { data: { price: string; stock: string; days: string }; set: (key: 'price' | 'stock' | 'days', value: string) => void; errors: Partial<Record<string, string>> }) {
    return (
        <>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Price with VAT" unit={`in ${land().moneyName}`} htmlFor="price" error={errors.price}><input id="price" inputMode="decimal" autoComplete="off" value={data.price} onChange={(e) => set('price', e.target.value)} placeholder="1 250" /></Field>
                <Field label="Days until it is at the door" htmlFor="days" error={errors.days}><input id="days" inputMode="numeric" autoComplete="off" value={data.days} onChange={(e) => set('days', e.target.value)} /></Field>
            </div>
            <div role="group" aria-label="Stock" className="grid gap-2.5 sm:grid-cols-2"><Choice on={data.stock === 'here'} onPick={() => set('stock', 'here')} title="In stock" note="You can send it now" /><Choice on={data.stock === 'order'} onPick={() => set('stock', 'order')} title="On order" note="You order it from the maker" /></div>
        </>
    );
}

export default function ProductForm({ kinds, product, ...frame }: VendorFrame & { kinds: Kind[]; product: { id: string; words: ProductWords; open: boolean } | null }) {
    const form = useForm({ ...(product?.words ?? empty), price: '', stock: 'here', days: '3' });
    const { data, setData } = form;
    const errors = form.errors as Partial<Record<string, string>>;
    const text = (key: 'name' | 'brand' | 'code' | 'about' | 'words' | 'unit') => ({ id: key, autoComplete: 'off', value: data[key], onChange: (e: ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => { setData(key, e.target.value); form.clearErrors(key); } });
    const fact = (i: number, change: Partial<{ title: string; value: string }>) => setData('facts', data.facts.map((f, n) => (n === i ? { ...f, ...change } : f)));
    const send = () => { const o = { onError: () => setTimeout(() => document.querySelector('[role=alert]:not(:empty)')?.scrollIntoView({ block: 'center' })) }; if (product) form.put(`/vendor/products/${product.id}`, o); else form.post('/vendor/products', o); };
    const yes = (key: 'radiation' | 'sterile' | 'setup', title: string, note: string) => <label className="flex min-h-11 cursor-pointer items-start gap-3 py-1.5"><input type="checkbox" className="mt-1 !size-6 shrink-0" checked={data[key]} onChange={(e) => setData(key, e.target.checked)} /><span><b className="block">{title}</b><span className="font-normal text-mute">{note}</span></span></label>;
    return (
        <VendorShell at="products" title={product ? 'Change the words' : 'Add a product'} frame={frame}>
            <form noValidate className="grid max-w-4xl gap-4" onSubmit={(e) => { e.preventDefault(); send(); }}>
                {product?.open && <p className="rounded-3xl bg-[#e8ecff] p-4">Centres see the old words until you send the new ones and we say yes.</p>}
                <Card title="What is it?">
                    <div className="grid gap-4">
                        <Field label="Name" htmlFor="name" error={errors.name}><input {...text('name')} maxLength={120} placeholder="For example: Nitrile gloves, powder free" /></Field>
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Field label="One is" htmlFor="unit" error={errors.unit}><input {...text('unit')} maxLength={40} placeholder="each, box of 100" /></Field>
                            <Field label="Brand" htmlFor="brand" error={errors.brand}><input {...text('brand')} maxLength={60} /></Field>
                            <Field label="Your code" htmlFor="code" error={errors.code}><input {...text('code')} maxLength={40} /></Field>
                        </div>
                        <Field label="What it is and what it is for" htmlFor="about" error={errors.about}><textarea {...text('about')} rows={5} maxLength={2000} placeholder="Plain words. Say only what the maker can prove." /></Field>
                        <Field label="Other names people use" unit="helps them find it" htmlFor="words" error={errors.words}><input {...text('words')} maxLength={200} placeholder="For example: BP machine" /></Field>
                    </div>
                </Card>
                <Card title="Where does it belong?">
                    <div role="group" aria-label="Group" className="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">{Object.entries(shopGroups).map(([key, g]) => <Choice key={key} on={data.group === key} onPick={() => { setData('group', key); form.clearErrors('group'); }} title={g.title} icon={groupIcons[key]} area={groupArea(key)} />)}</div>
                    {errors.group && <p role="alert" className="mt-2 font-semibold text-bad">{errors.group}</p>}
                </Card>
                <Card title="Which class is it?" note="It is on the papers of the maker. We check it too. Not sure? Ask the maker.">
                    <div role="group" aria-label="Class" className="grid gap-2.5 sm:grid-cols-2">{kinds.map((k) => <Choice key={k.key} on={data.kind === k.key} onPick={() => { setData('kind', k.key); form.clearErrors('kind'); }} title={k.title} note={`${k.note}. ${k.needs.length ? 'Needs a licence.' : 'No licence.'}`} />)}</div>
                    {errors.kind && <p role="alert" className="mt-2 font-semibold text-bad">{errors.kind}</p>}
                    <div className="mt-3 grid gap-1">
                        {yes('radiation', 'It gives off radiation', 'X-ray, ultrasound, laser or magnetic. Needs its own licence.')}
                        {yes('sterile', 'It is sterile', 'Once opened it cannot come back.')}
                        {yes('setup', 'We come to set it up', 'And show the staff how it works.')}
                    </div>
                </Card>
                <Card title="Facts" note="Size, power, what is in the box. Up to 10.">
                    <div className="grid gap-3">
                        {data.facts.map((f, i) => <div key={i} className="grid grid-cols-[1fr_auto] items-end gap-2.5 rounded-2xl bg-k-tint p-3 sm:grid-cols-[1fr_1.6fr_auto]"><Field label="What" htmlFor={`t${i}`}><input id={`t${i}`} maxLength={40} value={f.title} onChange={(e) => fact(i, { title: e.target.value })} placeholder="Size" /></Field><div className="max-sm:order-last max-sm:col-span-2"><Field label="Answer" htmlFor={`v${i}`}><input id={`v${i}`} maxLength={120} value={f.value} onChange={(e) => fact(i, { value: e.target.value })} placeholder="Medium" /></Field></div><Button quiet icon={X} className="!px-3" aria-label={`Take fact ${i + 1} away`} onClick={() => setData('facts', data.facts.filter((_, n) => n !== i))} /></div>)}
                        {data.facts.length < 10 && <Button quiet icon={Plus} className="justify-self-start max-sm:w-full" onClick={() => setData('facts', [...data.facts, { title: '', value: '' }])}>Add a fact</Button>}
                        <div className="max-w-xs"><Field label="Guarantee" unit="months, 0 is none" htmlFor="warranty" error={errors.warranty}><input id="warranty" inputMode="numeric" value={String(data.warranty)} onChange={(e) => setData('warranty', Number(e.target.value.replace(/\D/g, '')))} /></Field></div>
                    </div>
                </Card>
                {!product && <Card title="Price and stock"><div className="grid gap-4"><OfferFields data={data} set={(k, v) => { setData(k, v); form.clearErrors(k); }} errors={errors} /></div></Card>}
                <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} className="min-h-14 max-sm:w-full" disabled={form.processing}>{product ? 'Save' : 'Save, then add photos'}</Button><Button quiet className="min-h-14 max-sm:w-full" onClick={() => router.visit(product ? `/vendor/products/${product.id}` : '/vendor/products')}>Back</Button></div>
            </form>
        </VendorShell>
    );
}
