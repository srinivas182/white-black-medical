import type { ComingNewPage } from '@bwm/domain/stay-ahead';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Search } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

function Plan({ p, who }: { p: ComingNewPage; who: NonNullable<ComingNewPage['patient']> }) {
    const [key] = useState(() => crypto.randomUUID());
    const form = useForm({ patient: who.id, day: '', time: '', nights: '', ward: '', doctor: '', why: '', key });
    return (
        <form noValidate className="mt-4 grid items-start gap-4 lg:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, time: d.time || null, nights: d.nights || null, ward: d.ward || null, doctor: d.doctor || null })); form.post('/centre/beds/coming'); }}>
            <Card title="When?">
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Day" htmlFor="come-day" error={form.errors.day}><input id="come-day" type="date" min={p.today} value={form.data.day} onChange={(e) => { form.setData('day', e.target.value); form.clearErrors('day'); }} /></Field>
                    <Field label="Be there at" unit="if you know it" htmlFor="come-time" error={form.errors.time}><input id="come-time" type="time" value={form.data.time} onChange={(e) => form.setData('time', e.target.value)} /></Field>
                    <Field label="Nights" unit="empty if nobody can say, 0 for the same day" htmlFor="come-nights" error={form.errors.nights}><input id="come-nights" inputMode="numeric" maxLength={3} autoComplete="off" value={form.data.nights} onChange={(e) => form.setData('nights', e.target.value)} /></Field>
                    <Field label="Who treats?" htmlFor="come-doctor" error={form.errors.doctor}><select id="come-doctor" value={form.data.doctor} onChange={(e) => form.setData('doctor', e.target.value)}><option value="">Not known yet</option>{p.doctors.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}</select></Field>
                </div>
            </Card>
            <Card title="Why, and where?">
                <div className="grid gap-4">
                    <Field label="Why does this person come?" unit="only people who treat can read it" htmlFor="come-why" error={form.errors.why}><textarea id="come-why" rows={3} maxLength={500} value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors('why'); }} /></Field>
                    {p.wards.length > 0 && <Chips label="Ward" options={[['', 'Not known yet'], ...p.wards.map((w) => [w.id, w.name] as [string, string])]} value={form.data.ward} onPick={(v) => form.setData('ward', v)} />}
                    <Button type="submit" className="min-h-14" disabled={form.processing}>Plan this stay</Button>
                    <p className="text-mute">The patient gets a message with a link, without a word about the illness.</p>
                </div>
            </Card>
        </form>
    );
}

/** Find the patient, choose the day. */
export default function ComingNew({ page: p, ...frame }: CentreFrame & { page: ComingNewPage }) {
    const [find, setFind] = useState(p.find);
    const go = (q: Record<string, string>) => router.get('/centre/beds/coming/new', q);
    return (
        <CentreShell at="beds" title="Plan a stay" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/coming')}>Who comes</Button></div>
            {p.patient ? (
                <>
                    <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{p.patient.name}</h2><p className="mt-1 text-lg">Born {day(p.patient.born)}, file {p.patient.number}</p></div><Button quiet onClick={() => go({})}>Somebody else</Button></section>
                    <Plan p={p} who={p.patient} />
                </>
            ) : (
                <Card title="Who comes?" note="The patient needs a file here first">
                    <form noValidate className="flex flex-wrap items-end gap-2.5" onSubmit={(e) => { e.preventDefault(); go({ find }); }}><div className="min-w-52 flex-1"><Field label="Name, phone, ID or file number" htmlFor="come-find"><input id="come-find" maxLength={60} autoComplete="off" value={find} onChange={(e) => setFind(e.target.value)} /></Field></div><Button type="submit" icon={Search}>Find</Button></form>
                    {p.find !== '' && (p.found.length === 0 ? <p className="mt-4">Nobody found. Is it written in another way? Else the desk opens a file first.</p> : <ul className="mt-4 grid gap-2.5 lg:grid-cols-2">{p.found.map((x) => <li key={x.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-40 flex-1 break-words"><b className="font-head text-lg">{x.name}</b><span className="block text-mute">Born {day(x.born)}, file {x.number}</span></span><Button className={small} aria-label={`This one: ${x.name}`} onClick={() => go({ patient: x.id })}>This one</Button></li>)}</ul>)}
                </Card>)}
        </CentreShell>
    );
}
