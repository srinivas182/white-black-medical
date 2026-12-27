import { newKey } from '@bwm/domain/bill';
import { collectRules, type PickupForm } from '@bwm/domain/collect';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { Who } from '@/kit/pickup';
import type { CentreFrame } from '@/kit/page';
import { wrong } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

export default function CollectNew({ form: p, ...frame }: CentreFrame & { form: PickupForm }) {
    const form = useForm({ key: newKey(), who: p.team.length === 1 ? p.team[0]!.id : '', day: p.today, from: '', until: '', address: p.address, careful: p.careful, asked: false, tell: p.messages });
    const errors = form.errors as Record<string, string | undefined>;
    const box = 'mt-0.5 !size-6 !min-h-0 shrink-0';
    return (
        <CentreShell at={frame.collect != null ? 'collect' : 'tests'} title="Take samples at home" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/collect')}>Samples from outside</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.patient.name}</h2><p className="mt-1 text-lg">{p.tubes ? `${p.tubes} ${p.tubes === 1 ? 'tube' : 'tubes'} to take. ` : 'Nothing has to be taken now. '}{p.patient.phone ?? 'No phone number in the file'}</p></section>
            <form noValidate className="mt-4 grid items-start gap-4 lg:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/collect/new/${p.patient.id}`); }}>
                <Card area="setup" title="Who and when"><div className="grid gap-4"><Who team={p.team} today={p.today} last={p.last} data={form.data} set={(m) => { form.setData((d) => ({ ...d, ...m })); form.clearErrors(...Object.keys(m) as 'who'[]); }} errors={errors} /><p className="text-mute">At most {collectRules.mostHours} hours, so that nobody waits all day.</p></div></Card>
                <Card title="Where"><div className="grid gap-4">
                    <Field label="Address, and how to find it" htmlFor="address" error={errors.address}><textarea id="address" rows={2} maxLength={200} value={form.data.address} onChange={(e) => { form.setData('address', e.target.value); form.clearErrors('address'); }} /></Field>
                    <Field label="What to know before" unit="a dog, a gate, who opens" htmlFor="careful" error={errors.careful}><input id="careful" maxLength={200} autoComplete="off" value={form.data.careful} onChange={(e) => form.setData('careful', e.target.value)} /></Field>
                    <div><label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.asked} onChange={(e) => { form.setData('asked', e.target.checked); form.clearErrors('asked'); }} /><span>The patient said that a visit at home is fine</span></label>{wrong(errors.asked)}</div>
                    {p.messages && <label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.tell} onChange={(e) => form.setData('tell', e.target.checked)} /><span>Send a message with day and time. It does not say what it is about</span></label>}
                    <Button type="submit" className="min-h-14 max-sm:w-full" disabled={form.processing}>Plan the visit</Button>
                </div></Card>
            </form>
        </CentreShell>
    );
}
