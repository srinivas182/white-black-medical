import { land } from '@bwm/domain/place';
import { useForm } from '@inertiajs/react';
import { Megaphone, PackageX } from 'lucide-react';
import { useState } from 'react';
import { List } from '@/kit/List';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

export interface SentNotice { id: string; number: number; kind: string; title: string; batch: string | null; from: string; words: string; at: string; sent: number; seen: number; done: number; bought: number; found: number; silent: string[] }

export default function Recalls({ recalls, products, ...frame }: VendorFrame & { recalls: SentNotice[]; products: { id: string; name: string; batches: string[] }[] }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ product: '', all: false, batch: '', why: '', todo: 'Do not use it. Put it aside and write on the box: called back.' });
    const e = form.errors;
    const known = products.find((p) => p.id === form.data.product)?.batches ?? [];
    return (
        <VendorShell at="products" title="Call back" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">Is something not safe?</h2><p className="mt-1 text-lg">Every centre that bought it from you here gets a message at once. Tell {land().offices.medicines} too, if they have to know.</p></div>{frame.me.admin && !open && <Button icon={Megaphone} className="min-h-14 max-sm:w-full" onClick={() => setOpen(true)}>Call back a product</Button>}</section>
            {open && <Card area="support" title="Call back a product" note="This cannot be taken back. All buyers hear it." className="mt-4">
                <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post('/vendor/recalls', { onSuccess: () => { form.reset(); setOpen(false); } }); }}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Product" htmlFor="product" error={e.product}><select id="product" value={form.data.product} onChange={(ev) => { form.setData('product', ev.target.value); form.clearErrors('product'); }}><option value="">Choose</option>{products.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>
                        {!form.data.all && <Field label="Batch" unit="as it stands on the box" htmlFor="batch" error={e.batch}><input id="batch" list="batches" autoComplete="off" maxLength={60} value={form.data.batch} onChange={(ev) => { form.setData('batch', ev.target.value); form.clearErrors('batch'); }} /><datalist id="batches">{known.map((b) => <option key={b} value={b} />)}</datalist></Field>}
                    </div>
                    <label className="flex min-h-11 items-start gap-3 font-normal"><input type="checkbox" checked={form.data.all} onChange={(ev) => form.setData('all', ev.target.checked)} className="mt-1 !size-5 shrink-0" /><span><b>All batches</b><span className="block text-mute">Then the product also leaves the store at once.</span></span></label>
                    <Field label="What is wrong with it?" htmlFor="why" error={e.why}><textarea id="why" rows={3} maxLength={1000} value={form.data.why} onChange={(ev) => { form.setData('why', ev.target.value); form.clearErrors('why'); }} /></Field>
                    <Field label="What must a centre do now?" htmlFor="todo" error={e.todo}><textarea id="todo" rows={2} maxLength={500} value={form.data.todo} onChange={(ev) => { form.setData('todo', ev.target.value); form.clearErrors('todo'); }} /></Field>
                    <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={PackageX} className="min-h-14" disabled={form.processing}>Tell all buyers now</Button><Button quiet className="min-h-14" onClick={() => setOpen(false)}>Back</Button></div>
                </form>
            </Card>}
            <Card title="Called back" className="mt-4"><SentNotices rows={recalls} empty="Nothing was called back. Good." /></Card>
        </VendorShell>
    );
}

export function SentNotices({ rows, empty }: { rows: SentNotice[]; empty: string }) {
    return <List rows={rows} id={(n) => n.id} caption="Notices" empty={empty} columns={[
        { title: 'Notice', cell: (n) => <span><b className="font-head text-lg break-words">{n.title}</b><span className="block text-mute break-words">Number {n.number}{n.kind === 'recall' && `, ${n.batch ? `batch ${n.batch}` : 'all batches'}`}, {n.at}</span>{n.silent.length > 0 && <span className="mt-1 block break-words">Call these: {n.silent.join(', ')}</span>}</span> },
        { title: 'Told', right: true, cell: (n) => n.sent }, { title: 'Read', right: true, cell: (n) => n.seen },
        { title: 'Answered', cell: (n) => <Pill area={n.done === n.sent ? 'money' : 'support'}>{n.done} of {n.sent}</Pill> }, { title: 'Put aside', right: true, cell: (n) => (n.kind === 'recall' ? `${n.found} of ${n.bought}` : 'Nothing to put aside') },
    ]} />;
}
