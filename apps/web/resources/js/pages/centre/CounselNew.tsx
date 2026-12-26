import { newKey } from '@bwm/domain/bill';
import type { SpecialPatient } from '@bwm/domain/specialists';
import { useForm } from '@inertiajs/react';
import { LockKeyhole } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Chips, PatientHero, wrong } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

export default function CounselNew({ patient: p, ...frame }: CentreFrame & { patient: SpecialPatient }) {
    const form = useForm({ key: newKey(), by: p.age < 12 ? 'parent' : 'patient', because: '', limits: false });
    return (
        <CentreShell at="counsel" title="Private file" frame={frame}>
            <PatientHero p={p} text="Begin a private file." />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="Say this first" note="In your own words">
                    <ul className="grid list-disc gap-2 pl-5"><li>What we say here stays with me. I write it down behind an extra lock.</li><li>Colleagues here see that we talk, not what about. The owner cannot open it either.</li><li>I tell somebody only if you say yes, if you or somebody else is in serious danger, or if a law or a court makes me. I try to tell you first.</li><li>You can ask me what I wrote.</li></ul>
                </Card>
                <Card title="The answer">
                    <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/counsel/new/${p.id}`); }}>
                        <Chips label="Who said yes?" options={[['patient', 'The patient'], ['parent', 'A parent or guardian'], ['carer', 'Somebody who may decide']]} value={form.data.by} onPick={(k) => { form.setData('by', k); form.clearErrors(); }} error={form.errors.by} />
                        {p.age >= 12 && form.data.by !== 'patient' && <Field label="Why does the patient not say it?" htmlFor="because" error={form.errors.because}><input id="because" maxLength={200} value={form.data.because} onChange={(e) => form.setData('because', e.target.value)} /></Field>}
                        <div><label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={form.data.limits} onChange={(e) => { form.setData('limits', e.target.checked); form.clearErrors(); }} /><span>I said when I cannot keep something to myself, and the answer was yes</span></label>{wrong(form.errors.limits)}</div>
                        <Button type="submit" icon={LockKeyhole} disabled={form.processing}>Begin the private file</Button>
                    </form>
                </Card>
            </div>
        </CentreShell>
    );
}
