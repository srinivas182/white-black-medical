import { land } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { callAbout, callChoices, type CallAbout } from '@bwm/domain/people-work';
import { router, useForm } from '@inertiajs/react';
import { ListPlus, PhoneCall } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Chips } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

/** An emergency is never a line on a list. */
export const Danger = ({ numbers }: { numbers: { title: string; number: string }[] }) => (
    <section aria-label="Emergency" className="rounded-3xl border-2 border-bad bg-[#fde7ea] p-4">
        <p className="font-head text-lg font-bold">Is somebody in danger now?</p><p>Tell the caller to hang up and call for help. Then tell a doctor or nurse here.</p>
        <ul className="mt-2 flex flex-wrap gap-2">{numbers.map((x) => <li key={x.number}><a className="inline-flex min-h-11 items-center gap-1.5 rounded-xl border-2 border-bad bg-white px-3 font-semibold" href={`tel:${x.number.replace(/\s/g, '')}`}>{x.title}: {x.number}</a></li>)}</ul>
    </section>
);

export default function CallNew({ today, emergency, ...frame }: CentreFrame & { today: string; emergency: { title: string; number: string }[] }) {
    const form = useForm({ key: newKey(), way: 'in', name: '', phone: '', about: '' as CallAbout | '', words: '', next: '', part: 'any' });
    const [later, setLater] = useState(false);
    const set = (change: Partial<typeof form.data>) => { form.setData((d) => ({ ...d, ...change })); form.clearErrors(); };
    return (
        <CentreShell at="calls" title="A call" frame={frame}>
            <form noValidate className="grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, next: later ? d.next : '' })); form.post('/centre/calls'); }}>
                <Card title="Who calls?" note="Say: good day, who am I speaking to?">
                    <div className="grid gap-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Field label="First and last name" htmlFor="name" error={form.errors.name}><input id="name" maxLength={120} autoComplete="off" value={form.data.name} onChange={(e) => set({ name: e.target.value })} /></Field>
                            <Field label="Number to call back" htmlFor="phone" error={form.errors.phone}><input id="phone" type="tel" inputMode="tel" autoComplete="off" placeholder={land().phone.example} value={form.data.phone} onChange={(e) => set({ phone: e.target.value })} /></Field>
                        </div>
                        <Chips label="What is it about?" options={callChoices.map((k) => [k, callAbout[k]])} value={form.data.about} onPick={(k) => set({ about: k })} error={form.errors.about} />
                        <Field label="A few words" unit="nothing about health" htmlFor="words" error={form.errors.words}><input id="words" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => set({ words: e.target.value })} /></Field>
                        <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0 accent-k" checked={later} onChange={(e) => { setLater(e.target.checked); set({ next: e.target.checked ? today : '' }); }} /><span>Only put it on the list, we call back later</span></label>
                        {later && <><Field label="Call back on" htmlFor="next" error={form.errors.next}><input id="next" type="date" min={today} value={form.data.next} onChange={(e) => set({ next: e.target.value })} /></Field><Chips label="Best time" options={[['any', 'Any time'], ['morning', 'Morning'], ['afternoon', 'Afternoon']]} value={form.data.part as 'any'} onPick={(k) => set({ part: k })} /></>}
                        <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => router.visit('/centre/calls')}>Back</Button><Button type="submit" icon={later ? ListPlus : PhoneCall} className="flex-1 sm:flex-none" disabled={form.processing}>{later ? 'Put it on the list' : 'Go on with the call'}</Button></div>
                    </div>
                </Card>
                <Danger numbers={emergency} />
            </form>
        </CentreShell>
    );
}
