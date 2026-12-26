import { newKey } from '@bwm/domain/bill';
import { therapyKinds, type SpecialPatient, type TherapyKind } from '@bwm/domain/specialists';
import { router, useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { Chips, PainRow, PatientHero, small, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

export default function TherapyNew({ patient: p, plans, may, ...frame }: CentreFrame & { patient: SpecialPatient; plans: { id: string; title: string; goal: string; state: string }[]; may: boolean }) {
    const young = p.age < 12;
    const form = useForm({ key: newKey(), kind: '' as TherapyKind | '', problem: '', goal: '', measure: '', unit: '', start: '', target: '', sessions: '6', stop_at: null as number | null, by: young ? 'parent' : 'patient', because: '', agreed: false, in_app: p.inApp });
    const set = (k: 'problem' | 'goal' | 'measure' | 'unit' | 'start' | 'target' | 'sessions' | 'because', v: string) => { form.setData(k, v); form.clearErrors(); };
    const field = (k: Parameters<typeof set>[0], label: string, unit?: string, number = false) => <Field label={label} unit={unit} htmlFor={k} error={form.errors[k]}><input id={k} maxLength={120} inputMode={number ? 'decimal' : undefined} autoComplete="off" value={form.data[k]} onChange={(e) => set(k, number ? e.target.value.replace(',', '.') : e.target.value)} /></Field>;
    return (
        <CentreShell at="therapy" title="Therapy" frame={frame}>
            <PatientHero p={p} text={plans.some((x) => x.state === 'on') ? 'Has a plan already.' : 'No plan now.'} />
            {plans.length > 0 && <Card className="mt-4 max-w-4xl" title="Plans of this patient"><ul className="grid gap-2.5">{plans.map((x) => <li key={x.id} className="flex flex-wrap items-center justify-between gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-0 break-words"><b className="font-head text-lg">{x.title}</b><span className="block">{x.goal}</span></span><span className="flex items-center gap-2"><Pill area={x.state === 'on' ? 'money' : 'control'}>{x.state === 'on' ? 'Goes on' : 'Closed'}</Pill><Button quiet className={small} aria-label={`Open ${x.goal}`} onClick={() => router.visit(`/centre/therapy/${x.id}`)}>Open</Button></span></li>)}</ul></Card>}
            {may ? <Card className="mt-4 max-w-4xl" title="Begin a plan" note="Your words. We only count">
                <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/therapy/new/${p.id}`); }}>
                    <Chips label="Which therapy?" options={Object.entries(therapyKinds) as [TherapyKind, string][]} value={form.data.kind} onPick={(k) => { form.setData('kind', k); form.clearErrors(); }} error={form.errors.kind} />
                    <Field label="What did you find?" htmlFor="problem" error={form.errors.problem}><textarea id="problem" rows={3} maxLength={1000} value={form.data.problem} onChange={(e) => set('problem', e.target.value)} /></Field>
                    {field('goal', 'What does the patient want to do again?')}
                    <div className="grid gap-4 sm:grid-cols-2">{field('measure', 'What do you measure?', 'like: bend of the knee')}{field('unit', 'Counted in', 'like: degrees')}{field('start', 'Now', undefined, true)}{field('target', 'The goal', undefined, true)}{field('sessions', 'How many sessions?', undefined, true)}</div>
                    <PainRow label="At which pain does the patient stop and call you?" value={form.data.stop_at} onPick={(n) => { form.setData('stop_at', n === 0 ? null : n); form.clearErrors(); }} error={form.errors.stop_at} />
                    <Chips label="Who said yes?" options={[['patient', 'The patient'], ['parent', 'A parent or guardian'], ['carer', 'Somebody who may decide']]} value={form.data.by} onPick={(k) => form.setData('by', k)} error={form.errors.by} />
                    {!young && form.data.by !== 'patient' && field('because', 'Why does the patient not say it?')}
                    <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={form.data.agreed} onChange={(e) => { form.setData('agreed', e.target.checked); form.clearErrors(); }} /><span>I explained it and asked, and the answer was yes</span></label>{wrong(form.errors.agreed)}
                    <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-6 shrink-0" checked={form.data.in_app} onChange={(e) => form.setData('in_app', e.target.checked)} /><span>Show goal and exercises in the app{!p.inApp && '. This file is in no app yet'}</span></label>
                    <Button type="submit" icon={Check} className="justify-self-start max-sm:w-full" disabled={form.processing}>Begin the plan</Button>
                </form>
            </Card> : plans.length === 0 && <Card className="mt-4"><p>Only a therapist can begin a plan.</p></Card>}
        </CentreShell>
    );
}
