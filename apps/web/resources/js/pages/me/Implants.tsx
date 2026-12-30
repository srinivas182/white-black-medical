import { implantCount, type MyImplantPage } from '@bwm/domain/theatre-stock';
import { t } from '@bwm/domain/words';
import { router } from '@inertiajs/react';
import { Building2, Clock, Printer, Siren, TriangleAlert } from 'lucide-react';
import { day } from '@/kit/money';
import { MyShell } from '@/kit/MyShell';
import { Button, Card, Pill } from '@/kit/ui';

/** What I carry in my body. To show to a doctor, and to print. */
export default function Implants({ page: { rows } }: { page: MyImplantPage }) {
    return (
        <MyShell at="passport" title={t`What I carry in my body`} under={t`From an operation`}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{rows.length === 0 ? t`Nothing is written here` : implantCount(rows.reduce((n, r) => n + r.amount, 0))}</h2><p className="mt-1.5 text-lg">{rows.length === 0 ? t`When a hospital that works with us puts something into your body, you find it here after the doctor has signed. Older ones are not here: ask the hospital that operated.` : t`Show this page before an operation, before a picture with a magnet, and to every new doctor. Do not decide yourself what is safe with it.`}</p>{rows.length > 0 && <Button quiet icon={Printer} className="mt-4 print:hidden max-sm:w-full" onClick={() => window.print()}>{t`Print it`}</Button>}</section>
            <div className="mt-4 grid gap-4 lg:grid-cols-2">{rows.map((r) => <Card key={r.id} area={r.told ? 'store' : 'support'} title={r.name} note={r.who} action={r.amount > 1 ? <Pill area="support">{t`${r.amount} pieces`}</Pill> : undefined} className="break-inside-avoid">
                {r.told && <p role="alert" className="mb-3 flex items-start gap-2 rounded-2xl border-2 border-bad bg-[#fff5f6] p-3.5"><TriangleAlert size={24} aria-hidden className="mt-0.5 shrink-0 text-bad" /><span><b>{t`The hospital has told you about this one.`}</b> {t`Have you not talked with a doctor yet? Then call the hospital today. Do nothing alone.`}</span></p>}
                <dl className="grid grid-cols-2 gap-x-4 gap-y-3">{([[t`Where`, [r.place, r.side].filter(Boolean).join(', ')], [t`Batch`, r.batch], [t`Serial number`, r.serial], [t`Operation`, r.operation]] as [string, string][]).filter(([, v]) => v).map(([k, v]) => <div key={k} className="min-w-0"><dt className="text-mute">{k}</dt><dd className="font-head text-lg font-bold break-words">{v}</dd></div>)}</dl>
                <p className="mt-3 flex items-center gap-2"><Building2 size={20} aria-hidden className="shrink-0" />{r.centre}, {r.surgeon}</p><p className="flex items-center gap-2"><Clock size={20} aria-hidden className="shrink-0" />{day(r.day)}</p></Card>)}</div>
            <Button quiet icon={Siren} className="mt-4 print:hidden max-sm:w-full" onClick={() => router.visit('/me/emergency')}>{t`Your emergency card`}</Button>
        </MyShell>
    );
}
