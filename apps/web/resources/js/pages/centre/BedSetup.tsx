import { bedWords, shiftWords, type WardSetupPage } from '@bwm/domain/wards';
import type { Mark } from '@bwm/domain/bed-board';
import { router, useForm } from '@inertiajs/react';
import { Clock, Plus, Printer } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Ward = WardSetupPage['wards'][number];

function WardForm({ w, onDone }: { w?: Ward; onDone: () => void }) {
    const form = useForm({ name: w?.name ?? '', kind: w?.kind ?? '', active: w?.active ?? true });
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/beds/wards${w ? `/${w.id}` : ''}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Name of the ward" htmlFor="ward-name" error={form.errors.name}><input id="ward-name" maxLength={60} autoComplete="off" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
            <Field label="What kind?" unit="in your own words" htmlFor="ward-kind" error={form.errors.kind}><input id="ward-kind" maxLength={60} autoComplete="off" value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)} /></Field>
            {w && <label className="flex min-h-11 cursor-pointer items-center gap-3 font-semibold sm:col-span-2"><input type="checkbox" className="size-6" checked={form.data.active} onChange={(e) => form.setData('active', e.target.checked)} />This ward is open</label>}
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the ward</Button></div>
        </form>
    );
}

function AddBeds({ w }: { w: Ward }) {
    const form = useForm({ beds: '' });
    return (
        <form noValidate className="mt-3 flex flex-wrap items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/beds/wards/${w.id}/beds`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.reset(); } }); }}>
            <div className="min-w-40 flex-1"><Field label="Add beds" unit="1-12, or A, B, C" htmlFor={`beds-${w.id}`} error={form.errors.beds}><input id={`beds-${w.id}`} maxLength={600} autoComplete="off" value={form.data.beds} onChange={(e) => { form.setData('beds', e.target.value); form.clearErrors(); }} /></Field></div>
            <Button type="submit" quiet icon={Plus} aria-label={`Add beds to ${w.name}`} disabled={form.processing}>Add</Button>
        </form>
    );
}

function Need({ w, shift, name, many }: { w: Ward; shift: string; name: string; many: number | undefined }) {
    const form = useForm({ ward: w.id, shift, many: many === undefined ? '' : String(many) });
    return (
        <form noValidate className="flex flex-wrap items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/needs', { preserveScroll: true }); }}>
            <div className="w-32"><Field label={name} htmlFor={`need-${w.id}-${shift}`} error={form.errors.many}><input id={`need-${w.id}-${shift}`} inputMode="numeric" maxLength={2} aria-label={`People on ${name}, ${w.name}`} value={form.data.many} onChange={(e) => { form.setData('many', e.target.value); form.clearErrors(); }} /></Field></div>
            {form.isDirty && <Button type="submit" className={small} aria-label={`Save: ${name}, ${w.name}`} disabled={form.processing}>Save</Button>}
        </form>
    );
}

function AddShift({ onDone }: { onDone: () => void }) {
    const form = useForm({ name: '', starts: '', ends: '' });
    const line = (k: 'name' | 'starts' | 'ends', label: string, type = 'time') => <Field label={label} htmlFor={`shift-${k}`} error={form.errors[k]}><input id={`shift-${k}`} type={type} maxLength={40} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-3" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/shifts', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {line('name', 'Name of the shift', 'text')}{line('starts', 'Begins')}{line('ends', 'Ends')}
            <div className="flex flex-wrap gap-2.5 sm:col-span-3"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save the shift</Button></div>
        </form>
    );
}

