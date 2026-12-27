import { steps, whatWords, type What } from '@bwm/domain/exchange';
import { router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { Button, Card } from '@/kit/ui';

type Shape = Record<string, unknown>;
const text = (x: unknown): string => (x as { text?: string } | undefined)?.text ?? '';
const amount = (x: unknown): string => { const q = x as { value?: number; unit?: string } | undefined; return q?.value === undefined ? '' : `${q.value} ${q.unit ?? ''}`.trim(); };

/** One thing in plain words, out of the same data that a machine gets. */
function plain(r: Shape): string {
    if (r.resourceType === 'Patient') return `${(r.name as { text: string }[])[0]!.text}, born ${String(r.birthDate)}`;
    if (r.resourceType === 'Observation') return `${text(r.code)}: ${amount(r.valueQuantity) || String(r.valueString ?? '') || ((r.component as Shape[] | undefined) ?? []).map((c) => amount(c.valueQuantity)).join(' and ')}`;
    if (r.resourceType === 'MedicationRequest') return `${text(r.medicationCodeableConcept)}. ${(r.dosageInstruction as { text: string }[])[0]!.text}`;
    return `${text(r.code)}${r.conclusion ? `. ${String(r.conclusion)}` : ''}`;
}

/** What a system gets, with an invented patient. It is made by the same program as a real answer. */
export default function ExchangeExample({ example, address, ...frame }: CentreFrame & { example: Record<Exclude<What, 'key'>, Shape[]>; address: string }) {
    const [what, setWhat] = useState<Exclude<What, 'key'>>('Patient');
    return (
        <CentreShell at="settings" title="What goes out" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/exchange')}>All systems</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">An example, with an invented patient</h2><p className="mt-1 text-lg">Our own words go out as text. We add no codes for illnesses, tests or medicines, because we have no licence for those lists and do not guess.</p></section>
            <div role="group" aria-label="Which data" className="mt-4 flex flex-wrap gap-2">{(Object.keys(example) as Exclude<What, 'key'>[]).map((k) => <button key={k} type="button" aria-pressed={what === k} className={chip(what === k)} onClick={() => setWhat(k)}>{whatWords[k]}</button>)}</div>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1fr_1.4fr]">
                <Card title="In plain words"><ul className="grid gap-2">{example[what].map((r) => <li key={String(r.id)} className="rounded-2xl border-[1.5px] border-line p-3.5 break-words">{plain(r)}</li>)}</ul></Card>
                <Card title="What the machine gets" note={`FHIR R4, ${what}`}><pre tabIndex={0} aria-label="What the machine gets" className="max-h-[32rem] overflow-auto rounded-2xl bg-[#101a33] p-4 text-[0.95rem] text-white">{JSON.stringify(example[what][0], null, 2)}</pre></Card>
            </div>
            <Card title="How they connect" note="For their programmer. The short key counts for 5 minutes" className="mt-4"><ol className="grid gap-3">{steps(address, 'NAME_OF_THE_KEY').map((s, i) => <li key={s}><b>{['Ask for a short key', 'Which patients said yes', 'Values of one patient'][i]}</b><code className="mt-1 block rounded-2xl bg-k-tint p-3 break-all">{s}</code></li>)}</ol></Card>
        </CentreShell>
    );
}
