import { newKey } from '@bwm/domain/bill';
import type { Urgency } from '@bwm/domain/queue';
import { router, useForm } from '@inertiajs/react';
import { ListPlus } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Button, Card } from '@/kit/ui';
import { UrgentChoice } from '@/kit/Urgent';

const chip = (on: boolean) => `inline-flex min-h-12 items-center rounded-full border-2 px-4 text-left font-semibold ${on ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`;

export default function WalkIn({ patient, people, services, count, ...frame }: CentreFrame & { patient: { id: string; name: string; number: number; unchecked: boolean }; people: { id: string; name: string }[]; services: { id: string; name: string; minutes: number }[]; count: number }) {
    const form = useForm<{ key: string; service: string; person: string; urgency: Urgency; because: string }>({ key: newKey(), service: services.find((s) => s.name === 'Doctor visit')?.id ?? services[0]?.id ?? '', person: '', urgency: 'normal', because: '' });
    const { data, errors } = form;
    return (
        <CentreShell at="queue" title="Is here now" frame={frame}>
            <form noValidate className="grid max-w-4xl gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/patients/${patient.id}/walk-in`); }}>
                <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{patient.name}</h2><p className="mt-1 text-lg">File {patient.number}. No appointment. {count === 0 ? 'Nobody is waiting.' : `${count} ${count === 1 ? 'person waits' : 'people wait'} now.`}</p></section>
                {patient.unchecked && <p className="rounded-2xl bg-[#fff1cf] p-4 text-lg"><b>Check who this is.</b> Look at the ID, in the file of the patient.</p>}
                <Card className="lg:p-7">
                    <div className="grid gap-5">
                        <UrgentChoice urgency={data.urgency} because={data.because} error={errors.because} onChange={(c) => form.setData((d) => ({ ...d, ...c }))} />
                        <fieldset><legend className="mb-2 font-semibold">What for?</legend><div className="flex flex-wrap gap-2">{services.map((s) => <button key={s.id} type="button" aria-pressed={data.service === s.id} onClick={() => form.setData('service', s.id)} className={chip(data.service === s.id)}>{s.name}</button>)}</div>{errors.service && <p role="alert" className="mt-1.5 font-semibold text-bad">{errors.service}</p>}</fieldset>
                        <fieldset><legend className="mb-2 font-semibold">With whom?</legend><div className="flex flex-wrap gap-2"><button type="button" aria-pressed={data.person === ''} onClick={() => form.setData('person', '')} className={chip(data.person === '')}>Who is free first</button>{people.map((p) => <button key={p.id} type="button" aria-pressed={data.person === p.id} onClick={() => form.setData('person', p.id)} className={chip(data.person === p.id)}>{p.name}</button>)}</div></fieldset>
                    </div>
                </Card>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => router.visit(`/centre/patients/${patient.id}`)}>Back</Button><Button type="submit" icon={ListPlus} className="min-h-14 flex-1 sm:flex-none" disabled={form.processing}>Give a number</Button></div>
            </form>
        </CentreShell>
    );
}
