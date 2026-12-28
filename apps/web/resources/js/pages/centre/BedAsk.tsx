import type { AskPage } from '@bwm/domain/wards';
import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips } from '@/kit/special';
import { Button, Card, Choice, Field } from '@/kit/ui';

const states = { arrived: 'waits', inside: 'is with the doctor', done: 'visit is finished' };

/** A visit becomes a stay: choose who, say why, and somebody gives a bed. */
export default function BedAsk({ page: p, ...frame }: CentreFrame & { page: AskPage }) {
    const [key] = useState(() => crypto.randomUUID());
    const form = useForm({ visit: '', ward: '', why: '', key });
    const who = p.people.find((x) => x.id === form.data.visit);
    return (
        <CentreShell at="beds" title="Ask for a bed" frame={frame}>
            <BedTabs at="ask" can={{ ask: true, setup: false, names: true, give: false, end: false, clean: false, plan: false }} />
            <form noValidate className="grid items-start gap-4 lg:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, ward: d.ward || null })); form.post('/centre/beds/ask'); }}>
                <Card title="Who has to stay?" note="People with a visit here, since yesterday">
                    {p.people.length === 0 ? <p>Nobody is here now. A visit has to begin first, in the queue or in the diary.</p>
                        : <div className="grid gap-2.5" role="group" aria-label="Who has to stay?">{p.people.map((x) => <Choice key={x.id} on={form.data.visit === x.id} onPick={() => { form.setData('visit', x.id); form.clearErrors('visit'); }} title={x.name} note={`Born ${day(x.born)}, file ${x.number}. ${x.service} with ${x.doctor}, ${states[x.state]}, since ${x.since.slice(11)}`} />)}</div>}
                    {form.errors.visit && <p role="alert" className="mt-1.5 font-semibold text-bad">{form.errors.visit}</p>}
                </Card>
                <Card title="Why, and where?">
                    <div className="grid gap-4">
                        <Field label="Why does this person have to stay?" unit="only people who treat can read it" htmlFor="stay-why" error={form.errors.why}><textarea id="stay-why" rows={3} maxLength={500} value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors('why'); }} /></Field>
                        {p.wards.length > 0 && <Chips label="Which ward would be right?" options={[['', 'Any ward'], ...p.wards.map((w) => [w.id, w.name] as [string, string])]} value={form.data.ward} onPick={(v) => form.setData('ward', v)} error={form.errors.ward} />}
                        <Button type="submit" className="min-h-14" disabled={form.processing || p.people.length === 0}>{who ? `Ask for a bed for ${who.name}` : 'Ask for a bed'}</Button>
                    </div>
                </Card>
            </form>
        </CentreShell>
    );
}
