import type { FileBody } from '@bwm/domain/inspect';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, X } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { wrong } from '@/kit/special';
import { Button, Card } from '@/kit/ui';
import { Entries } from '@/pages/InspectorFile';

/** Read exactly what the inspector would read, then decide. */
export default function InspectionFile({ file: f, ...frame }: CentreFrame & { file: { id: string; inspection: string; number: number; state: string; why: string; named: boolean; body: FileBody; seen: string; private: boolean } }) {
    const form = useForm({ seen: f.seen, looked: false, needed: false });
    const box = 'mt-0.5 !size-6 !min-h-0 shrink-0';
    return (
        <CentreShell at="safety" title={`Patient ${f.number}`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/inspections/${f.inspection}`)}>The inspection</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{f.body.who}</h2><p className="mt-1 text-lg break-words">The question: {f.why}</p></section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
                <Card title="This is what the inspector reads" note={f.named ? 'With the name' : 'Names and long numbers are taken out by the program'}>{f.body.entries.length ? <Entries body={f.body} /> : <p>There is nothing of this kind in these days.</p>}</Card>
                {f.state === 'wanted' && <Card area="control" title="You decide"><form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/inspections/files/${f.id}/release`); }}>
                    {!f.named && <p className="rounded-2xl bg-k-tint p-3.5">A story can still tell who somebody is. Look for places, jobs and family.</p>}
                    {f.private && <label className="flex min-h-11 items-start gap-3 rounded-2xl bg-[#fff1cf] p-3.5"><input type="checkbox" className={box} checked={form.data.needed} onChange={(e) => form.setData('needed', e.target.checked)} /><span>Something very private stands in it, and the inspector cannot do the work without it</span></label>}
                    <div><label className="flex min-h-11 items-start gap-3"><input type="checkbox" className={box} checked={form.data.looked} onChange={(e) => { form.setData('looked', e.target.checked); form.clearErrors(); }} /><span>I have read all of it, and it answers only the question</span></label>{wrong(form.errors.looked)}</div>
                    <div className="flex flex-wrap gap-2.5"><Button quiet icon={X} onClick={() => router.post(`/centre/inspections/files/${f.id}/refuse`)}>Do not release it</Button><Button type="submit" icon={Check} className="max-sm:flex-1" disabled={form.processing || !f.body.entries.length}>Release it</Button></div></form></Card>}
            </div>
        </CentreShell>
    );
}
