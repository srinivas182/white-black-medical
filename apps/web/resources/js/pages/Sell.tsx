import { useForm } from '@inertiajs/react';
import { Send, Store } from 'lucide-react';
import { Door } from '@/kit/Door';
import { Button, Field } from '@/kit/ui';

export default function Sell({ phone }: { phone: string }) {
    const form = useForm({ name: '', company: '', company_number: '', vat_number: '', town: '', phone, person: '' });
    type Key = keyof typeof form.data;
    const text = (key: Key) => ({ id: key, value: form.data[key], onChange: (e: { target: { value: string } }) => { form.setData(key, e.target.value); form.clearErrors(key); } });
    const e = form.errors;
    return (
        <Door icon={Store} title="Sell to medical centres" text="Tell us who you are. Then add licences and products while we check your company.">
            <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post('/sell'); }}>
                <Field label="Name of your shop" unit="centres see it" htmlFor="name" error={e.name}><input {...text('name')} autoComplete="organization" /></Field>
                <Field label="Name of the company, as registered" htmlFor="company" error={e.company}><input {...text('company')} autoComplete="off" /></Field>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Company number" htmlFor="company_number" error={e.company_number}><input {...text('company_number')} autoComplete="off" placeholder="2019/123456/07" /></Field>
                    <Field label="VAT number" unit="if you have one" htmlFor="vat_number" error={e.vat_number}><input {...text('vat_number')} inputMode="numeric" autoComplete="off" placeholder="10 numbers" /></Field>
                    <Field label="Town" htmlFor="town" error={e.town}><input {...text('town')} autoComplete="address-level2" /></Field>
                    <Field label="Phone of the business" htmlFor="phone" error={e.phone}><input {...text('phone')} type="tel" inputMode="tel" autoComplete="tel" /></Field>
                </div>
                <Field label="Your name" htmlFor="person" error={e.person}><input {...text('person')} autoComplete="name" /></Field>
                <Button type="submit" icon={Send} className="min-h-14" disabled={form.processing}>Send and start my shop</Button>
                <p className="text-mute">Centres pay you directly. We take no part of what you sell. You pay only for your package, and we agree on that before your shop opens.</p>
            </form>
        </Door>
    );
}
