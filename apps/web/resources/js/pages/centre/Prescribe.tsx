import type { PrescribePage } from '@bwm/domain/script';
import { router } from '@inertiajs/react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { PrescribeForm } from '@/kit/PrescribeForm';

export default function Prescribe({ form, ...frame }: CentreFrame & { form: PrescribePage }) {
    const p = form.patient;
    return (
        <CentreShell at="scripts" title="New prescription" frame={frame}>
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.name}</h2><p className="mt-1 text-lg">{p.age} years old, born {day(p.birthDate)}</p></section>
            <div className="max-w-4xl"><PrescribeForm page={form} onDone={(id) => router.visit(`/centre/scripts/${id}?new`)} onBack={() => router.visit(`/centre/patients/${p.id}/story`)} /></div>
        </CentreShell>
    );
}
