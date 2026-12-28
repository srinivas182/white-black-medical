import { land } from '@bwm/domain/place';
import { dapUnits, doses, imageKinds, imageRules, imageSources, type ImageExam, type ImageKind, type ImageMachine } from '@bwm/domain/imaging';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, BookOpenCheck, Plus } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Page { machines: ImageMachine[]; exams: ImageExam[]; questions: { key: string; when: string; ask: string; stops: boolean; todo: string }[]; mark: string; middles: Record<string, number | null>; accepted: { by: string; registration: string; on: string } | null; mayAccept: boolean }
const kinds = Object.entries(imageKinds) as [ImageKind, (typeof imageKinds)[ImageKind]][];
const box = '!size-6 !min-h-0 shrink-0';
const tick = 'flex min-h-12 items-center gap-3';

function MachineForm({ m, onDone }: { m?: ImageMachine; onDone: () => void }) {
    const form = useForm({ id: m?.id ?? null, name: m?.name ?? '', kind: m?.kind ?? ('xray' as ImageKind), place: m?.place ?? '', dapUnit: m?.dapUnit ?? 'mGy·cm²', from: m?.from ?? '08:00', until: m?.until ?? '17:00', licence: m?.licence ?? '', licenceUntil: m?.licenceUntil ?? '', active: m?.active ?? (true as boolean) });
    const put = (k: 'name' | 'kind' | 'place' | 'dapUnit' | 'from' | 'until' | 'licence' | 'licenceUntil', label: string, type = 'text') => <Field label={label} htmlFor={`m-${k}`} error={form.errors[k]}><input id={`m-${k}`} type={type} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value as never); form.clearErrors(k); }} /></Field>;
    const now = imageKinds[form.data.kind];
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/imaging/setup/machines', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-3 sm:grid-cols-2">{put('name', 'Name of the machine')}<Field label="What is it?" htmlFor="m-kind" error={form.errors.kind}><select id="m-kind" value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value as ImageKind)}>{kinds.map(([k, v]) => <option key={k} value={k}>{v.title}</option>)}</select></Field>{put('place', 'Where?')}<div className="grid grid-cols-2 gap-3">{put('from', 'From', 'time')}{put('until', 'Until', 'time')}</div>
                {now.radiation && <>{put('licence', `Number of the ${land().offices.medicines} licence`)}{put('licenceUntil', 'Licence until', 'date')}</>}
                {now.dose.includes('dap') && <Field label="Unit of the dose on its screen" htmlFor="m-dap"><select id="m-dap" value={form.data.dapUnit} onChange={(e) => form.setData('dapUnit', e.target.value)}>{dapUnits.map((u) => <option key={u}>{u}</option>)}</select></Field>}</div>
            {m && <label className={tick}><input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} className={box} />In use</label>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the machine</Button></div>
        </form>
    );
}

