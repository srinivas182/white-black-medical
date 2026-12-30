import type { CareSheet, CareSheetsPage } from '@bwm/domain/close-care';
import { router, useForm } from '@inertiajs/react';
import { Pencil, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { Tick } from '@/kit/calls';
import { day } from '@/kit/money';
import { small, wrong } from '@/kit/special';
import { Button, Card, Pill } from '@/kit/ui';

/** One sheet of the hospital: read, signed by somebody else, changed or taken away. */
export function SheetCard<B>({ p, s, children, onChange }: { p: CareSheetsPage<B>; s: CareSheet<B>; children: ReactNode; onChange: () => void }) {
    const form = useForm({ read: false as boolean });
    return (
        <Card area={s.signed ? 'money' : 'day'} title={s.name} note={`Written by ${s.by}, ${day(s.at.slice(0, 10))}.${s.signed ? ` Signed by ${s.signed.by}, ${day(s.signed.at.slice(0, 10))}` : ' Nobody can use it yet'}`} action={<Pill area={s.signed ? 'money' : 'day'}>{s.signed ? 'Counts now' : s.replaces ? 'New version, not signed' : 'Not signed'}</Pill>}>
            {children}
            {!s.signed && p.can.sign && (s.byId === p.me ? <p className="mt-3 rounded-2xl bg-[#e8ecff] p-3.5">You wrote it. Another doctor has to read and sign it.</p> : <form noValidate className="mt-3 grid gap-2.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/beds/care-sheets/${s.id}/sign`, { preserveScroll: true }); }}><Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors(); }}>I have read every line, and I agree</Tick>{wrong(form.errors.read)}<Button type="submit" disabled={form.processing}>Sign it</Button></form>)}
            {p.can.write && <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet icon={Pencil} className={small} aria-label={`Change it: ${s.name}`} onClick={onChange}>Change it</Button><Button quiet icon={X} className={small} aria-label={`Take away: ${s.name}`} onClick={() => router.post(`/centre/beds/care-sheets/${s.id}/off`, {}, { preserveScroll: true })}>Take away</Button></div>}
        </Card>
    );
}
