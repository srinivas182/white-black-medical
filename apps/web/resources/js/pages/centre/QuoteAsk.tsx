import type { Door } from '@bwm/domain/machines';
import type { ShopLine } from '@bwm/domain/shop';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Send } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { DoorFields } from '@/kit/machines';
import { money } from '@/kit/money';
import { Amount } from '@/kit/order';
import type { CentreFrame } from '@/kit/page';
import { Photo } from '@/kit/store';
import { Button, Card, Choice, Field } from '@/kit/ui';

interface Ask { vendors: { id: string; name: string; town: string }[]; lines: (ShopLine & { vendorId: string; amount: number })[]; delivery: Door }

export default function QuoteAsk({ form: f, most, ...frame }: CentreFrame & { form: Ask; most: number }) {
    const p = f.lines[0];
    const form = useForm({ need: p ? p.name : '', vendors: p && f.vendors.some((v) => v.id === p.vendorId) ? [p.vendorId] : ([] as string[]), amounts: Object.fromEntries(f.lines.map((l) => [l.id, l.amount])) as Record<string, number>, ...f.delivery });
    const errors = form.errors as Record<string, string | undefined>;
    // A product belongs to one vendor. The others get only the words.
    form.transform((d) => ({ ...d, amounts: Object.fromEntries(f.lines.filter((l) => d.vendors.includes(l.vendorId)).map((l) => [l.id, d.amounts[l.id] ?? 1])) }));
    const turn = (id: string) => { form.setData('vendors', form.data.vendors.includes(id) ? form.data.vendors.filter((v) => v !== id) : [...form.data.vendors, id].slice(-most)); form.clearErrors(); };
    return (
        <CentreShell at="store" title="Ask for a price" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/quotes')}>Prices for you</Button></div>
            <form noValidate className="grid max-w-5xl gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/quotes'); }}>
                <Card title="What do you need?" note="The more they know, the better the price: how many, how often, until when">
                    <div className="grid gap-4">
                        {p && <div className="flex flex-wrap items-center gap-3"><Photo src={p.photo} alt="" className="size-16 shrink-0 rounded-xl !object-cover" /><span className="min-w-40 flex-1 break-words"><b>{p.name}</b><span className="block text-mute">{money(p.price)} in the store</span></span><Amount value={form.data.amounts[p.id] ?? 1} name={p.name} onChange={(n) => form.setData('amounts', { ...form.data.amounts, [p.id]: n })} /></div>}
                        <Field label="In your words" unit="never about a patient" htmlFor="need" error={errors.need}><textarea id="need" rows={3} maxLength={500} placeholder="For example: 200 boxes of gloves, 20 each month" value={form.data.need} onChange={(e) => { form.setData('need', e.target.value); form.clearErrors('need'); }} /></Field>
                    </div>
                </Card>
                <Card area="support" title="Who do you ask?" note={`Up to ${most}. None of them hears who else you ask`}>
                    {f.vendors.length === 0 ? <p>No vendor writes prices here yet.</p> : <div className="grid gap-2.5 sm:grid-cols-2 xl:grid-cols-3">{f.vendors.map((v) => <Choice key={v.id} on={form.data.vendors.includes(v.id)} title={v.name} note={v.town} onPick={() => turn(v.id)} />)}</div>}
                    {errors.vendors && <p role="alert" className="mt-2 font-semibold text-bad">{errors.vendors}</p>}
                </Card>
                <Card area="centres" title="Where does it go?" note="The vendor reads the address for the way. The name and phone only after your yes"><DoorFields data={form.data} errors={errors} set={(k, v) => { form.setData(k, v); form.clearErrors(k); }} /></Card>
                <Button type="submit" icon={Send} className="min-h-14 max-sm:w-full sm:justify-self-start" disabled={form.processing}>Ask now</Button>
            </form>
        </CentreShell>
    );
}
