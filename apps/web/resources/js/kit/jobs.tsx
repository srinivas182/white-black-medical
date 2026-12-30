import { newKey } from '@bwm/domain/bill';
import { jobGroups, type JobGroup, type JobKindRow } from '@bwm/domain/hospital-jobs';
import { router, useForm } from '@inertiajs/react';
import { DoorOpen, ListChecks, Settings2, Sparkles, Star, Utensils } from 'lucide-react';
import { Tick } from './review';
import { Chips, taken, wrong } from './special';
import { Button, Card, Field } from './ui';

type Here = 'jobs' | 'trays' | 'leaving' | 'setup';
export function JobTabs({ at, can }: { at: Here; can: { jobs?: boolean; clean?: boolean; cleanWaits?: number; trays?: boolean; leaving?: boolean; setup?: boolean } }) {
    const all = [['jobs', 'Jobs', ListChecks, '/centre/jobs', can.jobs], ['clean', `Beds to clean${can.cleanWaits ? ` (${can.cleanWaits})` : ''}`, Sparkles, '/centre/beds/clean', can.clean], ['trays', 'Trays', Utensils, '/centre/jobs/trays', can.trays], ['leaving', 'Who can go home', DoorOpen, '/centre/jobs/leaving', can.leaving], ['setup', 'Jobs and reasons', Settings2, '/centre/jobs/setup', can.setup]] as const;
    return <nav aria-label="Jobs" className="mb-4 flex flex-wrap gap-2.5">{all.filter((x) => x[4] && x[0] !== at).map(([k, label, icon, path]) => <Button key={k} quiet icon={icon} className="!min-h-11" onClick={() => router.visit(path)}>{label}</Button>)}</nav>;
}

/** Asks for a porter, for cleaning, or for the kitchen. */
export function AskJob({ kinds, people, stay, onDone }: { kinds: JobKindRow[]; people: { id: string; name: string; place: string }[]; /** Already known: from the page of who goes home. */ stay?: { id: string; name: string }; onDone: () => void }) {
    const form = useForm({ kind: kinds.length === 1 ? kinds[0]!.id : '', stay: stay?.id ?? '', place: '', goal: '', needs: '', first: false as boolean, later: false as boolean, at: '', key: newKey() });
    const [d, e] = [form.data, form.errors];
    const of = kinds.find((k) => k.id === d.kind);
    const set = (v: Partial<typeof d>) => { form.setData((o) => ({ ...o, ...v })); form.clearErrors(); };
    const groups = (Object.keys(jobGroups) as JobGroup[]).filter((g) => kinds.some((k) => k.group === g));
    const line = (k: 'place' | 'goal' | 'needs', label: string, unit: string | undefined, most: number) => <Field label={label} unit={unit} htmlFor={`j-${k}`} error={e[k]}><input id={`j-${k}`} maxLength={most} autoComplete="off" value={d[k]} onChange={(x) => set({ [k]: x.target.value })} /></Field>;
    return (
        <Card area="control" title={stay ? `Ask a porter for ${stay.name}` : 'What has to be done?'} className="mt-4">
            <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.transform((v) => ({ kind: v.kind, stay: v.stay || null, place: v.place, goal: v.goal, needs: v.needs, first: v.first, at: v.later && v.at ? v.at.replace('T', ' ') : null, key: v.key } as never)); form.post('/centre/jobs', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                {groups.map((g) => <Chips key={g} label={jobGroups[g]} options={kinds.filter((k) => k.group === g).map((k) => [k.id, k.name] as [string, string])} value={d.kind} onPick={(k) => set({ kind: k })} />)}{wrong(e.kind)}
                {of && <>
                    {!stay && (of.person || of.group === 'carry') && <Field label={of.person ? 'Who?' : 'For whom?'} unit={of.person ? undefined : 'can stay empty'} htmlFor="j-stay" error={e.stay}><select id="j-stay" value={d.stay} onChange={(x) => set({ stay: x.target.value })}><option value="">Choose</option>{people.map((p) => <option key={p.id} value={p.id}>{p.place ? `${p.place}: ${p.name}` : p.name}</option>)}</select></Field>}
                    <div className="grid gap-4 sm:grid-cols-2">{line('place', 'Where does it begin?', d.stay ? 'empty: at the bed' : undefined, 120)}{of.group === 'carry' && line('goal', 'Where to?', undefined, 120)}</div>
                    {line('needs', 'What does the job need?', 'for example a wheelchair. Never an illness', 200)}
                    <div className="grid gap-2.5"><Tick on={d.first} onChange={(first) => set({ first })}><span className="inline-flex items-center gap-2"><Star size={20} aria-hidden />This one cannot wait</span></Tick><Tick on={d.later} onChange={(later) => set({ later })}>Not now, at a certain time</Tick></div>
                    {d.later && <div className="max-w-72"><Field label="Not before" htmlFor="j-at" error={e.at}><input id="j-at" type="datetime-local" value={d.at} onChange={(x) => set({ at: x.target.value })} /></Field></div>}</>}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 max-sm:flex-1" disabled={form.processing || !of}>Put it on the list</Button></div>
            </form>
        </Card>
    );
}
