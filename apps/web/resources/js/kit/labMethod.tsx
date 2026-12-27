import { labQualityRules } from '@bwm/domain/lab-quality';
import { useForm } from '@inertiajs/react';
import { Save } from 'lucide-react';
import { taken } from './special';
import { Button, Field } from './ui';

export interface MethodStart { id: string | null; name: string; tests: string[]; words: string; pdf: number | null; next: boolean; changed: string }

export type MethodKind = 'lab' | 'policy';
export const sayings = {
    lab: { base: '/centre/lab-quality', path: 'methods', all: 'All methods', whole: 'For the whole laboratory', who: 'Everybody of the laboratory, and who did this test in 90 days', ask: 'For which tests?', none: 'None: for the whole laboratory' },
    policy: { base: '/centre/checks', path: 'policies', all: 'All policies', whole: 'For everybody', who: 'Everybody who has to read it', ask: 'Who has to read it?', none: 'None: everybody' },
} as const;

/** The centre writes its own. We deliver none. */
export function MethodForm({ start, tests, onDone, kind = 'lab' }: { start: MethodStart; kind?: MethodKind; tests: { id: string; name: string }[]; onDone: () => void }) {
    const form = useForm<{ id: string | null; name: string; tests: string[]; words: string; changed: string; pdf: File | null; keep_pdf: boolean }>({ id: start.id, name: start.name, tests: start.tests, words: start.words, changed: start.changed, pdf: null, keep_pdf: start.pdf !== null });
    const e = form.errors as Record<string, string | undefined>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.post(`${sayings[kind].base}/${sayings[kind].path}`, { forceFormData: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Name" htmlFor="m-name" error={e.name}><input id="m-name" maxLength={120} autoComplete="off" value={form.data.name} onChange={(ev) => { form.setData('name', ev.target.value); form.clearErrors('name'); }} /></Field>
            <fieldset><legend className="mb-1.5 font-semibold">{sayings[kind].ask} <span className="font-normal text-mute">{sayings[kind].none}</span></legend><div className="flex flex-wrap gap-2">{tests.map((t) => { const on = form.data.tests.includes(t.id); return <label key={t.id} className={`flex min-h-12 cursor-pointer items-center gap-2.5 rounded-2xl border-2 px-3.5 font-semibold ${on ? 'border-k bg-k-tint' : 'border-line'}`}><input type="checkbox" className="!size-5 !min-h-0 shrink-0" checked={on} onChange={() => form.setData('tests', on ? form.data.tests.filter((x) => x !== t.id) : [...form.data.tests, t.id])} />{t.name}</label>; })}</div></fieldset>
            <Field label="How it is done here" unit="one step in each line" htmlFor="m-words" error={e.words}><textarea id="m-words" rows={8} maxLength={20000} value={form.data.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors('words'); }} /></Field>
            <Field label="Or as a PDF" unit={`at most ${labQualityRules.mostPdfMb} MB`} htmlFor="m-pdf" error={e.pdf}><input id="m-pdf" type="file" accept="application/pdf" onChange={(ev) => { form.setData('pdf', ev.target.files?.[0] ?? null); form.clearErrors('pdf'); }} /></Field>
            {start.pdf !== null && form.data.pdf === null && <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="!size-6 !min-h-0 shrink-0" checked={form.data.keep_pdf} onChange={(ev) => form.setData('keep_pdf', ev.target.checked)} />Keep the PDF of the version before ({start.pdf} kB)</label>}
            {start.next && <Field label="What is new?" unit="for who read the one before" htmlFor="m-changed" error={e.changed}><input id="m-changed" maxLength={300} autoComplete="off" value={form.data.changed} onChange={(ev) => { form.setData('changed', ev.target.value); form.clearErrors('changed'); }} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Save} className="min-h-14 max-sm:flex-1" disabled={form.processing}>Save it for approval</Button></div>
        </form>
    );
}
