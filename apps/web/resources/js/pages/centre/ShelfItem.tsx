import { newKey } from '@bwm/domain/bill';
import { scheduleWords, toOrder, wasteWords, type ShelfItemFile, type ShelfRow, type WasteKey } from '@bwm/domain/shelf';
import { router, useForm } from '@inertiajs/react';
import { ArrowRightLeft, CalendarClock, Check, PackageMinus, Pencil, Boxes, Tag, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Back, EndPill, MoveLine } from '@/kit/shelf';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field } from '@/kit/ui';

function Waste({ r, book, onBack }: { r: ShelfRow; book: boolean; onBack: () => void }) {
    const form = useForm({ key: newKey(), amount: String(r.count), why: (r.pulled ? 'called' : r.days !== null && r.days < 0 ? 'ended' : '') as WasteKey | '', words: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/shelf/stock/${r.id}/waste`, { preserveScroll: true, onSuccess: onBack }); }}>
            <Field label="How many?" unit={r.unit} htmlFor="waste" error={form.errors.amount}><input id="waste" inputMode="numeric" value={form.data.amount} onChange={(e) => { form.setData('amount', e.target.value.replace(/\D/g, '')); form.clearErrors('amount'); }} /></Field>
            <div className="grid gap-2.5 sm:grid-cols-2">{(Object.keys(wasteWords) as WasteKey[]).map((k) => <Choice key={k} on={form.data.why === k} title={wasteWords[k]} onPick={() => { form.setData('why', k); form.clearErrors('why'); }} />)}</div>
            {form.errors.why && <p role="alert" className="font-semibold text-bad">{form.errors.why}</p>}
            <Field label={book ? 'Who was there when it was destroyed?' : 'More about it'} htmlFor="words" error={form.errors.words}><input id="words" autoComplete="off" maxLength={300} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} placeholder={book ? 'Name and position, for example: P. Nkosi, pharmacist' : ''} /></Field>
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Trash2} area="store" disabled={form.processing}>Take it off the shelf</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

function Move({ r, places, onBack }: { r: ShelfRow; places: string[]; onBack: () => void }) {
    const form = useForm({ key: newKey(), amount: String(r.count), place: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/shelf/stock/${r.id}/move`, { preserveScroll: true, onSuccess: onBack }); }}>
            <Field label="How many?" unit={r.unit} htmlFor="moved" error={form.errors.amount}><input id="moved" inputMode="numeric" value={form.data.amount} onChange={(e) => { form.setData('amount', e.target.value.replace(/\D/g, '')); form.clearErrors('amount'); }} /></Field>
            <Field label="Where to?" htmlFor="to" error={form.errors.place}><input id="to" list="to-places" autoComplete="off" maxLength={60} value={form.data.place} onChange={(e) => { form.setData('place', e.target.value); form.clearErrors('place'); }} /><datalist id="to-places">{places.filter((p) => p !== r.place).map((p) => <option key={p} value={p} />)}</datalist></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:w-full"><Button type="submit" icon={ArrowRightLeft} disabled={form.processing}>Move it</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

function Change({ i, units, onBack }: { i: ShelfItemFile; units: string[]; onBack: () => void }) {
    const form = useForm({ name: i.name, strength: i.strength, unit: i.unit, schedule: i.schedule ?? '', book: i.book, least: String(i.least), code: i.code ?? '', side: i.side ?? '', off: i.off });
    const set = (k: 'name' | 'strength' | 'unit' | 'schedule' | 'least' | 'code' | 'side', v: string) => { form.setData(k, v); form.clearErrors(k); };
    return (
        <Card area="setup" title="Change it" className="mt-4">
            <form noValidate className="grid gap-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.put(`/centre/shelf/items/${i.id}`, { onSuccess: onBack }); }}>
                <Field label="Name" htmlFor="name" error={form.errors.name}><input id="name" maxLength={120} value={form.data.name} onChange={(e) => set('name', e.target.value)} /></Field>
                <Field label="Strength or size" htmlFor="strength" error={form.errors.strength}><input id="strength" maxLength={60} value={form.data.strength} onChange={(e) => set('strength', e.target.value)} /></Field>
                <Field label="Counted in" htmlFor="unit" error={form.errors.unit}><select id="unit" value={form.data.unit} onChange={(e) => set('unit', e.target.value)}>{units.map((u) => <option key={u}>{u}</option>)}</select></Field>
                <Field label="Schedule" htmlFor="schedule" error={form.errors.schedule}><select id="schedule" value={form.data.schedule} onChange={(e) => set('schedule', e.target.value)}><option value="">Not a medicine</option>{['0', '1', '2', '3', '4', '5', '6'].map((s) => <option key={s} value={s}>{scheduleWords(s)}</option>)}</select></Field>
                <Field label="Never less than" unit={form.data.unit} htmlFor="least" error={form.errors.least}><input id="least" inputMode="numeric" value={form.data.least} onChange={(e) => set('least', e.target.value.replace(/\D/g, ''))} /></Field>
                <Field label="Number in the barcode" unit="14 figures" htmlFor="code" error={form.errors.code}><input id="code" inputMode="numeric" maxLength={14} value={form.data.code} onChange={(e) => set('code', e.target.value.replace(/\D/g, ''))} /></Field>
                {form.data.schedule === '' && <Field label="Made for one side only" unit="for implants" htmlFor="side"><select id="side" value={form.data.side} onChange={(e) => set('side', e.target.value)}><option value="">For both sides</option><option value="left">Only left</option><option value="right">Only right</option></select></Field>}
                {form.data.schedule === '5' && <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.book} onChange={(e) => form.setData('book', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />Keep it in the book for controlled medicines</label>}
                <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.off} onChange={(e) => form.setData('off', e.target.checked)} className="!size-6 !min-h-0 shrink-0" />We do not use it any more</label>
                <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Save</Button><Button quiet onClick={onBack}>Back</Button></div>
            </form>
        </Card>
    );
}

