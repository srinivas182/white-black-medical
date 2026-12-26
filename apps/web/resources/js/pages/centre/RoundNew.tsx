import { newKey } from '@bwm/domain/bill';
import { roundTasks } from '@bwm/domain/people-care';
import type { SpecialPatient } from '@bwm/domain/specialists';
import { useForm } from '@inertiajs/react';
import { MapPinned } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Chips, PatientHero, wrong } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

export default function RoundNew({ patient: p, plan, ...frame }: CentreFrame & { patient: SpecialPatient; plan: { today: string; last: string; team: { id: string; name: string }[]; address: string } }) {
    const form = useForm({ key: newKey(), who: '', day: plan.today, address: plan.address, why: '', careful: '', tasks: [] as string[], own: '', asked: false });
    const set = (k: 'who' | 'day' | 'address' | 'why' | 'careful' | 'own', v: string) => { form.setData(k, v); form.clearErrors(); };
    const field = (k: 'address' | 'why' | 'careful' | 'own', label: string, unit?: string) => <Field label={label} unit={unit} htmlFor={k} error={form.errors[k]}><input id={k} maxLength={200} autoComplete="off" value={form.data[k]} onChange={(e) => set(k, e.target.value)} /></Field>;
    return (
        <CentreShell at="rounds" title="Plan a home visit" frame={frame}>
            <PatientHero p={p} text="Somebody goes to the home." />
            <form noValidate className="mt-4 grid items-start gap-4 lg:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/rounds/new/${p.id}`); }}>
                <Card title="Who and when">
                    <div className="grid gap-4">
                        {plan.team.length ? <Chips label="Who goes?" options={plan.team.map((t) => [t.id, t.name])} value={form.data.who} onPick={(k) => set('who', k)} error={form.errors.who} /> : <p>Nobody in your team goes to homes. Invite a community health worker under Team.</p>}
                        <Field label="Day" htmlFor="day" error={form.errors.day}><input id="day" type="date" min={plan.today} max={plan.last} value={form.data.day} onChange={(e) => set('day', e.target.value)} /></Field>
                        {field('address', 'How to find the home', 'street, number, what stands next to it')}
                        {field('careful', 'What to be careful about', 'a dog, no visits after dark')}
                    </div>
                </Card>
                <Card title="What to do" note="This stands on a phone. Write no illness that the family does not know about">
                    <div className="grid gap-4">
                        {field('why', 'Why does somebody go?', 'in simple words')}
                        <fieldset><legend className="mb-1.5 font-semibold">Tasks</legend><div className="grid gap-1">{Object.entries(roundTasks).map(([k, t]) => <label key={k} className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={form.data.tasks.includes(k)} onChange={() => { form.setData('tasks', form.data.tasks.includes(k) ? form.data.tasks.filter((x) => x !== k) : [...form.data.tasks, k]); form.clearErrors(); }} />{t}</label>)}</div>{wrong(form.errors.tasks)}</fieldset>
                        {field('own', 'Something else')}
                        <div><label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={form.data.asked} onChange={(e) => { form.setData('asked', e.target.checked); form.clearErrors(); }} /><span>The patient knows that somebody comes, and said yes</span></label>{wrong(form.errors.asked)}</div>
                        <Button type="submit" icon={MapPinned} disabled={form.processing}>Plan the visit</Button>
                    </div>
                </Card>
            </form>
        </CentreShell>
    );
}
