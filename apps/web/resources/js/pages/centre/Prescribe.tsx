import type { AskStart } from '@bwm/domain/repeat';
import type { PrescribePage } from '@bwm/domain/script';
import { router } from '@inertiajs/react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { PrescribeForm } from '@/kit/PrescribeForm';

export default function Prescribe({ form, start, ...frame }: CentreFrame & { form: PrescribePage; start: AskStart | null }) {
    const p = form.patient;
    return (
        <CentreShell at="scripts" title="New prescription" frame={frame}>
            <section className="hero mb-4 rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.name}</h2><p className="mt-1 text-lg">{p.age} years old, born {day(p.birthDate)}</p></section>
            {start && <section data-area="support" className="mb-4 max-w-4xl rounded-3xl bg-k-tint p-4 text-lg"><p className="break-words"><b>{p.name} asks for this again:</b> {start.names.join(', ')}</p><p className="mt-1 break-words">{start.words ? <><b>This has changed:</b> “{start.words}”</> : 'Nothing has changed, says the patient.'}</p><p className="mt-1 text-base">Your signature is the yes. Look at everything first, nothing is decided.</p></section>}
            <div className="max-w-4xl"><PrescribeForm page={form} start={start} onDone={(id) => router.visit(`/centre/scripts/${id}?new`)} onBack={() => router.visit(`/centre/patients/${p.id}/story`)} /></div>
        </CentreShell>
    );
}
