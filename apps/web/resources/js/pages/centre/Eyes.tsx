import { land } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { emptyEye, eyeRules, lensWords, middle, orderWords, power, signed, type EyeFile, type EyeSaid, type EyeTest, type GlassesOrder } from '@bwm/domain/specialists';
import { router, useForm } from '@inertiajs/react';
import { Check, Eye, Glasses, PackageCheck, Pencil, Printer, Ruler, TriangleAlert, Truck } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, LineChart } from '@/kit/charts';
import { LensTable } from '@/kit/eyes';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, History, PatientHero, small, taken, todayHere, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Side = 'right' | 'left';
type Sign = '+' | '-' | '';
const names: Record<Side, string> = { right: 'Right eye', left: 'Left eye' };

/** The sign is a button of its own. So nobody can forget it, and nobody types it into the number. */
function Power({ id, label, about, value, onChange, error }: { id: string; label: string; about: string; value: string; onChange: (v: string) => void; error?: string }) {
    const [sign, setSign] = useState<Sign>(value.startsWith('-') ? '-' : value.startsWith('+') ? '+' : '');
    const [size, setSize] = useState(value.replace(/^[+-]/, ''));
    const say = (s: Sign, n: string) => { setSign(s); setSize(n); onChange(signed(s, n)); };
    return (
        <div>
            <label htmlFor={id} className="mb-1 block">{label}</label>
            <div className="flex gap-1.5">
                {(['+', '-'] as const).map((s) => <button key={s} type="button" aria-label={`${about}, ${label}: ${s === '+' ? 'plus' : 'minus'}`} aria-pressed={sign === s} onClick={() => say(s, size)} className={`grid size-12 shrink-0 place-items-center rounded-xl border-2 text-2xl font-bold ${sign === s ? 'border-k bg-k text-white' : 'border-line'}`}>{s === '+' ? '+' : '−'}</button>)}
                <input id={id} aria-label={`${about}, ${label}`} inputMode="decimal" maxLength={6} autoComplete="off" placeholder="0.00" className="min-w-0 flex-1" value={size} onChange={(e) => say(sign, e.target.value.replace(/[^\d.,]/g, ''))} />
            </div>
            {wrong(error)}
        </div>
    );
}

