import { allergyText, fromWords } from '@bwm/domain/hospital-day';
import { asksDoctor, momentWords, waits, type MedicineSheet } from '@bwm/domain/stay-medicines';
import { router } from '@inertiajs/react';
import { ArrowLeft, CircleHelp, Eye, Pill as PillIcon, Plus, Printer, Scale, Syringe } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Compare, ForPatient } from '@/kit/compare';
import { MedicineCard, OrderForm } from '@/kit/medicines';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** Medicines of one patient: signed, looked at, compared, and in words for the patient. */
export default function StayMedicines({ sheet: s, ...frame }: CentreFrame & { sheet: MedicineSheet }) {
    const [writes, setWrites] = useState<'' | 'new' | string>('');
    const open = s.medicines.filter((m) => waits(m.state)).length;
    const asks = s.medicines.filter((m) => asksDoctor(m.state)).length;
    // Same word in the allergies first, then what waits.
    const list = [...s.medicines].sort((a, b) => Number(b.same.length > 0) - Number(a.same.length > 0) || Number(asksDoctor(b.state)) - Number(asksDoctor(a.state)) || Number(waits(b.state)) - Number(waits(a.state)));
    const gives = !!frame.can.medicineRound && frame.new.includes('medicine-round');
    const start = (what: string) => { setWrites(what); window.scrollTo(0, 0); };
    return (
        <CentreShell at="beds" title="Medicines" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/medicines')}>All patients</Button>{frame.can.round && <Button quiet onClick={() => router.visit(`/centre/stays/${s.id}/round`)}>Round</Button>}{gives && <Button quiet icon={Syringe} onClick={() => router.visit(`/centre/stays/${s.id}/give`)}>What was given</Button>}<Button quiet icon={Printer} onClick={() => router.visit(`/centre/stays/${s.id}/medicines/paper`)}>Print the medicine list</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{s.patient.name}</h2><p className="mt-1">Born {day(s.patient.birthDate)}, {s.patient.age} years old, file {s.patient.number}</p><p className="mt-1 font-head text-xl font-bold">{s.place ?? (s.open ? 'No bed' : 'This stay is over')}</p>
                <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5 break-words"><b>Allergies:</b> {allergyText(s.allergies)}{s.allergies.length === 0 ? '. Ask the patient.' : ` (${[...new Set(s.allergies.map((a) => fromWords[a.from]))].join(', ')})`}</p>
                {s.risk && s.risk.why.length > 0 && <p className="mt-3 flex flex-wrap gap-1.5">{s.risk.why.map((w) => <Pill key={w.words} area="setup">{w.words}</Pill>)}</p>}</section>
            {writes !== '' && s.sign ? <div className="mt-4"><OrderForm key={writes} s={s} old={s.medicines.find((m) => m.id === writes)} onBack={() => setWrites('')} onDone={() => { setWrites(''); router.reload(); window.scrollTo(0, 0); }} /></div> : <>
                <Tiles tiles={[{ area: 'centres', icon: PillIcon, value: String(s.medicines.length), label: 'Medicines now' }, { area: 'day', icon: Eye, value: String(open), label: 'Not looked at' }, { area: 'control', icon: CircleHelp, value: String(asks), label: 'Wait for a doctor' }, { area: 'support', icon: Scale, value: s.needs ? String(s.rows.filter((r) => !r.answer).length) : 'Done', label: s.needs ? 'Lines to compare' : 'Lists compared', note: s.needs ? momentWords[s.needs].title.replace('Compare: ', '') : undefined }]} />
                <div className="mt-4 grid items-start gap-4 xl:grid-cols-2">
                    <Card area="centres" title="Medicines now" note={gives ? 'What was given stands in the medicine round' : 'Giving them is not written here. Use the medicine paper of your hospital'} action={s.can.order && s.open ? <Button icon={Plus} className="!min-h-11 !px-3.5 !text-base whitespace-nowrap" onClick={() => start('new')}>New medicine</Button> : undefined}>
                        {list.length === 0 ? <p>No medicine stands here{s.open ? ' yet' : ''}.</p> : <ul className="grid gap-3">{list.map((m) => <MedicineCard key={`${m.id}${m.state}`} m={m} s={s} onChange={() => start(m.id)} />)}</ul>}
                        {s.before.length > 0 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Stopped, changed or ended ({s.before.length})</summary><ul className="mt-2 grid gap-3">{s.before.map((m) => <MedicineCard key={m.id} m={{ ...m, end: m.end ?? { by: 'By itself', at: `${m.until} 24:00`, words: 'The last day is over' } }} s={s} />)}</ul></details>}
                    </Card>
                    <div className="grid gap-4"><Compare s={s} /><ForPatient s={s} /></div>
                </div></>}
        </CentreShell>
    );
}