function One({ w, shifts }: { w: Ward; shifts: WardSetupPage['shifts'] }) {
    const [change, setChange] = useState(false);
    const [out, setOut] = useState('');
    const bed = w.beds.find((b) => b.id === out);
    return (
        <Card title={w.name} note={[w.active ? null : 'Closed', w.kind, `${w.beds.length} ${w.beds.length === 1 ? 'bed' : 'beds'}`].filter(Boolean).join(', ')}>
            {change ? <WardForm w={w} onDone={() => setChange(false)} /> : <Button quiet className={small} aria-label={`Change ${w.name}`} onClick={() => setChange(true)}>Change</Button>}
            {w.beds.length > 0 && <><p className="mt-4 mb-1.5 font-semibold">Beds</p><ul className="flex flex-wrap gap-2">{w.beds.map((b) => <li key={b.id}><button type="button" aria-pressed={out === b.id} aria-label={`Bed ${b.name}, ${bedWords(b.state).toLowerCase()}`} className={`min-h-11 min-w-11 rounded-xl border-2 px-3 font-bold ${out === b.id ? 'border-k bg-k text-white' : 'border-line'}`} onClick={() => setOut(out === b.id ? '' : b.id)}>{b.name}</button></li>)}</ul></>}
            {bed && <div className="mt-3 rounded-2xl bg-k-tint p-3.5"><p>Take bed {bed.name} off the board for good? For a day or two, close it on the board instead.</p><div className="mt-2 flex flex-wrap gap-2.5"><Button quiet onClick={() => setOut('')}>Back</Button><Button onClick={() => router.post(`/centre/beds/${bed.id}/out`, {}, { preserveScroll: true, onSuccess: () => setOut('') })}>Take bed {bed.name} away</Button></div></div>}
            {w.active && <AddBeds w={w} />}
            {w.active && shifts.length > 0 && <div className="mt-4"><p className="font-semibold">So many people have to work here</p><p className="mb-2 text-mute">Your own number. Empty: the plan says nothing.</p><div className="flex flex-wrap gap-4">{shifts.map((s) => <Need key={`${s.id}-${w.needs[s.id] ?? ''}`} w={w} shift={s.id} name={s.name} many={w.needs[s.id]} />)}</div></div>}
        </Card>
    );
}

/** Own words for what a bed or its room has, and which beds have it. */
function Marks({ p, marks }: { p: WardSetupPage; marks: Mark[] }) {
    const add = useForm({ name: '' });
    const [at, setAt] = useState('');
    const mark = marks.find((m) => m.id === at);
    return (
        <Card title="What a bed has" note="Your own words, for example Oxygen or Single room" className="mt-4">
            {marks.length > 0 && <Chips label="Choose a word" options={marks.map((m) => [m.id, m.name] as [string, string])} value={at} onPick={(v) => setAt(at === v ? '' : v)} />}
            {mark && <Which key={mark.id} p={p} mark={mark} onDone={() => setAt('')} />}
            <form noValidate className="mt-3 grid gap-2.5 sm:grid-cols-[1fr_auto] sm:items-end lg:max-w-xl" onSubmit={(e) => { e.preventDefault(); add.post('/centre/beds/marks', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) add.reset(); } }); }}><Field label="A new word" htmlFor="mark-name" error={add.errors.name}><input id="mark-name" maxLength={40} autoComplete="off" value={add.data.name} onChange={(e) => { add.setData('name', e.target.value); add.clearErrors(); }} /></Field><Button quiet type="submit" icon={Plus} disabled={add.processing}>Add it</Button></form>
        </Card>
    );
}