function TestForm({ file, old, doubts, onDone }: { file: EyeFile; old: EyeTest | null; doubts: string[]; onDone: () => void }) {
    const form = useForm({ key: newKey(), day: old?.day ?? todayHere(), reason: old?.reason ?? '', right: old?.right ?? emptyEye, left: old?.left ?? emptyEye, words: old?.words ?? '', corrects: old?.id ?? null, why: '', looked: false });
    const errors = form.errors as Record<string, string | undefined>;
    const set = (s: Side, part: Partial<EyeSaid>) => { form.setData((d) => ({ ...d, [s]: { ...d[s], ...part }, looked: false })); form.clearErrors(); };
    const text = (s: Side, k: keyof EyeSaid, label: string, unit?: string) => <Field label={label} unit={unit} htmlFor={`${s}-${k}`} error={errors[`${s}.${k}`]}><input id={`${s}-${k}`} aria-label={`${names[s]}, ${label}`} inputMode="decimal" maxLength={5} autoComplete="off" value={form.data[s][k]} onChange={(e) => set(s, { [k]: e.target.value.replace(',', '.').trim() })} /></Field>;
    const sight = (s: Side, k: 'plain' | 'best', label: string) => <Field label={label} htmlFor={`${s}-${k}`} error={errors[`${s}.${k}`]}><select id={`${s}-${k}`} aria-label={`${names[s]}, ${label}`} value={form.data[s][k]} onChange={(e) => set(s, { [k]: e.target.value })}><option value="">Not tested</option>{eyeRules.sight.map((x) => <option key={x}>{x}</option>)}</select></Field>;
    return (
        <Card className="mt-4" title={old ? 'Correct the test' : 'New eye test'} note="Right eye first. Leave out what you did not measure">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/eyes/patients/${file.patient.id}/tests`, { preserveState: true, onSuccess: (p) => { window.scrollTo(0, 0); if (taken(p)) onDone(); } }); }}>
                {doubts.length > 0 && <div role="alert" className="rounded-2xl bg-[#fff1cf] p-4"><p className="flex items-center gap-2 font-head text-lg font-bold"><TriangleAlert size={22} aria-hidden />Is this right?</p><ul className="mt-1 list-disc pl-6">{doubts.map((d) => <li key={d}>{d}</li>)}</ul><label className="mt-2 flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={form.data.looked} onChange={(e) => form.setData('looked', e.target.checked)} /><span>I looked again, and it is right</span></label></div>}
                <div className="grid gap-4 sm:grid-cols-2"><Field label="Why does the patient come?" htmlFor="reason" error={errors.reason}><input id="reason" maxLength={200} autoComplete="off" value={form.data.reason} onChange={(e) => { form.setData('reason', e.target.value); form.clearErrors(); }} /></Field><Field label="Day of the test" htmlFor="tested" error={errors.day}><input id="tested" type="date" max={todayHere()} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field></div>
                <div className="grid items-start gap-4 lg:grid-cols-2">{(['right', 'left'] as const).map((s) => (
                    <fieldset key={s} className="grid min-w-0 gap-3 rounded-2xl bg-k-tint p-3.5"><legend className="float-left mb-1 w-full font-head text-xl font-bold">{names[s]}</legend>
                        <div className="clear-both grid gap-3 sm:grid-cols-2">{sight(s, 'plain', 'Sees without glasses')}{sight(s, 'best', 'Sees with this lens')}</div>
                        <div className="grid gap-3 sm:grid-cols-2"><Power id={`${s}-sphere`} label="Sphere" about={names[s]} value={form.data[s].sphere} onChange={(v) => set(s, { sphere: v })} error={errors[`${s}.sphere`]} /><Power id={`${s}-cylinder`} label="Cylinder" about={names[s]} value={form.data[s].cylinder} onChange={(v) => set(s, { cylinder: v })} error={errors[`${s}.cylinder`]} /></div>
                        <div className="grid grid-cols-2 gap-3">{text(s, 'axis', 'Axis', '1 to 180')}<Field label="For near" unit="always +" htmlFor={`${s}-add`} error={errors[`${s}.add`]}><input id={`${s}-add`} aria-label={`${names[s]}, For near`} inputMode="decimal" maxLength={5} autoComplete="off" defaultValue={form.data[s].add.replace('+', '')} onChange={(e) => set(s, { add: signed('+', e.target.value) })} /></Field>{text(s, 'half', 'Nose to pupil', 'mm')}{text(s, 'height', 'Height below', 'mm')}</div>
                        <p className="text-lg" aria-live="polite">You typed: <b className="tabular-nums">{power(form.data[s].sphere) || '–'}{form.data[s].cylinder && ` / ${power(form.data[s].cylinder)}`}{form.data[s].axis && ` × ${form.data[s].axis}°`}{form.data[s].add && `, near ${power(form.data[s].add)}`}</b></p>
                    </fieldset>
                ))}</div>
                <Field label="What you found" unit="if you want" htmlFor="found"><textarea id="found" rows={3} maxLength={1000} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>
                {old && <Field label="What was wrong?" htmlFor="test-why" error={errors.why}><input id="test-why" maxLength={200} autoComplete="off" value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors(); }} /></Field>}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save the test</Button></div>
            </form>
        </Card>
    );
}

function Registration({ onDone, file }: { file: EyeFile; onDone: () => void }) {
    const form = useForm({ qualification: file.registration?.qualification ?? '', registration: file.registration?.registration ?? '' });
    return (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post('/centre/eyes/registration', { preserveState: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <p>This stands on each prescription. We do not check it at the council.</p>
            <Field label="Your qualification" htmlFor="qualification" error={form.errors.qualification}><input id="qualification" maxLength={80} autoComplete="off" value={form.data.qualification} onChange={(e) => form.setData('qualification', e.target.value)} /></Field>
            <Field label={`Your ${land().offices.council.name} number`} htmlFor="registration" error={form.errors.registration}><input id="registration" maxLength={30} autoComplete="off" value={form.data.registration} onChange={(e) => form.setData('registration', e.target.value)} /></Field>
            <Button type="submit" className="justify-self-start" disabled={form.processing}>Save</Button>
        </form>
    );
}

function SignForm({ file, test, onDone }: { file: EyeFile; test: EyeTest; onDone: () => void }) {
    const form = useForm({ key: newKey(), test: test.id, kind: '', lens: '', extras: '', advice: '', months: 12, way: file.signer ? 'service' : 'paper', pin: '', looked: false, in_app: true });
    return (
        <Card className="mt-4 max-w-4xl" title="Prescription for glasses" note={`From the test of ${day(test.day)}`}>
            {file.registration === null ? <Registration file={file} onDone={() => undefined} /> : (
                <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/eyes/patients/${file.patient.id}/scripts`); }}>
                    <LensTable right={test.right} left={test.left} />
                    <p>Nose to pupil: right {test.right.half || 'not measured'}, left {test.left.half || 'not measured'}.</p>
                    <Chips label="What are they for?" options={Object.entries(lensWords)} value={form.data.kind} onPick={(k) => { form.setData('kind', k); form.clearErrors(); }} error={form.errors.kind} />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Make and kind of the lens" htmlFor="lens" error={form.errors.lens}><input id="lens" maxLength={120} autoComplete="off" value={form.data.lens} onChange={(e) => { form.setData('lens', e.target.value); form.clearErrors(); }} /></Field>
                        <Field label="Extras" unit="if you want" htmlFor="extras"><input id="extras" maxLength={200} autoComplete="off" value={form.data.extras} onChange={(e) => form.setData('extras', e.target.value)} /></Field>
                        <Field label="How to wear them" unit="if you want" htmlFor="advice"><input id="advice" maxLength={300} autoComplete="off" value={form.data.advice} onChange={(e) => form.setData('advice', e.target.value)} /></Field>
                        <Field label="How long is it good?" htmlFor="months" error={form.errors.months}><select id="months" value={form.data.months} onChange={(e) => form.setData('months', Number(e.target.value))}>{eyeRules.months.map((m) => <option key={m} value={m}>{m} months from the test</option>)}</select></Field>
                    </div>
                    {file.signer && <Chips label="How do you sign?" options={[['service', file.signer.title], ['paper', 'Print and sign by hand']]} value={form.data.way} onPick={(k) => form.setData('way', k)} />}
                    {form.data.way === 'service' && <Field label="Your PIN at the signature service" htmlFor="pin" error={form.errors.pin}><input id="pin" type="password" inputMode="numeric" className="max-w-xs" autoComplete="off" maxLength={20} value={form.data.pin} onChange={(e) => form.setData('pin', e.target.value)} /></Field>}
                    <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={form.data.looked} onChange={(e) => { form.setData('looked', e.target.checked); form.clearErrors(); }} /><span>I compared each number with my test, also + and −</span></label>{wrong(form.errors.looked)}
                    <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={form.data.in_app} onChange={(e) => form.setData('in_app', e.target.checked)} /><span>Show it in the app of the patient</span></label>
                    <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Make the prescription</Button></div>
                </form>
            )}
        </Card>
    );
}

