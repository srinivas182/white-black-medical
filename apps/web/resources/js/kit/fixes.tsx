import { fixHarms, fixKinds, type FixHarm, type FixKind } from '@bwm/domain/training';
import { Chips } from './special';
import { Field } from './ui';

export interface FixAbout { title: string; kind: FixKind | ''; harm: FixHarm | '' }
/** Three things about a fix: used on the list and beside a question. */
export function FixFields({ data, errors, set }: { data: FixAbout; errors: Partial<Record<keyof FixAbout, string>>; set: (about: Partial<FixAbout>) => void }) {
    return (
        <>
            <Field label="What is it?" unit="centres read this, so no names" htmlFor="x-title" error={errors.title}><input id="x-title" maxLength={120} autoComplete="off" value={data.title} onChange={(e) => set({ title: e.target.value })} /></Field>
            <Chips label="Kind" options={Object.entries(fixKinds) as [FixKind, string][]} value={data.kind} onPick={(kind) => set({ kind })} error={errors.kind} />
            <Chips label="How much does it hurt?" options={Object.entries(fixHarms).map(([k, h]) => [k, `${h.title}${h.hours === null ? '' : h.hours < 24 ? ': today' : `: ${h.hours / 24} days`}`]) as [FixHarm, string][]} value={data.harm} onPick={(harm) => set({ harm })} error={errors.harm} />
        </>
    );
}