export default function ShelfItem({ item: i, units, ...frame }: CentreFrame & { item: ShelfItemFile; units: string[] }) {
    const [open, setOpen] = useState<{ id: string; what: 'waste' | 'move' } | 'change' | null>(null);
    const may = i.can.keep && (!i.book || i.can.give);
    return (
        <CentreShell at="shelf" title={i.title} frame={frame}>
            <Back />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{i.left === 0 ? 'Nothing here' : `${i.left} ${i.unit} here`}</h2><p className="mt-1 text-lg">{i.low ? `Too little. Order ${toOrder(i)} ${i.unit}.` : i.ends ? `The first ones end on ${day(i.ends)}.` : 'Enough for now.'}</p></div>{may && open !== 'change' && <Button quiet icon={Pencil} className="min-h-14 max-sm:w-full" onClick={() => setOpen('change')}>Change it</Button>}</section>
            {open === 'change' && <Change i={i} units={units} onBack={() => setOpen(null)} />}
            <Tiles tiles={[{ area: 'centres', icon: Boxes, value: String(i.stock.length), label: i.stock.length === 1 ? 'Batch' : 'Batches' }, { area: 'day', icon: PackageMinus, value: String(i.least), label: 'Never less than' }, { area: 'store', icon: CalendarClock, value: String(i.stock.filter((r) => r.days !== null && r.days < 60).length), label: 'End in 60 days' }, { area: 'control', icon: Tag, value: i.schedule ?? 'None', label: 'Schedule', note: i.book ? 'In the book' : undefined }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="centres" title="What lies where">{i.stock.length === 0 ? <p>Nothing is here.</p> : <ul className="grid gap-3">{i.stock.map((r) => (
                    <li key={r.id} className="rounded-2xl border-[1.5px] border-line p-3.5">
                        <div className="flex flex-wrap items-center justify-between gap-2.5"><span className="min-w-0"><b className="block text-lg break-words">{r.count} {r.unit}, {r.place}</b><span className="text-mute break-words">{r.batch ? `Batch ${r.batch}` : 'No batch'}{r.ends && `, ends ${day(r.ends)}`}</span></span><EndPill days={r.days} pulled={r.pulled} /></div>
                        {may && (open === null || open === 'change') && <div className="mt-3 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button quiet icon={ArrowRightLeft} aria-label={`Move batch ${r.batch} from ${r.place}`} onClick={() => setOpen({ id: r.id, what: 'move' })}>Move</Button><Button quiet icon={Trash2} aria-label={`Throw away batch ${r.batch} from ${r.place}`} onClick={() => setOpen({ id: r.id, what: 'waste' })}>Throw away</Button></div>}
                        {open !== null && open !== 'change' && open.id === r.id && (open.what === 'waste' ? <Waste r={r} book={i.book} onBack={() => setOpen(null)} /> : <Move r={r} places={i.places} onBack={() => setOpen(null)} />)}
                    </li>
                ))}</ul>}</Card>
                <ChartCard title="How much goes out" note={`${i.unit} per week, given and used`} first="Week of" labels={i.weeks.labels} series={[{ name: i.unit, values: i.weeks.values }]}><ColumnChart label={`${i.unit} that went out per week`} labels={i.weeks.labels} series={[{ name: i.unit, values: i.weeks.values }]} /></ChartCard>
                <Card title="All changes" note="Nobody can change a line. A mistake gets a line of its own." className="lg:col-span-2">{i.moves.length === 0 ? <p>Nothing yet.</p> : <ul>{i.moves.map((m) => <MoveLine key={m.id} m={m} />)}</ul>}{i.can.give && i.book && <Button quiet className="mt-3" onClick={() => router.visit(`/centre/shelf/book?item=${i.id}`)}>Open the book</Button>}</Card>
            </div>
        </CentreShell>
    );
}
