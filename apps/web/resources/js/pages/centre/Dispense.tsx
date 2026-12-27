import { newKey } from '@bwm/domain/bill';
import { scheduleWords, type DispenseFile } from '@bwm/domain/shelf';
import { router, useForm } from '@inertiajs/react';
import { PackageCheck, PackagePlus, TriangleAlert } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Back, GiveCard } from '@/kit/shelf';
import { Button, Card, Choice, Field } from '@/kit/ui';

function Prepare({ s, i }: { s: DispenseFile; i: DispenseFile['items'][number] }) {
    const best = i.fits.find((x) => x.same && x.left > 0);
    const form = useForm({ key: newKey(), line: i.line, item: best?.id ?? '', amount: String(i.most), same: false as boolean, paper: false as boolean, early: '' });
    const errors = form.errors;
    const chosen = i.fits.find((x) => x.id === form.data.item);
    if (i.fits.length === 0) return <div className="mt-3 rounded-2xl bg-k-tint p-4"><p>Nothing on your shelf has this strength and schedule. The patient can go to any pharmacy.</p><Button quiet icon={PackagePlus} className="mt-3 max-sm:w-full" onClick={() => router.visit('/centre/shelf/in')}>Goods in</Button></div>;
    return (
        <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/shelf/give/${s.id}`, { preserveScroll: true, onSuccess: () => window.scrollTo(0, 0) }); }}>
            <div className="grid gap-2.5 sm:grid-cols-2">{i.fits.map((x) => <Choice key={x.id} on={form.data.item === x.id} title={x.name} note={x.left === 0 ? 'Nothing left' : `${x.left} ${i.unit} here`} onPick={() => { form.setData('item', x.id); form.clearErrors(); }} />)}</div>
            {errors.item && <p role="alert" className="font-semibold text-bad">{errors.item}</p>}
            {chosen && !chosen.same && <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.same} onChange={(e) => { form.setData('same', e.target.checked); form.clearErrors('same'); }} className="!size-6 !min-h-0 shrink-0" />It has the same active ingredient. I looked at both boxes, and the patient knows</label>}
            {errors.same && <p role="alert" className="font-semibold text-bad">{errors.same}</p>}
            <Field label="How many?" unit={`${i.unit}, at most ${i.most}`} htmlFor={`amount-${i.line}`} error={errors.amount}><input id={`amount-${i.line}`} inputMode="numeric" maxLength={6} className="sm:!w-48" value={form.data.amount} onChange={(e) => { form.setData('amount', e.target.value.replace(/\D/g, '')); form.clearErrors('amount'); }} /></Field>
            {s.signed === 'paper' && <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.paper} onChange={(e) => { form.setData('paper', e.target.checked); form.clearErrors('paper'); }} className="!size-6 !min-h-0 shrink-0" />I hold the paper, and the doctor signed it by hand</label>}
            {errors.paper && <p role="alert" className="font-semibold text-bad">{errors.paper}</p>}
            {(errors.early || form.data.early) && <Field label="Why earlier than the doctor wrote?" htmlFor={`early-${i.line}`} error={errors.early}><input id={`early-${i.line}`} maxLength={200} autoComplete="off" value={form.data.early} onChange={(e) => { form.setData('early', e.target.value); form.clearErrors('early'); }} /></Field>}
            <Button type="submit" icon={PackageCheck} className="min-h-14 sm:justify-self-start" disabled={form.processing}>Prepare it</Button>
        </form>
    );
}

export default function Dispense({ script: s, ...frame }: CentreFrame & { script: DispenseFile }) {
    const ready = s.gives.filter((g) => g.state === 'ready');
    const done = s.gives.filter((g) => g.state === 'done');
    const alive = s.state === 'open' || s.state === 'part';
    return (
        <CentreShell at="shelf" title={`Prescription ${s.number}`} frame={frame}>
            <Back to="/centre/shelf/give">Give out medicine</Back>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{s.patient.name}</h2><p className="mt-1 text-lg">Born {day(s.patient.born)}, {s.patient.age}. Written by {s.by} on {day(s.day)}.</p></section>
            <p data-area="store" className="mt-4 flex items-start gap-3 rounded-3xl bg-k-tint p-4 text-lg"><TriangleAlert aria-hidden className="mt-0.5 shrink-0" /><span className="min-w-0 break-words"><b>Allergies:</b> {s.allergies}{s.told && s.told !== s.allergies && <>. Before the visit the patient wrote: {s.told}</>}</span></p>
            {s.signed === 'practice' && <p className="mt-4 rounded-3xl bg-k-tint p-4"><b>For practice only.</b> The signature service is a test. Give nothing to a real person.</p>}
            {ready.length > 0 && <Card area="support" title="Look again and hand out" className="mt-4"><ul className="grid items-start gap-3 xl:grid-cols-2">{ready.map((g) => <GiveCard key={g.id} g={g} licence={s.licence} />)}</ul></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">{s.items.map((i) => (
                <Card key={i.line} area="money" title={i.name} note={`${i.how}. ${scheduleWords(i.schedule)}`}>
                    {i.most === 0 ? <p>All of it is given.</p> : !alive ? <p>Nothing can be given any more.</p> : ready.some((g) => s.gives.length > 0 && g.wrote === i.name) ? <p>It is prepared.</p> : <Prepare s={s} i={i} />}
                </Card>
            ))}</div>
            {done.length > 0 && <Card title="Handed out here" className="mt-4"><ul className="grid items-start gap-3 xl:grid-cols-2">{done.map((g) => <GiveCard key={g.id} g={g} licence={s.licence} />)}</ul></Card>}
        </CentreShell>
    );
}
