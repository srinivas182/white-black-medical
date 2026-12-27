import { monthsOn, type MachineFile } from '@bwm/domain/machines';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { Tick } from '@/kit/machines';
import type { CentreFrame } from '@/kit/page';
import { todayHere } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

type Words = 'name' | 'serial' | 'place' | 'got' | 'warranty' | 'service_months' | 'service' | 'check_months' | 'check' | 'vendor' | 'helper';

export default function MachineForm({ machine: m, helpers, ...frame }: CentreFrame & { machine: MachineFile | null; helpers: { id: string; name: string }[] }) {
    const form = useForm({ name: m?.name ?? '', serial: m?.serial ?? '', place: m?.place ?? '', radiation: m?.radiation ?? false, data: m?.data ?? false, vendor: m?.vendor?.helps ? m.vendor.id : '', helper: m?.helper ?? '', got: m?.got ?? '', warranty: m?.warranty ?? '', service_months: String(m?.serviceMonths ?? 12), service: m?.service ?? '', check_months: String(m?.checkMonths ?? 0), check: m?.check ?? '' });
    const back = m ? `/centre/machines/${m.id}` : '/centre/machines';
    const text = (key: Words) => ({ id: key, value: form.data[key], onChange: (e: { target: { value: string } }) => { form.setData(key, e.target.value); form.clearErrors(key); } });
    const today = todayHere();
    /** A first day, so nobody has to count months. It can be changed. */
    const every = (key: 'service' | 'check', months: string) => { const n = Number(months.replace(/\D/g, '')); form.setData((d) => ({ ...d, [`${key}_months`]: months.replace(/\D/g, '').slice(0, 3), [key]: n === 0 ? '' : d[key] || monthsOn(today, n) })); };
    return (
        <CentreShell at="machines" title={m ? 'Change the machine' : 'Add a machine'} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(back)}>{m ? m.name : 'Machines'}</Button></div>
            <form noValidate className="grid max-w-5xl gap-4" onSubmit={(e) => { e.preventDefault(); if (m) form.put(back); else form.post('/centre/machines'); }}>
                <Card title="What is it?" note="The number stands on a plate, mostly at the back">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Name" htmlFor="name" error={form.errors.name}><input {...text('name')} autoComplete="off" maxLength={160} placeholder="For example: Steriliser 18 litres" /></Field>
                        <Field label="Serial number" htmlFor="serial" error={form.errors.serial}><input {...text('serial')} autoComplete="off" maxLength={60} /></Field>
                        <Field label="Room" htmlFor="place" error={form.errors.place}><input {...text('place')} autoComplete="off" maxLength={60} /></Field>
                        <Field label="Here since" unit="if you know it" htmlFor="got" error={form.errors.got}><input {...text('got')} type="date" /></Field>
                    </div>
                    <div className="mt-3 grid gap-1"><Tick on={form.data.radiation} onTurn={(on) => form.setData('radiation', on)}>It makes X-rays</Tick><Tick on={form.data.data} onTurn={(on) => form.setData('data', on)}>Names or pictures of patients are inside</Tick></div>
                </Card>
                <Card area="day" title="When does somebody have to come?" note="It stands in the manual. 0 months means never">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Service each" unit="months" htmlFor="service_months" error={form.errors.service_months}><input {...text('service_months')} inputMode="numeric" onChange={(e) => every('service', e.target.value)} /></Field>
                        <Field label="Next service" htmlFor="service" error={form.errors.service}><input {...text('service')} type="date" disabled={Number(form.data.service_months) === 0} /></Field>
                        <Field label="Test if it measures right, each" unit="months" htmlFor="check_months" error={form.errors.check_months}><input {...text('check_months')} inputMode="numeric" onChange={(e) => every('check', e.target.value)} /></Field>
                        <Field label="Next test" htmlFor="check" error={form.errors.check}><input {...text('check')} type="date" disabled={Number(form.data.check_months) === 0} /></Field>
                    </div>
                </Card>
                <Card area="support" title="Who helps?">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Vendor in the store" unit="you ask with one tap" htmlFor="vendor" error={form.errors.vendor}><select {...text('vendor')}><option value="">Nobody</option>{helpers.map((h) => <option key={h.id} value={h.id}>{h.name}</option>)}</select></Field>
                        <Field label="Somebody else" unit="name and phone" htmlFor="helper" error={form.errors.helper}><input {...text('helper')} autoComplete="off" maxLength={160} /></Field>
                        <Field label="Warranty until" unit="if you know it" htmlFor="warranty" error={form.errors.warranty}><input {...text('warranty')} type="date" /></Field>
                    </div>
                </Card>
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} className="min-h-14" disabled={form.processing}>{m ? 'Save' : 'Put it on the list'}</Button><Button quiet className="min-h-14" onClick={() => router.visit(back)}>Back</Button></div>
            </form>
        </CentreShell>
    );
}
