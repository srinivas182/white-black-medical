import { newKey } from '@bwm/domain/bill';
import type { Urgency } from '@bwm/domain/queue';
import type { Health } from '@bwm/domain/visit';
import type { ToUse } from '@bwm/domain/shelf';
import { farOutside, newest, numberText, trendFrom, trendOf, trends, type MeasureKey, type TreatmentLine, type VitalSet } from '@bwm/domain/vitals';
import { router, useForm } from '@inertiajs/react';
import { Activity, Check, HeartPulse, Info, NotebookPen, Pencil, Plus, ShieldAlert, Syringe, Thermometer, TriangleAlert, Undo2, Wind } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, LineChart } from '@/kit/charts';
import { HealthLines } from '@/kit/Health';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { UrgentChoice, UrgentPill } from '@/kit/Urgent';
import { ValueLines, VitalsForm, type LevelsNow } from '@/kit/Vitals';

interface Props extends CentreFrame {
    patient: { id: string; name: string; number: number; age: number; birthDate: string; unchecked: boolean; asksPregnancy: boolean };
    visit: { id: string; state: string; billed: boolean } | null; told: Health | null; place: { id: string; number: number; urgency: Urgency; because: string | null } | null;
    sets: VitalSet[]; treatments: TreatmentLine[]; services: { id: string; name: string }[]; levels: LevelsNow; /** What lies on the own shelf. Null: no shelf here. */ onShelf: ToUse[] | null;
}
const when = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;

function HowUrgent({ patient, place }: { patient: string; place: NonNullable<Props['place']> }) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ urgency: Urgency; because: string }>({ urgency: place.urgency, because: place.because ?? '' });
    return (
        <Card area="day" title={`Waits with number ${place.number}`} note={place.because ?? 'You decide how urgent it is. The computer never does.'} className="mt-4" action={<UrgentPill urgency={place.urgency} />}>
            {!open && <Button quiet className="max-sm:w-full" onClick={() => setOpen(true)}>How urgent?</Button>}
            {open && (
                <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.put(`/centre/patients/${patient}/urgency`, { preserveScroll: true, onSuccess: () => setOpen(false) }); }}>
                    <UrgentChoice urgency={form.data.urgency} because={form.data.because} error={form.errors.because} onChange={(c) => form.setData((d) => ({ ...d, ...c }))} />
                    <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} className="max-sm:w-full" disabled={form.processing}>Change the queue</Button><Button quiet className="max-sm:w-full" onClick={() => setOpen(false)}>Back</Button></div>
                </form>
            )}
        </Card>
    );
}

