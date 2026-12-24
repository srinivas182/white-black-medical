import type { Area } from '@bwm/design';
import { urgencies, urgencyNotes, type Urgency } from '@bwm/domain/queue';
import { Clock, HeartPulse, Siren, type LucideIcon } from 'lucide-react';
import { Choice, Field, Pill } from './ui';

export const urgentLooks: Record<Urgency, [Area, LucideIcon]> = { now: ['store', Siren], soon: ['day', HeartPulse], normal: ['centres', Clock] };

export function UrgentPill({ urgency }: { urgency: Urgency }) {
    const [area, icon] = urgentLooks[urgency];
    return urgency === 'normal' ? null : <Pill area={area} icon={icon}>{urgencies[urgency]}</Pill>;
}

/** Can this person wait? A person decides, and says why. */
export function UrgentChoice({ urgency, because, error, onChange }: { urgency: Urgency; because: string; error?: string; onChange: (change: { urgency?: Urgency; because?: string }) => void }) {
    return (
        <fieldset className="grid gap-3">
            <legend className="mb-2 font-semibold">Can this person wait?</legend>
            <div className="grid gap-2.5 sm:grid-cols-3">{(Object.keys(urgencies) as Urgency[]).map((u) => <Choice key={u} on={urgency === u} onPick={() => onChange({ urgency: u })} title={urgencies[u]} note={urgencyNotes[u]} icon={urgentLooks[u][1]} area={urgentLooks[u][0]} />)}</div>
            {urgency === 'now' && <p className="rounded-2xl bg-[#fde7ea] p-3.5 font-semibold">Tell a doctor or nurse now. Do not wait for the queue.</p>}
            {urgency !== 'normal' && <Field label="Why?" htmlFor="because" error={error}><input id="because" autoComplete="off" maxLength={200} value={because} onChange={(e) => onChange({ because: e.target.value })} placeholder="For example: high fever, small child" /></Field>}
        </fieldset>
    );
}
