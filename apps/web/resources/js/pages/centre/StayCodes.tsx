import type { StayCodesPage } from '@bwm/domain/stay-claims';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

function One({ i }: { i: StayCodesPage['items'][number] }) {
    const form = useForm({ code: i.code });
    const same = form.data.code.trim().toUpperCase() === i.code;
    return (
        <li className="border-b border-line pb-3 last:border-0"><form noValidate className="flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); form.put(`/centre/stay-claims/codes/${i.id}`, { preserveScroll: true }); }}>
            <div className="min-w-52 flex-1"><Field label={i.name} unit={i.unit === 'once' ? 'each' : `by the ${i.unit}`} htmlFor={`c-${i.id}`} error={form.errors.code}><input id={`c-${i.id}`} maxLength={20} autoComplete="off" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors(); }} /></Field></div>
            <Button type="submit" quiet={same} icon={same && i.code !== '' ? Check : undefined} className={small} aria-label={`Save: ${i.name}`} disabled={form.processing || same}>{same && i.code !== '' ? 'Saved' : 'Save'}</Button></form></li>
    );
}

/** The hospital types its codes once. We deliver none. */
export default function StayCodes({ page: p, ...frame }: CentreFrame & { page: StayCodesPage }) {
    const open = p.items.filter((i) => i.code === '').length;
    return (
        <CentreShell at="stayBills" title="Codes for stays" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/stay-claims')}>Claims of stays</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{open === 0 ? 'Everything has a code' : `${open} of ${p.items.length} have no code`}</h2><p className="mt-1 text-lg">Type each code once, from your contract. We deliver no codes, and we do not know if one is right.</p></section>
            <Card area="setup" title="Things on the price list" className="mt-4">{p.items.length === 0 ? <p>Nothing stands on the price list for stays yet.</p> : <ul className="grid gap-3">{p.items.map((i) => <One key={`${i.id}${i.code}`} i={i} />)}</ul>}</Card>
        </CentreShell>
    );
}