function TreatmentForm({ patient, services, shelf, onDone }: { patient: string; services: Props['services']; shelf: Props['onShelf']; onDone: () => void }) {
    const form = useForm({ key: newKey(), service: '', what: '', items: [{ name: '', count: '1', batch: '', stock: '' }] });
    const errors = form.errors as Record<string, string | undefined>;
    const item = (i: number, change: Partial<{ name: string; count: string; batch: string; stock: string }>) => form.setData('items', form.data.items.map((x, j) => (j === i ? { ...x, ...change } : x)));
    return (
        <form noValidate className="mb-4 grid gap-4 rounded-3xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/patients/${patient}/treatments`, { preserveState: true, onSuccess: () => { onDone(); window.scrollTo(0, 0); } }); }}>
            <Field label="What was done?" htmlFor="service"><select id="service" value={form.data.service} onChange={(e) => { form.setData('service', e.target.value); form.clearErrors(); }}><option value="">Not in the price list</option>{services.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></Field>
            <Field label="More about it" htmlFor="what" error={errors.what}><input id="what" autoComplete="off" maxLength={300} value={form.data.what} onChange={(e) => { form.setData('what', e.target.value); form.clearErrors(); }} placeholder="For example: left hand, clean" /></Field>
            <fieldset className="grid gap-3"><legend className="mb-2 font-semibold">What did you use?</legend>
                {form.data.items.map((x, i) => (
                    <div key={i} className="grid grid-cols-[1fr_5.5rem] gap-2.5 sm:grid-cols-[1fr_6rem_10rem]">
                        {shelf && shelf.length > 0 && <select aria-label={`From the shelf, item ${i + 1}`} className="col-span-full" value={x.stock} onChange={(e) => { const s = shelf.find((r) => r.id === e.target.value); item(i, { stock: s?.id ?? '', name: s?.name ?? '', batch: s?.batch ?? '' }); }}><option value="">Not from the shelf, I type it</option>{shelf.map((s) => <option key={s.id} value={s.id}>{s.name}{s.batch && `, batch ${s.batch}`}{s.ends && `, ends ${day(s.ends)}`} ({s.left} here)</option>)}</select>}
                        <input aria-label={`Item ${i + 1}`} readOnly={x.stock !== ''} autoComplete="off" maxLength={80} value={x.name} onChange={(e) => item(i, { name: e.target.value })} placeholder="Item" />
                        <input aria-label={`How many of item ${i + 1}`} inputMode="numeric" maxLength={3} value={x.count} onChange={(e) => item(i, { count: e.target.value })} />
                        <input aria-label={`Batch of item ${i + 1}`} readOnly={x.stock !== ''} autoComplete="off" maxLength={40} value={x.batch} onChange={(e) => item(i, { batch: e.target.value })} placeholder="Batch" className="max-sm:col-span-2" />
                        {errors[`items.${i}.count`] && <p role="alert" className="col-span-full font-semibold text-bad">{errors[`items.${i}.count`]}</p>}
                    </div>
                ))}
                {form.data.items.length < 10 && <Button quiet icon={Plus} className="justify-self-start" onClick={() => form.setData('items', [...form.data.items, { name: '', count: '1', batch: '', stock: '' }])}>One more item</Button>}
            </fieldset>
            <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} className="max-sm:w-full" disabled={form.processing}>Save and sign</Button><Button quiet className="max-sm:w-full" onClick={onDone}>Back</Button></div>
        </form>
    );
}

