import { newKey } from '@bwm/domain/bill';
import { appAsks, appHead, appSteps, type AppBoard } from '@bwm/domain/hospital-app';
import { useForm } from '@inertiajs/react';
import { Hammer } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { when } from '@/kit/lab';
import { AppNumbers, Changes } from '@/kit/patientapp';
import { taken } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

function Better({ onDone }: { onDone: () => void }) {
    const form = useForm({ part: '', words: '', key: newKey() });
    return (
        <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/hq/hospital-app', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label="Which part?" htmlFor="b-part" error={form.errors.part}><select id="b-part" value={form.data.part} onChange={(e) => { form.setData('part', e.target.value); form.clearErrors('part'); }}><option value="">Choose</option>{Object.entries({ ...appSteps, ...appAsks }).map(([k, p]) => <option key={k} value={k}>{p.title}</option>)}</select></Field>
            <Field label="What is better now?" htmlFor="b-words" error={form.errors.words}><textarea id="b-words" rows={3} maxLength={300} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

/** All hospitals together: where patients stop, what they ask, and if a better page helped. */
export default function HospitalApp({ board: b, ...frame }: HqFrame & { board: AppBoard }) {
    const [open, setOpen] = useState(false);
    const head = appHead(b);
    return (
        <HqShell at="hospital" title="Hospital app" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg break-words">{head.text}</p>
                <p className="mt-2 text-mute">{b.counted ? `Counted ${when(b.counted)}. ` : 'Nothing was counted yet. It counts each night. '}Only sums come to HQ: no name, no hospital, and no word of a question.</p>
                {b.stale && b.counted && <p role="alert" className="mt-2 font-semibold text-[#a3123f]">These numbers are old. The count of the last nights is missing.</p>}
                {b.may.change && !open && <Button icon={Hammer} className="mt-4 max-sm:w-full" onClick={() => setOpen(true)}>Write down what is better</Button>}</section>
            {b.hidden > 0 && b.least && <p className="mt-3 rounded-2xl bg-k-tint p-3.5">In {b.hidden} {b.hidden === 1 ? 'week' : 'weeks'} something is left out, because fewer than {b.least.centres} hospitals or {b.least.cases} patients made it.</p>}
            {open && <Card area="money" title="Write down what is better" className="mt-4"><Better onDone={() => setOpen(false)} /></Card>}
            <AppNumbers b={b} steps={appSteps} />
            <Card area="money" title="What we made better" note="Everybody sees here if fewer people stop since then" className="mt-4"><Changes rows={b.changes} /></Card>
        </HqShell>
    );
}
