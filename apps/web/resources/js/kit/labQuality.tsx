import { newKey } from '@bwm/domain/bill';
import { stepWords, type FixKind, type FixMark } from '@bwm/domain/lab-quality';
import { router, useForm } from '@inertiajs/react';
import { ClipboardList, Wrench } from 'lucide-react';
import { small, taken, wrong } from './special';
import { Button, Field, Pill } from './ui';

export interface Start { kind: FixKind; about: string | null; title: string; words: string }

export const Mark = ({ fix }: { fix: FixMark }) => <Button quiet className={small} aria-label={`Open repair ${fix.number}`} onClick={() => router.visit(`/centre/lab-quality/repairs/${fix.id}`)}><Pill area={stepWords[fix.step].area}>{fix.step === 'closed' ? 'Closed' : stepWords[fix.step].words}</Pill></Button>;

/** Somebody takes care of it, until a day. */
export function RepairForm({ start, team, me, onDone }: { start: Start; team: { id: string; name: string }[]; me: string; onDone: () => void }) {
    const form = useForm({ key: newKey(), kind: start.kind, about: start.about, title: start.title, for: team.some((m) => m.id === me) ? me : '', due: '' });
    const e = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(ev) => { ev.preventDefault(); form.post('/centre/lab-quality/repairs', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {start.words && <p className="break-words sm:col-span-2"><b>About:</b> {start.words}</p>}
            <div className="sm:col-span-2"><Field label="What has to become better?" unit="without a name" htmlFor="r-title" error={e.title}><input id="r-title" autoComplete="off" maxLength={160} value={form.data.title} onChange={(ev) => { form.setData('title', ev.target.value); form.clearErrors('title'); }} /></Field></div>
            <Field label="Who takes care of it?" htmlFor="r-for" error={e.for}><select id="r-for" value={form.data.for} onChange={(ev) => { form.setData('for', ev.target.value); form.clearErrors('for'); }}><option value="">Choose</option>{team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
            <Field label="Until" htmlFor="r-due" error={e.due}><input id="r-due" type="date" value={form.data.due} onChange={(ev) => { form.setData('due', ev.target.value); form.clearErrors('due'); }} /></Field>
            {wrong(e.about ?? e.kind)}
            <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:flex-auto"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={ClipboardList} disabled={form.processing}>Open the repair</Button></div>
        </form>
    );
}

export const RepairIt = ({ label, onClick }: { label: string; onClick: () => void }) => <Button quiet icon={Wrench} className={small} aria-label={label} onClick={onClick}>Repair it</Button>;