function ExamForm({ x, onDone }: { x?: ImageExam; onDone: () => void }) {
    const form = useForm({ id: x?.id ?? null, name: x?.name ?? '', kind: x?.kind ?? ('xray' as ImageKind), minutes: String(x?.minutes ?? 15), prepare: x?.prepare ?? '', sided: x?.sided ?? (false as boolean), womb: x?.womb ?? (false as boolean), asks: (x?.asks ?? []).join('\n'), level: x?.level ? String(x.level) : '', levelFrom: x?.levelFrom ?? '', active: x?.active ?? (true as boolean) });
    const errors = form.errors as Record<string, string | undefined>;
    const main = imageKinds[form.data.kind].main;
    const askError = Object.entries(errors).find(([k]) => k.startsWith('asks'))?.[1];
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, asks: d.asks.split('\n').map((a) => a.trim()).filter(Boolean), level: d.level.replace(',', '.') || null } as never)); form.post('/centre/imaging/setup/exams', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label="What is pictured?" htmlFor="x-name" error={errors.name}><input id="x-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
                <Field label="With which kind of machine?" htmlFor="x-kind"><select id="x-kind" value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value as ImageKind)}>{kinds.map(([k, v]) => <option key={k} value={k}>{v.title}</option>)}</select></Field>
                <Field label="How long?" unit="minutes" htmlFor="x-min" error={errors.minutes}><input id="x-min" inputMode="numeric" value={form.data.minutes} onChange={(e) => { form.setData('minutes', e.target.value); form.clearErrors('minutes'); }} /></Field>
                <Field label="What does the patient do before?" unit="if anything" htmlFor="x-prep" error={errors.prepare}><input id="x-prep" maxLength={300} value={form.data.prepare} onChange={(e) => form.setData('prepare', e.target.value)} /></Field>
            </div>
            <label className={tick}><input type="checkbox" checked={form.data.sided} onChange={(e) => form.setData('sided', e.target.checked)} className={box} />It has a left and a right</label>
            {imageKinds[form.data.kind].radiation && <label className={tick}><input type="checkbox" checked={form.data.womb} onChange={(e) => form.setData('womb', e.target.checked)} className={box} />The beam goes between the knees and the diaphragm. Then we ask about pregnancy</label>}
            <Field label="Your own questions, one on each line" unit="a yes stops" htmlFor="x-asks" error={askError}><textarea id="x-asks" rows={3} value={form.data.asks} onChange={(e) => { form.setData('asks', e.target.value); form.clearErrors(); }} /></Field>
            {main && <div className="grid gap-3 sm:grid-cols-2"><Field label="Level to compare with" unit={main === 'dap' ? 'mGy·cm²' : doses[main].unit} htmlFor="x-level" error={errors.level}><input id="x-level" inputMode="decimal" value={form.data.level} onChange={(e) => { form.setData('level', e.target.value); form.clearErrors('level'); }} /></Field><Field label="Who says so?" htmlFor="x-from" error={errors.level_from ?? errors.levelFrom}><input id="x-from" maxLength={160} value={form.data.levelFrom} onChange={(e) => { form.setData('levelFrom', e.target.value); form.clearErrors(); }} /></Field></div>}
            {x && <label className={tick}><input type="checkbox" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} className={box} />Can be ordered</label>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the picture</Button></div>
        </form>
    );
}

function Accept({ mark }: { mark: string }) {
    const form = useForm({ mark, registration: '', read: false as boolean });
    return (
        <form noValidate className="mt-4 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/imaging/setup/accept', { preserveScroll: true }); }}>
            <Field label={`Your ${land().offices.council.name} number`} htmlFor="reg" error={form.errors.registration}><input id="reg" autoComplete="off" value={form.data.registration} onChange={(e) => { form.setData('registration', e.target.value); form.clearErrors('registration'); }} /></Field>
            <div><label className={`${tick} font-semibold`}><input type="checkbox" checked={form.data.read} onChange={(e) => { form.setData('read', e.target.checked); form.clearErrors('read'); }} className={box} />I have read each one. They fit our machines and our patients</label>{wrong(form.errors.read)}</div>
            <Button type="submit" icon={BookOpenCheck} className="sm:justify-self-start" disabled={form.processing}>Ask these from now on</Button>
        </form>
    );
}