function TakeBack({ patient, line, onDone }: { patient: string; line: TreatmentLine; onDone: () => void }) {
    const form = useForm({ why: '' });
    return (
        <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/patients/${patient}/treatments/${line.id}/undo`, { preserveScroll: true, onSuccess: onDone }); }}>
            <Field label="What was wrong?" htmlFor={`why-${line.id}`} error={form.errors.why}><input id={`why-${line.id}`} autoComplete="off" maxLength={200} value={form.data.why} onChange={(e) => form.setData('why', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Take it back</Button></div>
        </form>
    );
}

export default function Care({ patient: p, visit, told, place, sets, treatments, services, onShelf, levels, ...frame }: Props) {
    const [form, setForm] = useState<'none' | 'measure' | 'treat' | VitalSet>('none');
    const [back, setBack] = useState('');
    const [all, setAll] = useState(false);
    const drawable = Object.entries(trends).filter(([, t]) => trendOf(sets, t.keys).labels.length > 1);
    const [picked, setPicked] = useState('pressure');
    const shown = drawable.find(([k]) => k === picked) ?? drawable[0];
    const last = sets.find((s) => !s.old && !s.gone);
    const tile = (key: MeasureKey) => {
        const found = newest(sets, key);
        const sign = found?.set.points[key] ?? 0;
        return { value: found ? (key === 'systolic' ? `${found.value}/${found.set.values.diastolic}` : `${numberText(found.value)}${key === 'oxygen' ? '%' : key === 'temperature' ? '°' : ''}`) : 'None yet', note: found ? `${sign ? `${levels.words[sign]}. ` : ''}${day(found.set.at.slice(0, 10))}` : 'Not measured' };
    };
    const trend = shown && trendOf(sets, shown[1].keys);
    const list = all ? sets : sets.slice(0, 4);
    const child = p.age < levels.fromAge;
    const allergy = told?.allergies;
    const far = farOutside(sets);
    return (
        <CentreShell at="patients" title="Vitals and treatment" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{p.name}</h2><p className="mt-1 text-lg">{p.age} years old, born {day(p.birthDate)}, file {p.number}</p><p className="mt-1">{last ? `Last measured ${when(last.at)} by ${last.by}` : 'Not measured here yet'}</p></div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto"><Button quiet icon={Syringe} className="min-h-14" onClick={() => setForm('treat')}>Treatment</Button><Button icon={HeartPulse} className="min-h-14" onClick={() => setForm('measure')}>Measure</Button></div>
            </section>
            {p.unchecked && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4 text-lg"><b>Check who this is.</b> Ask for the name and birth date before you go on.</p>}
            {told && <Card area="store" title="Written by the patient" note="Before the visit. Ask again before you rely on it." className="mt-4">{allergy && <p className="mb-3 flex items-center gap-2.5 rounded-2xl bg-[#fde7ea] p-3.5 text-lg"><ShieldAlert aria-hidden className="shrink-0 text-bad" /><span><b>Allergies:</b> {allergy}</span></p>}<HealthLines health={told} /></Card>}
            {place && <HowUrgent patient={p.id} place={place} />}
            {form === 'measure' && <VitalsForm patient={p} asksPregnancy={p.asksPregnancy} levels={levels} onDone={() => setForm('none')} />}
            {typeof form === 'object' && <VitalsForm key={form.id} patient={p} old={form} asksPregnancy={p.asksPregnancy} levels={levels} onDone={() => setForm('none')} />}
            {far && <p role="alert" className="mt-4 flex items-center gap-3 rounded-3xl bg-[#fde7ea] p-4 text-lg"><TriangleAlert size={28} aria-hidden className="shrink-0 text-bad" /><span><b>{far}.</b> {levels.words['3']}.</span></p>}
            {levels.test && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>Test levels.</b> No doctor has approved these signs. Use them only with made-up patients.</p>}
            <p className="mt-4 flex items-start gap-3 rounded-3xl bg-[#e8ecff] p-4"><Info aria-hidden className="mt-0.5 shrink-0" /><span>{!levels.on ? <><b>No warning signs.</b> A doctor has not approved the levels yet. Judge each value yourself.</> : child ? <><b>No warning signs for children.</b> The levels start at {levels.fromAge} years. Judge each value yourself.</> : <><b>Signs are a help, not a diagnosis.</b> No sign does not mean that all is well.</>}</span></p>
            <Tiles tiles={[
                { area: 'store', icon: HeartPulse, label: 'Blood pressure', ...tile('systolic') }, { area: 'support', icon: Activity, label: 'Pulse', ...tile('pulse') },
                { area: 'day', icon: Thermometer, label: 'Temperature', ...tile('temperature') }, { area: 'setup', icon: Wind, label: 'Oxygen', ...tile('oxygen') },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.25fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {shown && trend ? (
                        <div className="grid min-w-0 gap-3">
                            <div role="group" aria-label="What to draw" className="flex flex-wrap gap-2">{drawable.map(([k, t]) => <button key={k} type="button" aria-pressed={k === shown[0]} onClick={() => setPicked(k)} className={`min-h-11 rounded-full border-2 px-4 font-semibold ${k === shown[0] ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`}>{t.title}</button>)}</div>
                            <ChartCard title={shown[1].title} note={`${shown[1].unit}, the last ${trend.labels.length} measurements. The scale does not start at 0.`} labels={trend.labels} format={numberText} series={trend.lines.map((values, i) => ({ name: shown[1].keys.length > 1 ? ['Upper', 'Lower'][i]! : shown[1].title, values }))}>
                                <LineChart label={`${shown[1].title} over time`} labels={trend.labels} from={trendFrom(trend.lines)} format={numberText} series={trend.lines.map((values, i) => ({ name: shown[1].keys.length > 1 ? ['Upper', 'Lower'][i]! : shown[1].title, values }))} />
                            </ChartCard>
                        </div>
                    ) : <Card title="Over time"><p>The line starts with the second measurement.</p></Card>}
                    <Card title="All measurements" note="Nothing is deleted. A mistake is crossed out.">
                        {sets.length === 0 && <p>None yet. Tap Measure.</p>}
                        <ul className="grid gap-3">
                            {list.map((s) => (
                                <li key={s.id} className={`rounded-2xl border-[1.5px] border-line p-3.5 ${s.old || s.gone ? 'bg-[#f1f4fa]' : ''}`}>
                                    <div className="mb-2.5 flex flex-wrap items-center gap-x-3 gap-y-1"><p className="min-w-44 flex-1"><b className="font-head text-lg">{when(s.at)}</b><span className="block text-mute">{s.by}</span></p>{s.old ? <Pill area="control">Corrected</Pill> : s.gone ? <Pill area="control">Taken out</Pill> : <Button quiet icon={Pencil} className="!min-h-11 !px-3.5 !text-base" onClick={() => { setForm(s); window.scrollTo(0, 0); }} aria-label={`Correct the measurement of ${when(s.at)}`}>Correct</Button>}</div>
                                    {!s.gone && <ValueLines values={s.values} points={s.points} words={levels.words} crossed={s.old} />}
                                    {s.note && <p className="mt-2">{s.note}</p>}
                                    {s.why && <p className="mt-2 font-semibold">{s.gone ? 'Taken out' : 'Corrected'}: {s.why}</p>}
                                </li>
                            ))}
                        </ul>
                        {sets.length > 4 && <Button quiet className="mt-3 max-sm:w-full" onClick={() => setAll(!all)}>{all ? 'Show fewer' : `Show all ${sets.length}`}</Button>}
                    </Card>
                </div>
                <Card area="money" title="Treatment" note="What was done, and what was used. The patient can read it.">
                    {form === 'treat' && <TreatmentForm patient={p.id} services={services} shelf={onShelf} onDone={() => setForm('none')} />}
                    {treatments.length === 0 && form !== 'treat' && <p>Nothing written down yet.</p>}
                    <ul className="grid gap-3">
                        {treatments.map((t) => (
                            <li key={t.id} className={`rounded-2xl border-[1.5px] border-line p-3.5 ${t.undone ? 'bg-[#f1f4fa]' : ''}`}>
                                <div className="flex flex-wrap items-start gap-3"><p className="min-w-40 flex-1"><b className={`font-head text-lg break-words ${t.undone ? 'line-through' : ''}`}>{t.what}</b><span className="block text-mute">{when(t.at)}, {t.by}</span></p>{!t.undone && back !== t.id && <Button quiet icon={Undo2} className="!min-h-11 !px-3.5 !text-base" onClick={() => setBack(t.id)} aria-label={`Take back ${t.what}`}>Take back</Button>}</div>
                                {t.items.length > 0 && <ul className="mt-2 grid gap-1">{t.items.map((x, i) => <li key={i}>{x.count} × {x.name}{x.batch && <span className="text-mute">, batch {x.batch}</span>}</li>)}</ul>}
                                {t.undone && <p className="mt-2 font-semibold">Taken back: {t.undone}</p>}
                                {back === t.id && <TakeBack patient={p.id} line={t} onDone={() => setBack('')} />}
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>
            <div className="mt-4 flex flex-wrap gap-2.5">{frame.can.notes && <Button icon={NotebookPen} className="max-sm:w-full" onClick={() => router.visit(`/centre/patients/${p.id}/story`)}>Story and notes</Button>}{visit && <Button quiet className="max-sm:w-full" onClick={() => router.visit(`/centre/visits/${visit.id}`)}>Visit of today</Button>}<Button quiet className="max-sm:w-full" onClick={() => router.visit(`/centre/patients/${p.id}`)}>File of the patient</Button></div>
        </CentreShell>
    );
}
