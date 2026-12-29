import { router, useForm } from '@inertiajs/react';
import { Ambulance } from 'lucide-react';
import { Door } from '@/kit/Door';
import { Chips } from '@/kit/special';
import { Button, Field } from '@/kit/ui';

/** One service can work for many centres. So we ask first if it is here already. */
export default function Join({ door, services }: { door: string; services: { id: string; name: string }[] }) {
    const form = useForm({ service: services[0]?.id ?? '', name: '', phone: '' });
    return (
        <Door icon={Ambulance} title="Your ambulance service" text="A medical centre wants to ask you for trips. You say yes or no to each one.">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((d) => (d.service ? { service: d.service } : { name: d.name, phone: d.phone }) as never); form.post(`/start/ambulance-invitations/${door}`); }}>
                {services.length > 0 && <Chips label="For which service?" options={[...services.map((s) => [s.id, s.name] as [string, string]), ['', 'A new one']]} value={form.data.service} onPick={(v) => { form.setData('service', v); form.clearErrors(); }} />}
                {form.data.service === '' && <><Field label="Name of your service" htmlFor="j-name" error={form.errors.name}><input id="j-name" maxLength={120} autoComplete="organization" value={form.data.name} onChange={(e) => { form.setData('name', e.target.value); form.clearErrors('name'); }} /></Field>
                    <Field label="Phone of the control room" unit="centres call it" htmlFor="j-phone" error={form.errors.phone}><input id="j-phone" type="tel" maxLength={30} value={form.data.phone} onChange={(e) => { form.setData('phone', e.target.value); form.clearErrors('phone'); }} /></Field></>}
                <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>This is not an emergency line.</b> Centres call the emergency number when somebody is in danger.</p>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => router.visit('/start')}>Back</Button><Button type="submit" className="min-h-14 max-sm:flex-1" disabled={form.processing}>Come in</Button></div>
            </form>
        </Door>
    );
}
