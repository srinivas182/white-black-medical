import { router, useForm } from '@inertiajs/react';
import { Check, Lock } from 'lucide-react';
import type { ChangeEvent } from 'react';
import { Button, Card, Choice, Field } from '@/kit/ui';
import { paces, type Pace } from '@/kit/updates';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

interface CompanyData { name: string; company: string; company_number: string; vat_number: string; town: string; phone: string; about: string; return_days: number; fixed: boolean }

export default function Company({ company, pace, ...frame }: VendorFrame & { company: CompanyData; pace: Pace }) {
    const { fixed, ...start } = company;
    const form = useForm({ ...start, return_days: String(start.return_days) });
    const e = form.errors;
    const text = (key: keyof typeof form.data, locked = false) => ({ id: key, autoComplete: 'off', value: form.data[key], readOnly: locked || !frame.me.admin, onChange: (ev: ChangeEvent<HTMLInputElement | HTMLTextAreaElement>) => { form.setData(key, ev.target.value); form.clearErrors(key); } });
    return (
        <VendorShell at="company" title="Company" frame={frame}>
            {frame.shop.stage === 'refused' && <p className="mb-4 rounded-3xl bg-[#fff1cf] p-4"><b className="block font-head text-lg">Correct this and save. We look at it again.</b>{frame.shop.reason}</p>}
            <form noValidate className="grid max-w-4xl gap-4" onSubmit={(ev) => { ev.preventDefault(); form.put('/vendor/company'); }}>
                <Card title="Who you are" note={fixed ? 'We checked these. Call us to change them.' : undefined} action={fixed ? <Lock size={22} aria-hidden /> : undefined}>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Name of your shop" htmlFor="name" error={e.name}><input {...text('name', fixed)} /></Field><Field label="Company, as registered" htmlFor="company" error={e.company}><input {...text('company', fixed)} /></Field>
                        <Field label="Company number" htmlFor="company_number" error={e.company_number}><input {...text('company_number', fixed)} /></Field><Field label="VAT number" unit="if you have one" htmlFor="vat_number" error={e.vat_number}><input {...text('vat_number', fixed)} /></Field>
                    </div>
                </Card>
                <Card title="What centres read">
                    <div className="grid gap-4">
                        <div className="grid gap-4 sm:grid-cols-2"><Field label="Town" htmlFor="town" error={e.town}><input {...text('town')} /></Field><Field label="Phone of the business" htmlFor="phone" error={e.phone}><input {...text('phone')} type="tel" /></Field></div>
                        <Field label="About you" htmlFor="about" error={e.about}><textarea {...text('about')} rows={4} maxLength={600} placeholder="Where you deliver, and what you are good at" /></Field>
                        <div className="max-w-sm"><Field label="Unopened goods can come back within" unit="days, 0 is never" htmlFor="return_days" error={e.return_days}><input {...text('return_days')} inputMode="numeric" /></Field></div>
                        <p className="rounded-2xl bg-k-tint p-3.5">Broken, wrong or late goods always come back, and you pay the way.</p>
                    </div>
                </Card>
                {frame.me.admin && <Button type="submit" icon={Check} className="min-h-14 justify-self-start max-sm:w-full" disabled={form.processing}>{frame.shop.stage === 'refused' ? 'Save and ask again' : 'Save'}</Button>}
            </form>
            {frame.me.admin && <Card title="New functions" note="We give them to a few vendors first. When do you want them?" className="mt-4 max-w-4xl"><div role="group" aria-label="When do you get new functions?" className="grid gap-2.5 lg:grid-cols-3">{paces.map(([key, title, note]) => <Choice key={key} on={pace === key} title={title} note={note} onPick={() => pace !== key && router.put('/vendor/pace', { pace: key }, { preserveScroll: true })} />)}</div></Card>}
        </VendorShell>
    );
}
