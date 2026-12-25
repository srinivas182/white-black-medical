import { newKey } from '@bwm/domain/bill';
import { scheduleWords, type ShelfForm } from '@bwm/domain/shelf';
import { router, useForm } from '@inertiajs/react';
import { ArrowRight, PackagePlus, ScanBarcode, Truck } from 'lucide-react';
import { useState } from 'react';
import { ask } from '@/kit/ask';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Back } from '@/kit/shelf';
import { Button, Card, Field, Notice, type Message } from '@/kit/ui';

const fresh = { name: '', strength: '', unit: 'pieces', schedule: '', book: false as boolean, least: '', code: '' };

export default function ShelfIn({ form: f, ...frame }: CentreFrame & { form: ShelfForm }) {
    const line = f.arrived.find((a) => a.id === new URLSearchParams(location.search).get('line'));
    const known = line && f.items.find((i) => i.store === line.product);
    const form = useForm({ key: newKey(), line: line?.id ?? '', item: known?.id ?? (line || f.items.length === 0 ? 'new' : ''), place: known?.place ?? '', batch: line?.batch.includes(',') ? '' : (line?.batch ?? ''), ends: '', amount: line ? String(line.amount) : '', from: '', ...fresh, ...(line ? { name: line.name } : {}) });
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const [code, setCode] = useState('');
    const [message, setMessage] = useState<Message | null>(null);
    const set = (k: keyof typeof d, v: string) => { form.setData(k, v as never); form.clearErrors(k); };
    const item = f.items.find((i) => i.id === d.item);
    const unit = item?.unit ?? d.unit;
    const medicine = item ? item.schedule !== null : d.schedule !== '';
    const scan = async () => {
        if (!code.trim()) return;
        const got = await ask<{ item: string | null; code: string | null; batch: string; ends: string | null }>('POST', '/centre/shelf/scan', { code });
        if (!got.ok) { setMessage(got.message); return; }
        const g = got.data;
        form.setData((x) => ({ ...x, item: g.item ?? (g.code ? 'new' : x.item), place: x.place || (f.items.find((i) => i.id === g.item)?.place ?? ''), code: g.code ?? x.code, batch: g.batch || x.batch, ends: g.ends ?? x.ends }));
        setCode('');
        setMessage(g.item || !g.code ? null : { kind: 'stopped', title: 'This one is new here', text: 'Type the name once. Next time the scanner knows it.' });
    };
    return (
        <CentreShell at="shelf" title="Goods in" frame={frame}>
            <Back />
            {f.arrived.length > 0 && !line && <Card area="money" title="Arrived from the store" note="Tap one, and most of it is filled in." className="mb-4"><ul className="grid gap-2.5">{f.arrived.map((a) => <li key={a.id} className="flex flex-wrap items-center gap-2.5 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-40 flex-1"><b className="block break-words">{a.name}</b><span className="text-mute break-words">{a.amount} from {a.vendor}, order {a.order}</span></span><Button quiet icon={ArrowRight} className="max-sm:w-full" aria-label={`Put ${a.name} of order ${a.order} on the shelf`} onClick={() => location.assign(`/centre/shelf/in?line=${a.id}`)}>On the shelf</Button><Button quiet className="max-sm:w-full" aria-label={`Leave out ${a.name} of order ${a.order}`} onClick={() => router.post(`/centre/shelf/arrived/${a.id}/skip`)}>Not for the shelf</Button></li>)}</ul></Card>}
            <Notice message={message} />
            <form noValidate className="grid max-w-3xl gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => (x.item === 'new' ? { ...x, item: '' } : x)); form.post('/centre/shelf/in', { onSuccess: () => { form.setData({ ...d, key: newKey(), line: '', item: '', place: '', batch: '', ends: '', amount: '', ...fresh }); window.scrollTo(0, 0); } }); }}>
                {line && <p data-area="money" className="flex items-center gap-3 rounded-3xl bg-k-tint p-4"><Truck aria-hidden className="shrink-0" /><span className="break-words"><b>{line.amount} × {line.name}</b> from {line.vendor}, order {line.order}. Look at the box, not at the paper.</span></p>}
                <Card area="centres" title="What came?">
                    <div className="grid gap-4">
                        <div className="grid items-end gap-2.5 sm:grid-cols-[1fr_auto]"><Field label="Scan the box" unit="or type the number" htmlFor="scan"><input id="scan" autoComplete="off" value={code} onChange={(e) => setCode(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); void scan(); } }} /></Field><Button quiet icon={ScanBarcode} onClick={() => void scan()}>Read it</Button></div>
                        <Field label="On your list" htmlFor="item" error={d.item === '' ? errors.name : undefined}><select id="item" value={d.item} onChange={(e) => { const id = e.target.value; form.setData((x) => ({ ...x, item: id, place: x.place || (f.items.find((i) => i.id === id)?.place ?? '') })); form.clearErrors(); }}><option value="">Choose</option><option value="new">New, not on the list yet</option>{f.items.filter((i) => !i.off).map((i) => <option key={i.id} value={i.id}>{i.title}, {i.unit}</option>)}</select></Field>
                        {d.item === 'new' && <div className="grid gap-4 rounded-2xl bg-k-tint p-4 sm:grid-cols-2">
                            <Field label="Name" htmlFor="name" error={errors.name}><input id="name" autoComplete="off" maxLength={120} value={d.name} onChange={(e) => set('name', e.target.value)} placeholder="As it stands on the box" /></Field>
                            <Field label="Strength or size" htmlFor="strength" error={errors.strength}><input id="strength" autoComplete="off" maxLength={60} value={d.strength} onChange={(e) => set('strength', e.target.value)} placeholder="10 mg" /></Field>
                            <Field label="Counted in" htmlFor="unit" error={errors.unit}><select id="unit" value={d.unit} onChange={(e) => set('unit', e.target.value)}>{f.units.map((u) => <option key={u}>{u}</option>)}</select></Field>
                            <Field label="Schedule" htmlFor="schedule" error={errors.schedule}><select id="schedule" value={d.schedule} onChange={(e) => set('schedule', e.target.value)}><option value="">Not a medicine</option>{['0', '1', '2', '3', '4', '5', '6'].map((s) => <option key={s} value={s}>{scheduleWords(s)}</option>)}</select></Field>
                            <Field label="Never less than" unit={d.unit} htmlFor="least" error={errors.least}><input id="least" inputMode="numeric" value={d.least} onChange={(e) => set('least', e.target.value.replace(/\D/g, ''))} placeholder="0" /></Field>
                            {d.schedule === '5' && <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={d.book} onChange={(e) => form.setData('book', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />Keep it in the book for controlled medicines</label>}
                            {d.schedule === '6' && <p className="self-center">It goes into the book for controlled medicines by itself.</p>}
                        </div>}
                    </div>
                </Card>
                <Card area="day" title="The box">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Batch" unit={medicine ? 'or lot' : 'if there is one'} htmlFor="batch" error={errors.batch}><input id="batch" autoComplete="off" maxLength={40} value={d.batch} onChange={(e) => set('batch', e.target.value)} /></Field>
                        <Field label="End date" htmlFor="ends" error={errors.ends}><input id="ends" type="date" value={d.ends} onChange={(e) => set('ends', e.target.value)} /></Field>
                        <Field label="How many" unit={unit} htmlFor="amount" error={errors.amount}><input id="amount" inputMode="numeric" maxLength={6} value={d.amount} onChange={(e) => set('amount', e.target.value.replace(/\D/g, ''))} /></Field>
                        <Field label="Where does it lie?" htmlFor="place" error={errors.place}><input id="place" list="places" autoComplete="off" maxLength={60} value={d.place} onChange={(e) => set('place', e.target.value)} placeholder="Cupboard 1" /><datalist id="places">{f.places.map((p) => <option key={p} value={p} />)}</datalist></Field>
                        {!line && <div className="sm:col-span-2"><Field label="From whom?" htmlFor="from" error={errors.from}><input id="from" autoComplete="off" maxLength={200} value={d.from} onChange={(e) => set('from', e.target.value)} placeholder="Name of the supplier, or: was here already" /></Field></div>}
                    </div>
                </Card>
                <Button type="submit" icon={PackagePlus} className="min-h-14 sm:justify-self-start" disabled={form.processing}>Put it on the shelf</Button>
            </form>
        </CentreShell>
    );
}
