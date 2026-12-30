import { monthsLater, planParts, planTimes, type OwingRow } from '@bwm/domain/matching';
import { useForm } from '@inertiajs/react';
import { HeartHandshake } from 'lucide-react';
import { day, money } from './money';
import { Chips, taken } from './special';
import { Button, Field } from './ui';

/** In parts, without interest and without a fee. */
export function MakePlan({ r, today, onDone }: { r: Pick<OwingRow, 'id' | 'cents'>; today: string; onDone: () => void }) {
    const times = planTimes(r.cents);
    const form = useForm({ key: crypto.randomUUID(), first: monthsLater(today, 1), times: String(Math.min(3, times.length)), paper: false });
    const e = form.errors;
    const parts = form.data.first ? planParts(r.cents, Number(form.data.times), form.data.first) : [];
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/plans/for/${r.id}`, { preserveScroll: true, onSuccess: (a) => { if (taken(a)) onDone(); } }); }}>
            <div className="grid gap-4 sm:grid-cols-2"><Field label="How many parts?" unit="one each month" htmlFor="p-times" error={e.times}><select id="p-times" value={form.data.times} onChange={(x) => { form.setData('times', x.target.value); form.clearErrors(); }}>{times.map((n) => <option key={n} value={n}>{n} x about {money(Math.round(r.cents / n))}</option>)}</select></Field>
                <Field label="First day" htmlFor="p-first" error={e.first}><input id="p-first" type="date" min={today} value={form.data.first} onChange={(x) => { form.setData('first', x.target.value); form.clearErrors(); }} /></Field></div>
            <ol className="flex flex-wrap gap-2" aria-label="The parts">{parts.map((d) => <li key={d.due} className="rounded-2xl bg-white px-3.5 py-2"><b className="block">{money(d.cents)}</b><span className="text-mute">{day(d.due)}</span></li>)}</ol>
            <Chips label="How does the patient say yes?" options={[['app', 'In the account'], ['paper', 'On paper, signed here']]} value={form.data.paper ? 'paper' : 'app'} onPick={(k) => form.setData('paper', k === 'paper')} />
            <p>No interest and no fee. Then it stays a promise, and no credit.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={HeartHandshake} className="min-h-14 max-sm:flex-1" disabled={form.processing}>{form.data.paper ? 'The plan counts now' : 'Offer it to the patient'}</Button></div>
        </form>
    );
}