function Which({ p, mark, onDone }: { p: WardSetupPage; mark: Mark; onDone: () => void }) {
    const [on, setOn] = useState(() => p.wards.flatMap((w) => w.beds.filter((b) => b.marks.includes(mark.id)).map((b) => b.id)));
    const flip = (id: string) => setOn((x) => (x.includes(id) ? x.filter((y) => y !== id) : [...x, id]));
    return (
        <div className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4"><p className="font-semibold">Tap every bed that has it: {mark.name}</p>
            {p.wards.filter((w) => w.active && w.beds.length > 0).map((w) => <div key={w.id} role="group" aria-label={`${w.name}: ${mark.name}`}><p className="mb-1.5">{w.name}</p><div className="flex flex-wrap gap-2">{w.beds.map((b) => <button key={b.id} type="button" role="checkbox" aria-checked={on.includes(b.id)} aria-label={`${w.name}, bed ${b.name}`} onClick={() => flip(b.id)} className={`min-h-11 min-w-11 rounded-xl border-2 px-3 font-bold ${on.includes(b.id) ? 'border-k bg-k text-white' : 'border-line bg-white'}`}>{b.name}</button>)}</div></div>)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button onClick={() => router.post(`/centre/beds/marks/${mark.id}`, { beds: on }, { preserveScroll: true, onSuccess: onDone })}>Save these beds</Button><Button quiet onClick={() => router.post(`/centre/beds/marks/${mark.id}/off`, {}, { preserveScroll: true, onSuccess: onDone })}>Take the word off the list</Button></div>
        </div>
    );
}

function Aim({ aim }: { aim: number | null }) {
    const form = useForm({ minutes: aim === null ? '' : String(aim) });
    return <Card title="Cleaning" note="In how many minutes should an empty bed be clean? Your own number" className="mt-4"><form noValidate className="flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ minutes: d.minutes || null })); form.post('/centre/beds/aim', { preserveScroll: true }); }}><Field label="Minutes" unit="empty: no aim" htmlFor="clean-aim" error={form.errors.minutes}><input id="clean-aim" inputMode="numeric" autoComplete="off" value={form.data.minutes} onChange={(e) => { form.setData('minutes', e.target.value); form.clearErrors(); }} /></Field><Button quiet type="submit" disabled={form.processing}>Save the number</Button></form></Card>;
}

/** The hospital writes down its wards, beds and shifts. None of it comes from us. */
export default function BedSetup({ page: p, ...frame }: CentreFrame & { page: WardSetupPage }) {
    const [ward, setWard] = useState(p.wards.length === 0);
    const [shift, setShift] = useState(false);
    return (
        <CentreShell at="beds" title="Wards and shifts" frame={frame}>
            <BedTabs at="setup" can={p.can} access={!!p.can.check && frame.new.includes('ward-access')} />
            {frame.new.includes('admissions') && <Button quiet icon={Printer} className="mb-4" onClick={() => router.visit('/centre/beds/bands/setup')}>Size of the bands</Button>}
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{p.wards.length === 0 ? 'Begin with your first ward' : `${p.wards.length} ${p.wards.length === 1 ? 'ward' : 'wards'}`}</h2><p className="mt-1 text-lg">Your own names, your own numbers. Nothing here comes from us.</p></div>{!ward && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setWard(true)}>Add a ward</Button>}</section>
            {ward && <div className="mt-4"><WardForm onDone={() => setWard(false)} /></div>}
            <Card title="Shifts" note="The same for all wards" className="mt-4">
                {p.shifts.length === 0 ? <p>No shifts yet.</p> : <ul className="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-3">{p.shifts.map((s) => <li key={s.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><Clock size={22} aria-hidden /><span className="min-w-24 flex-1"><b className="font-head text-lg">{s.name}</b><span className="block text-mute">{shiftWords(s)}</span></span><Button quiet className={small} aria-label={`Close the shift ${s.name}`} onClick={() => router.post(`/centre/beds/shifts/${s.id}/off`, {}, { preserveScroll: true })}>Close</Button></li>)}</ul>}
                <div className="mt-3">{shift ? <AddShift onDone={() => setShift(false)} /> : <Button quiet icon={Plus} onClick={() => setShift(true)}>Add a shift</Button>}</div>
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">{p.wards.map((w) => <One key={w.id} w={w} shifts={p.shifts} />)}</div>
            {p.marks && p.wards.length > 0 && <div className="grid items-start gap-x-4 lg:grid-cols-2"><Marks p={p} marks={p.marks} /><Aim aim={p.aim} /></div>}
            <p className="mt-4 flex flex-wrap items-center gap-2 text-mute"><Pill area="control">For the invoice</Pill>The number of beds of your package is still written by HQ, not taken from here.</p>
        </CentreShell>
    );
}
