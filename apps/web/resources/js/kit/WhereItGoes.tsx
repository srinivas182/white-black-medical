import type { NextPlace } from '@bwm/domain/watch';
import { MapPin, TriangleAlert } from 'lucide-react';
import { Field } from '@/kit/ui';

/** Where a new centre goes, and why. When another cell is better, a person has to say that it still comes here. */
/** The group that a new centre belongs to, when a group has its own cell. */
export function OwnGroup({ groups, value, onPick }: { groups: { name: string; place: NextPlace }[]; value: string; onPick: (v: string) => void }) {
    return groups.length === 0 ? null : <Field label="Does it belong to a group with its own cell?" htmlFor="group"><select id="group" value={value} onChange={(e) => onPick(e.target.value)}><option value="">No</option>{groups.map((g) => <option key={g.name}>{g.name}</option>)}</select></Field>;
}

export function WhereItGoes({ place: p, here, onHere, error }: { place: NextPlace; here?: boolean; onHere?: (v: boolean) => void; error?: string }) {
    const title = p.never ? 'It cannot come into this cell' : p.cell === null ? 'No cell is ready' : p.own ? `It goes into this cell, ${p.title}` : `Better in ${p.title}`;
    return (
        <div className={`rounded-2xl p-4 ${p.own && !p.never ? 'bg-k-tint' : 'bg-[#fff1cf]'}`}>
            <div className="flex items-start gap-3">{p.own ? <MapPin size={24} aria-hidden className="mt-0.5 shrink-0" /> : <TriangleAlert size={24} aria-hidden className="mt-0.5 shrink-0" />}<div className="min-w-0"><b className="font-head text-lg">{title}</b><p>{p.why}</p></div></div>
            {p.never && <p className="mt-2">This cell is promised to one group. A yes does not help here.</p>}
            {!p.own && p.cell !== null && <p className="mt-2 break-words">Open the centre there: <b>{p.address}</b>. Before the first real person goes into a second cell, there has to be one central list of people.</p>}
            {p.not.length > 0 && <details className="mt-2"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Why not the others?</summary><ul className="grid gap-1 pb-1">{p.not.map((n) => <li key={n.title}><b>{n.title}:</b> {n.why.charAt(0).toLowerCase() + n.why.slice(1)}</li>)}</ul></details>}
            {!p.own && !p.never && onHere && <label className="mt-2 flex min-h-11 cursor-pointer items-center gap-3 font-semibold"><input type="checkbox" checked={here ?? false} onChange={(e) => onHere(e.target.checked)} className="size-6" aria-invalid={!!error} />Yes, open it here all the same</label>}
            {error && <p role="alert" className="mt-1 font-semibold text-[#a3123f]">{error}</p>}
        </div>
    );
}
