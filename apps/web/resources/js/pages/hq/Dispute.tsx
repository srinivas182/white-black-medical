import type { OrderFile, ReturnFile } from '@bwm/domain/order';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Gavel, Store } from 'lucide-react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { OrderEvents, OrderGoods, OrderHead, ReturnCard } from '@/kit/order';
import { Button, Card, Choice, Field } from '@/kit/ui';
import type { VendorStage } from '@/kit/VendorShell';

export default function Dispute({ dispute: r, order: o, vendor, ...frame }: HqFrame & { dispute: ReturnFile; order: OrderFile; vendor: { id: string; stage: VendorStage } }) {
    const form = useForm<{ centre: boolean | null; words: string }>({ centre: null, words: '' });
    return (
        <HqShell at="store" title={`Order ${o.number}`} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/store')}>Store</Button><Button quiet icon={Store} onClick={() => router.visit(`/hq/store/vendors/${vendor.id}`)}>Open {o.vendor}</Button></div>
            <OrderHead o={o} title={`${o.centre} and ${o.vendor}`} text="You see this order because the centre asked us to decide. That you opened it is written down." />
            <ReturnCard r={r} />
            {r.stage === 'referee' && <Card area="setup" title="Decide" note="Both sides read your reason. We cannot move money. If the vendor does not follow, you can close its shop." className="mt-4">
                <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/store/disputes/${r.id}`); }}>
                    <fieldset><legend className="mb-2 font-semibold">Who is right?</legend><div className="grid gap-2.5 sm:grid-cols-2"><Choice on={form.data.centre === true} title={`The centre, ${o.centre}`} note="The vendor has to solve it" onPick={() => { form.setData('centre', true); form.clearErrors(); }} /><Choice on={form.data.centre === false} title={`The vendor, ${o.vendor}`} note="It stays as it is" onPick={() => { form.setData('centre', false); form.clearErrors(); }} /></div>{form.errors.centre && <p role="alert" className="mt-2 font-semibold text-bad">Choose one.</p>}</fieldset>
                    <Field label="Why?" htmlFor="words" error={form.errors.words}><textarea id="words" rows={3} maxLength={500} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                    <Button type="submit" icon={Gavel} className="min-h-14 justify-self-start max-sm:w-full" disabled={form.processing || form.data.centre === null}>Tell both sides</Button>
                </form>
            </Card>}
            <div className="mt-4"><OrderGoods o={o} /></div>
            <OrderEvents o={o} />
        </HqShell>
    );
}
