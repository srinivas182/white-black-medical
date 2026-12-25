import { newKey } from '@bwm/domain/bill';
import type { CountList } from '@bwm/domain/shelf';
import { router, useForm } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Back } from '@/kit/shelf';
import { Button, Card, Field } from '@/kit/ui';

export default function ShelfCount({ list: l, ...frame }: CentreFrame & { list: CountList }) {
    const form = useForm<{ key: string; place: string; lines: Record<string, { found: string; why: string }> }>({ key: newKey(), place: l.place ?? '', lines: {} });
    const errors = form.errors as Record<string, string | undefined>;
    const at = (id: string) => form.data.lines[id] ?? { found: '', why: '' };
    const set = (id: string, change: Partial<{ found: string; why: string }>) => form.setData('lines', { ...form.data.lines, [id]: { ...at(id), ...change } });
    const done = l.rows.filter((r) => at(r.id).found !== '').length;
    return (
        <CentreShell at="shelf" title="Count" frame={frame}>
            <Back />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">Type what you see</h2><p className="mt-1 text-lg">We do not show what should be there. So you count, and do not guess.</p></section>
            {l.places.length === 0 ? <Card className="mt-4"><p>Nothing is on the shelf yet.</p></Card> : <form noValidate className="mt-4 grid max-w-3xl gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/shelf/count', { preserveScroll: true }); }}>
                <Field label="Which place?" htmlFor="place"><select id="place" value={l.place ?? ''} onChange={(e) => router.get('/centre/shelf/count', { place: e.target.value })}>{l.places.map((p) => <option key={p}>{p}</option>)}</select></Field>
                <p aria-live="polite" className="font-semibold">{done} of {l.rows.length} counted. You can leave the rest empty.</p>
                <ul className="grid gap-3">{l.rows.map((r) => { const wrong = errors[`lines.${r.id}`] ?? errors[`lines.${r.id}.found`]; return (
                    <li key={r.id} className="rounded-3xl border-[1.5px] border-line p-4">
                        <div className="flex flex-wrap items-center gap-3"><label htmlFor={`c-${r.id}`} className="min-w-40 flex-1"><b className="block text-lg break-words">{r.name}</b><span className="font-normal text-mute break-words">{r.batch ? `Batch ${r.batch}` : 'No batch'}{r.ends && `, ends ${day(r.ends)}`}. Count {r.unit}{r.book && ', controlled'}</span></label><input id={`c-${r.id}`} inputMode="numeric" maxLength={6} autoComplete="off" className="!w-32" value={at(r.id).found} onChange={(e) => set(r.id, { found: e.target.value.replace(/\D/g, '') })} /></div>
                        {wrong && <div className="mt-3"><Field label="Why is it different?" htmlFor={`w-${r.id}`} error={wrong}><input id={`w-${r.id}`} maxLength={200} autoComplete="off" value={at(r.id).why} onChange={(e) => set(r.id, { why: e.target.value })} placeholder="For example: used and not written down" /></Field></div>}
                    </li>
                ); })}</ul>
                <Button type="submit" icon={ClipboardCheck} className="min-h-14 sm:justify-self-start" disabled={form.processing || done === 0}>I have counted</Button>
            </form>}
        </CentreShell>
    );
}