function OrderForm({ script, onDone }: { script: string; onDone: () => void }) {
    const form = useForm({ key: newKey(), frame: '', from: '', due: '', words: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/eyes/scripts/${script}/orders`, { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Frame" htmlFor="frame" error={form.errors.frame}><input id="frame" maxLength={120} autoComplete="off" value={form.data.frame} onChange={(e) => { form.setData('frame', e.target.value); form.clearErrors(); }} /></Field>
            <Field label="Who makes them?" htmlFor="maker" error={form.errors.from}><input id="maker" maxLength={120} autoComplete="off" value={form.data.from} onChange={(e) => { form.setData('from', e.target.value); form.clearErrors(); }} /></Field>
            <Field label="When should they be here?" htmlFor="due" error={form.errors.due}><input id="due" type="date" min={todayHere()} className="max-w-xs" value={form.data.due} onChange={(e) => { form.setData('due', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Truck} disabled={form.processing}>Write down the order</Button></div>
        </form>
    );
}

function OrderCard({ o, may }: { o: GlassesOrder; may: boolean }) {
    const [open, setOpen] = useState<'check' | 'back' | 'cancel' | null>(null);
    const [measured, setMeasured] = useState(false);
    const [due, setDue] = useState('');
    const path = `/centre/eyes/orders/${o.id}`;
    const go = (data: Record<string, string | boolean>) => router.post(path, data, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) setOpen(null); } });
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5">
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><b className="font-head text-lg break-words">{o.frame}</b><p className="break-words text-mute">{o.from}. Prescription {o.script}, ordered {day(o.day)}</p>{o.words && <p className="break-words">{o.words}</p>}</div><Pill area={o.late ? 'support' : o.state === 'here' ? 'day' : o.state === 'cancelled' ? 'control' : 'money'}>{o.late ? `Late since ${day(o.due)}` : o.state === 'ordered' ? `Comes ${day(o.due)}` : o.state === 'here' ? 'To measure' : orderWords[o.state]}</Pill></div>
            {may && !open && <div className="mt-2.5 flex flex-wrap gap-2">
                {o.state === 'ordered' && <Button icon={PackageCheck} className={small} onClick={() => go({ to: 'here' })}>They are here</Button>}
                {o.state === 'here' && <Button icon={Ruler} className={small} onClick={() => setOpen('check')}>I measured them</Button>}
                {o.state === 'ready' && <Button icon={Check} className={small} onClick={() => go({ to: 'collected' })}>Collected</Button>}
                {['here', 'ready', 'collected'].includes(o.state) && <Button quiet className={small} onClick={() => setOpen('back')}>Send back</Button>}
                {['ordered', 'here', 'ready'].includes(o.state) && <Button quiet className={small} onClick={() => setOpen('cancel')}>Cancel the order</Button>}
            </div>}
            {open === 'check' && <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5"><p>Glasses from a laboratory can be wrong. Measure both lenses, also the axis and the middle, and compare them with prescription {o.script}.</p><label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={measured} onChange={(e) => setMeasured(e.target.checked)} /><span>I measured both lenses, and they fit</span></label><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(null)}>Back</Button><Button icon={Check} onClick={() => go({ to: 'ready', measured })}>Ready to collect</Button></div></div>}
            {open === 'back' && <WordsForm path={path} name="words" label="What is wrong?" button="Send them back" more={{ to: 'ordered', due }} onDone={() => setOpen(null)} extra={<Field label="When will they be here again?" htmlFor="again-due"><input id="again-due" type="date" min={todayHere()} className="max-w-xs" value={due} onChange={(e) => setDue(e.target.value)} /></Field>} />}
            {open === 'cancel' && <WordsForm path={path} name="words" label="Why?" button="Cancel it" more={{ to: 'cancelled' }} onDone={() => setOpen(null)} />}
        </li>
    );
}

export default function Eyes({ file: f, doubts, ...frame }: CentreFrame & { file: EyeFile; doubts: string[] }) {
    const [open, setOpen] = useState<'test' | 'sign' | `fix ${string}` | `order ${string}` | `stop ${string}` | null>(null);
    const good = f.tests.filter((t) => !t.corrected);
    const newest = good[0];
    const trend = good.filter((t) => t.right.sphere || t.left.sphere).toReversed();
    const fixing = open?.startsWith('fix ') ? f.tests.find((t) => t.id === open.slice(4)) ?? null : null;
    const close = () => setOpen(null);
    const go = (to: NonNullable<typeof open>) => { setOpen(to); window.scrollTo(0, 0); };
    const months = trend.map((t) => day(t.day).slice(day(t.day).indexOf(' ') + 1));
    const series = [{ name: 'Right', values: trend.map((t) => middle(t.right)) }, { name: 'Left', values: trend.map((t) => middle(t.left)) }];
    const low = Math.floor(Math.min(0, ...series.flatMap((s) => s.values)));
    const shown = (n: number) => power(n.toFixed(2));
    const ready = f.scripts.find((s) => s.state === 'good');
    if (open === 'test' || fixing) return <CentreShell at="eyes" title="Eyes" frame={frame}><TestForm key={fixing?.id ?? 'new'} file={f} old={fixing} doubts={doubts} onDone={close} /></CentreShell>;
    return (
        <CentreShell at="eyes" title="Eyes" frame={frame}>
            <PatientHero p={f.patient} text={newest ? `Tested on ${day(newest.day)}. ${ready ? `Prescription good until ${day(ready.paper.until)}.` : 'No good prescription.'}` : 'No eye test here yet.'}>{f.may && <Button icon={Eye} className="min-h-14 max-sm:w-full" onClick={() => go('test')}>New eye test</Button>}</PatientHero>
            {open === 'sign' && newest && <SignForm file={f} test={newest} onDone={close} />}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {newest && open !== 'sign' && <Card title="Newest test" note={`${day(newest.day)}, ${newest.by}. ${newest.reason}`}>
                        <LensTable right={newest.right} left={newest.left} />
                        <p className="mt-3">Sees without glasses: right {newest.right.plain || 'not tested'}, left {newest.left.plain || 'not tested'}. With this lens: right {newest.right.best || 'not tested'}, left {newest.left.best || 'not tested'}.</p>
                        {newest.words && <p className="mt-2 break-words whitespace-pre-line">{newest.words}</p>}
                        {f.may && <div className="mt-3 flex flex-wrap gap-2.5"><Button icon={Glasses} onClick={() => go('sign')}>Prescribe glasses</Button><Button quiet icon={Pencil} onClick={() => go(`fix ${newest.id}`)}>Correct</Button></div>}
                    </Card>}
                    {f.orders.length > 0 && <Card title="Orders"><ul className="grid gap-2.5">{f.orders.map((o) => <OrderCard key={o.id + o.state} o={o} may={f.may} />)}</ul></Card>}
                    {f.scripts.length > 0 && <Card title="Prescriptions"><ul className="grid gap-2.5">{f.scripts.map((s) => (
                        <li key={s.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><b className="font-head text-lg">Glasses {s.number}</b><p className="break-words text-mute">{lensWords[s.paper.kind]}. {s.paper.lens}</p>{s.why && <p className="break-words">{s.why}</p>}</div><Pill area={s.state === 'good' ? 'money' : 'control'}>{s.state === 'good' ? `Until ${day(s.paper.until)}` : s.state === 'over' ? 'Too old' : 'Stopped'}</Pill></div>
                            {!open?.endsWith(s.id) && <div className="mt-2.5 flex flex-wrap gap-2"><Button quiet icon={Printer} className={small} aria-label={`Open glasses ${s.number}`} onClick={() => router.visit(`/centre/eyes/scripts/${s.id}`)}>Open</Button>{f.may && s.state === 'good' && <><Button quiet icon={Truck} className={small} aria-label={`Order glasses ${s.number}`} onClick={() => setOpen(`order ${s.id}`)}>Order</Button><Button quiet className={small} aria-label={`Stop glasses ${s.number}`} onClick={() => setOpen(`stop ${s.id}`)}>Stop</Button></>}</div>}
                            {open === `order ${s.id}` && <OrderForm script={s.id} onDone={close} />}{open === `stop ${s.id}` && <WordsForm path={`/centre/eyes/scripts/${s.id}/stop`} label="Why?" button="Stop it" onDone={close} />}
                        </li>
                    ))}</ul></Card>}
                    {trend.length > 1 && <ChartCard title="How the eyes change" note="Middle strength of the lens" first="Test" labels={months} series={series} format={shown}><LineChart label="Middle strength of the lens" labels={months} series={series} from={low} format={shown} axis={(n) => (n > 0 ? `+${n}` : String(n).replace('-', '−'))} /></ChartCard>}
                </div>
                <div className="grid min-w-0 gap-4">
                    {f.tests.length > 1 && <Card title="Earlier tests"><ul className="grid gap-2.5">{f.tests.filter((t) => t !== newest).map((t) => <li key={t.id} className="border-b border-line pb-2 last:border-0"><b>{day(t.day)}</b>, {t.by}<span className={`block tabular-nums ${t.corrected ? 'text-mute line-through' : ''}`}>Right {power(t.right.sphere) || '–'}{t.right.cylinder && ` / ${power(t.right.cylinder)} × ${t.right.axis}°`}<br />Left {power(t.left.sphere) || '–'}{t.left.cylinder && ` / ${power(t.left.cylinder)} × ${t.left.axis}°`}</span>{t.corrected && <span className="block text-mute">Corrected by {t.corrected.by}: {t.corrected.why}</span>}</li>)}</ul></Card>}
                    <History lines={f.lines} />
                </div>
            </div>
        </CentreShell>
    );
}
