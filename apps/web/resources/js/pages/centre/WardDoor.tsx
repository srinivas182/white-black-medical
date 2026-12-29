import type { ClosedDoor } from '@bwm/domain/ward-access';
import { longWords } from '@bwm/domain/ward-access';
import { router, useForm } from '@inertiajs/react';
import { DoorClosed, KeyRound } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Field } from '@/kit/ui';

/** A closed door that opens at once. No name stands here. */
export default function WardDoor({ door: d, ...frame }: CentreFrame & { door: ClosedDoor }) {
    const form = useForm({ patient: d.patient, why: '' });
    return (
        <CentreShell at="beds" title="Another ward" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><DoorClosed size={40} aria-hidden /><div className="min-w-60 flex-1"><h2 className="text-3xl">{d.ward ? `This patient is on ${d.ward}` : 'This patient is on another ward'}</h2><p className="mt-1 text-lg">{d.mine.length ? `You are planned on ${d.mine.join(' and ')} now.` : 'You are not planned on a ward now.'} Do you need it all the same? Then it opens at once.</p></div></section>
            <Card title="I need it now" note={`It stays open for you for ${longWords(d.minutes)}`} className="mt-4 lg:max-w-2xl">
                <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/openings'); }}>
                    <Field label="Why do you need it?" unit="a few words are enough" htmlFor="door-why" error={form.errors.why}><input id="door-why" autoComplete="off" maxLength={300} value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors(); }} /></Field>
                    <p>Your name, the time and your reason are written down. Somebody looks at it later. Nobody has to say yes first.</p>
                    <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={KeyRound} className="min-h-14 max-sm:w-full" disabled={form.processing}>Open it now</Button><Button quiet onClick={() => router.visit('/centre/beds')}>Back to the beds</Button></div>
                </form>
            </Card>
            <p className="mt-4 text-mute">Is the plan of who works where wrong? Tell the person who leads your ward.</p>
        </CentreShell>
    );
}