export default function ImagingSetup({ page: p, ...frame }: CentreFrame & { page: Page }) {
    const [machine, setMachine] = useState<string | null>(null);
    const [exam, setExam] = useState<string | null>(null);
    const [find, setFind] = useState('');
    const exams = p.exams.filter((x) => x.name.toLowerCase().includes(find.trim().toLowerCase()));
    const words = { womb: `When the beam or the magnet can reach a child, age ${imageRules.pregnantFrom} to ${imageRules.pregnantTo}`, radiation: 'Before each picture with radiation', magnet: 'Before MRI' } as Record<string, string>;
    return (
        <CentreShell at="imaging" title="Machines and pictures" frame={frame}>
            <Button quiet icon={ArrowLeft} className="mb-4" onClick={() => router.visit('/centre/imaging')}>Imaging</Button>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4">
                    <Card title="Machines that make pictures" action={machine === null ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setMachine('new')}>Add a machine</Button> : undefined}>
                        {machine === 'new' && <div className="mb-3"><MachineForm onDone={() => setMachine(null)} /></div>}
                        {p.machines.length ? <ul className="grid gap-2.5">{p.machines.map((m) => <li key={m.id} className="rounded-2xl border-[1.5px] border-line p-3.5">{machine === m.id ? <MachineForm m={m} onDone={() => setMachine(null)} /> : <div className="flex flex-wrap items-center justify-between gap-3"><span className="min-w-0"><b className="block font-head text-lg break-words">{m.name}</b><span className="text-mute">{imageKinds[m.kind].title}{m.place && `, ${m.place}`}, {m.from} to {m.until}</span>{imageKinds[m.kind].radiation && <span className="block">{m.licence ? `Licence ${m.licence}${m.licenceUntil ? `, until ${day(m.licenceUntil)}` : ''}` : <b>No licence written down</b>}</span>}{!m.active && <Pill area="setup">Not in use</Pill>}</span><Button quiet className={small} aria-label={`Change ${m.name}`} onClick={() => setMachine(m.id)}>Change</Button></div>}</li>)}</ul> : machine === null && <p>No machine yet.</p>}
                    </Card>
                    <Card title="What you make with them" action={exam === null ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setExam('new')}>Add a picture</Button> : undefined}>
                        {exam === 'new' && <div className="mb-3"><ExamForm onDone={() => setExam(null)} /></div>}
                        {p.exams.length > 10 && <div className="mb-3"><Field label="Find" htmlFor="find-x"><input id="find-x" type="search" value={find} onChange={(e) => setFind(e.target.value)} /></Field></div>}
                        {p.exams.length ? <ul className="grid gap-2.5">{exams.map((x) => <li key={x.id} className="rounded-2xl border-[1.5px] border-line p-3.5">{exam === x.id ? <ExamForm x={x} onDone={() => setExam(null)} /> : <div className="flex flex-wrap items-center justify-between gap-3"><span className="min-w-0"><b className="block font-head text-lg break-words">{x.name}</b><span className="text-mute">{imageKinds[x.kind].title}, {x.minutes} minutes{x.asks.length > 0 && `, ${x.asks.length} own ${x.asks.length === 1 ? 'question' : 'questions'}`}</span>{x.prepare && <span className="block break-words">{x.prepare}</span>}{!x.active && <Pill area="setup">Not ordered any more</Pill>}</span><Button quiet className={small} aria-label={`Change ${x.name}`} onClick={() => setExam(x.id)}>Change</Button></div>}</li>)}</ul> : exam === null && <p>Nothing yet.</p>}
                    </Card>
                </div>
                <Card area="support" title="Questions before a picture" note={p.accepted ? `Read by ${p.accepted.by}, ${p.accepted.registration}, on ${day(p.accepted.on)}` : 'Nobody of your centre has read them yet. Until then nobody goes in'}>
                    {['womb', 'radiation', 'magnet'].map((w) => <div key={w} className="mb-4"><h3 className="mb-2 text-lg">{words[w]}</h3><ul className="grid gap-2.5">{p.questions.filter((q) => q.when === w).map((q) => <li key={q.key}><b>{q.ask}</b> {q.stops && <Pill area="store">Yes stops</Pill>}<span className="block text-mute">{q.todo}</span></li>)}</ul></div>)}
                    {p.exams.some((x) => x.active && x.asks.length > 0) && <div className="mb-4"><h3 className="mb-2 text-lg">Your own</h3><ul className="grid gap-2">{p.exams.filter((x) => x.active).flatMap((x) => x.asks.map((a) => <li key={`${x.id}${a}`}><b>{a}</b><span className="block text-mute">{x.name}</span></li>))}</ul></div>}
                    <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Contrast is not in here.</b> Write your own questions for it, together with your radiologist.</p>
                    <h3 className="mt-4 mb-1.5 text-lg">Where they come from</h3><ul className="grid gap-1.5">{imageSources.map((s) => <li key={s.address}><a href={s.address} target="_blank" rel="noreferrer" className="flex min-h-11 items-center underline">{s.name}</a><span className="block text-mute">{s.for}</span></li>)}</ul>
                    {!p.accepted && (p.mayAccept ? <Accept key={p.mark} mark={p.mark} /> : <p className="mt-4"><b>Ask your radiographer or radiologist</b> to open this page.</p>)}
                </Card>
            </div>
        </CentreShell>
    );
}
