import { groupArea, jobGroups, type JobGroup, type JobKindRow, type JobSetupPage, type LeaveReasonRow } from '@bwm/domain/hospital-jobs';
import { router, useForm } from '@inertiajs/react';
import { Pencil, Plus, Save } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { JobTabs } from '@/kit/jobs';
import type { CentreFrame } from '@/kit/page';
import { Tick } from '@/kit/review';
import { Chips, small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

function KindForm({ k, onDone }: { k: JobKindRow | null; onDone: () => void }) {
    const form = useForm({ id: k?.id ?? null, name: k?.name ?? '', group: (k?.group ?? '') as JobGroup | '', person: k?.person ?? false, words: k?.words ?? '', minutes: k?.minutes?.toString() ?? '' });
    const e = form.errors;
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(x) => { x.preventDefault(); form.transform((d) => ({ ...d, minutes: d.minutes || null } as never)); form.post('/centre/jobs/setup/kinds', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Name of the job" htmlFor="k-name" error={e.name}><input id="k-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(x) => { form.setData('name', x.target.value); form.clearErrors(); }} /></Field>
            <Chips label="What is it?" options={Object.entries(jobGroups) as [JobGroup, string][]} value={form.data.group} onPick={(g) => { form.setData('group', g); form.clearErrors(); }} error={e.group} />
            {form.data.group === 'carry' && <Tick on={form.data.person} onChange={(v) => form.setData('person', v)}>A patient is taken. Then somebody looks at the band first</Tick>}
            <Field label="How is it done here?" unit="your own rule, can stay empty" htmlFor="k-words" error={e.words}><textarea id="k-words" rows={2} maxLength={300} value={form.data.words} onChange={(x) => form.setData('words', x.target.value)} /></Field>
            <div className="max-w-72"><Field label="May wait this many minutes" unit="can stay empty" htmlFor="k-min" error={e.minutes}><input id="k-min" inputMode="numeric" maxLength={4} value={form.data.minutes} onChange={(x) => { form.setData('minutes', x.target.value); form.clearErrors(); }} /></Field></div>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Save} disabled={form.processing}>Save</Button></div></form>
    );
}
function ReasonForm({ r, onDone }: { r: LeaveReasonRow | null; onDone: () => void }) {
    const form = useForm({ id: r?.id ?? null, name: r?.name ?? '', who: r?.who ?? '' });
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(x) => { x.preventDefault(); form.post('/centre/jobs/setup/reasons', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="What can hold people back?" htmlFor="r-name" error={form.errors.name}><input id="r-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(x) => { form.setData('name', x.target.value); form.clearErrors(); }} /></Field>
            <Field label="Who can solve it?" unit="a team, not one person" htmlFor="r-who" error={form.errors.who}><input id="r-who" maxLength={80} autoComplete="off" value={form.data.who} onChange={(x) => form.setData('who', x.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Save} disabled={form.processing}>Save</Button></div></form>
    );
}

/** The hospital writes its own jobs and reasons. */
export default function JobSetup({ page: p, ...frame }: CentreFrame & { page: JobSetupPage }) {
    const [open, setOpen] = useState('');
    const done = () => setOpen('');
    const edit = (id: string, name: string, off: () => void) => <span className="flex flex-wrap gap-2.5"><Button quiet icon={Pencil} className={small} aria-label={`Change: ${name}`} onClick={() => setOpen(id)}>Change</Button><Button quiet className={small} aria-label={`Take away: ${name}`} onClick={off}>Take away</Button></span>;
    const list = 'flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5';
    return (
        <CentreShell at="jobs" title="Jobs and reasons" frame={frame}>
            <JobTabs at="setup" can={{ jobs: true, leaving: frame.leaving != null }} />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">Your hospital writes these lists</h2><p className="mt-1 text-lg">No job, no minutes and no reason come from us. What is taken away stays in the old lines.</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="control" title="Jobs" note={`${p.kinds.length} on the list`}><div className="grid gap-3">{open === 'kind' ? <KindForm k={null} onDone={done} /> : <Button icon={Plus} className="justify-self-start" onClick={() => setOpen('kind')}>New job</Button>}
                    <ul className="grid gap-3">{p.kinds.map((k) => <li key={k.id}>{open === k.id ? <KindForm k={k} onDone={done} /> : <div className={list}><div className="min-w-48 flex-1 break-words"><b className="font-head text-lg">{k.name}</b> <Pill area={groupArea[k.group]}>{jobGroups[k.group]}</Pill>{k.words && <p>{k.words}</p>}<p className="text-mute">{k.person ? 'With a look at the band. ' : ''}{k.minutes === null ? 'No minutes written' : `May wait ${k.minutes} minutes`}</p></div>{edit(k.id, k.name, () => router.post('/centre/jobs/setup/kinds', { ...k, active: false }, { preserveScroll: true }))}</div>}</li>)}</ul></div></Card>
                <Card area="store" title="What can hold people back" note={`${p.reasons.length} on the list`}><div className="grid gap-3">{open === 'reason' ? <ReasonForm r={null} onDone={done} /> : <Button icon={Plus} className="justify-self-start" onClick={() => setOpen('reason')}>New reason</Button>}
                    <ul className="grid gap-3">{p.reasons.map((r) => <li key={r.id}>{open === r.id ? <ReasonForm r={r} onDone={done} /> : <div className={list}><div className="min-w-48 flex-1 break-words"><b className="font-head text-lg">{r.name}</b><p className="text-mute">{r.who || 'Nobody written who can solve it'}</p></div>{edit(r.id, r.name, () => router.post('/centre/jobs/setup/reasons', { ...r, active: false }, { preserveScroll: true }))}</div>}</li>)}</ul></div></Card></div>
        </CentreShell>
    );
}
