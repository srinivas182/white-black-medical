import { firstTicks, inOrder, kindWords, wayWords, whatWords, type ExchangeKind, type PatientSystems, type SystemForMe } from '@bwm/domain/exchange';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, X } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { Kinds } from '@/kit/exchange';
import { when } from '@/kit/lab';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, wrong } from '@/kit/special';
import { Button, Card, Pill } from '@/kit/ui';

function One({ s, id }: { s: SystemForMe; id: string }) {
    const form = useForm<{ kinds: ExchangeKind[]; way: 'paper' | 'here' | '' }>({ kinds: firstTicks(s.offers), way: '' });
    return (
        <Card title={s.name} note={`${s.company}. Until ${day(s.until)}`} action={<Pill area={s.yes ? 'money' : s.state === 'on' ? 'day' : 'control'}>{s.yes ? 'Said yes' : s.state === 'on' ? 'No yes' : 'Closed'}</Pill>}>
            {s.yes ? <div className="grid gap-3"><p><b>May read:</b> {s.yes.kinds.map((k) => kindWords[k].title).join(', ')}. {wayWords[s.yes.way]}, {when(s.yes.at)}.</p><Button icon={X} className="sm:justify-self-start" onClick={() => router.post(`/centre/exchange/patients/${id}/${s.id}/no`, {}, { preserveScroll: true })}>The patient wants to stop it</Button></div>
                : s.state === 'on' && <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/exchange/patients/${id}/${s.id}/yes`, { preserveScroll: true }); }}>
                    <p className="rounded-2xl bg-k-tint p-3.5"><b>Say to the patient:</b> "{s.company} would like to read about you. {s.why} You choose what. A no is fine, and you can stop it at any time. What they have read stays with them."</p>
                    <Kinds label="The patient says yes to" offers={s.offers} value={form.data.kinds} onChange={(k) => { form.setData('kinds', k); form.clearErrors(); }} />{wrong(form.errors.kinds)}
                    <Chips label="How did the patient say it?" options={[['paper', wayWords.paper], ['here', wayWords.here]]} value={form.data.way} onPick={(way) => { form.setData('way', way); form.clearErrors('way'); }} error={form.errors.way} />
                    <Button type="submit" icon={Check} className="min-h-14 sm:justify-self-start" disabled={form.processing}>The patient said yes</Button></form>}
            {s.reads.length > 0 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold">What they have read ({s.reads.length})</summary><ul>{s.reads.map((r) => <li key={r.id} className="border-b border-line py-1.5 last:border-0">{whatWords[r.what]}, {when(r.at)}</li>)}</ul></details>}
        </Card>
    );
}

/** At the desk: a patient without a phone says yes or stop here. */
export default function ExchangePatient({ page: p, ...frame }: CentreFrame & { page: PatientSystems }) {
    return (
        <CentreShell at="patients" title="Other systems" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/patients/${p.patient.id}`)}>File of the patient</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{p.patient.name}</h2><p className="mt-1 text-lg">{p.patient.young ? 'From 12 to 17 years nothing goes to another system.' : p.patient.unchecked ? 'First look at the ID. Until then nothing goes out.' : 'Which other systems may read about this person?'}</p></section>
            {!p.patient.young && !p.patient.unchecked && <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">{inOrder(p.systems).map((s) => <One key={`${s.id}${s.yes?.at}`} s={s} id={p.patient.id} />)}{p.systems.length === 0 && <Card title="No other system"><p>The owner lets one in under Settings.</p></Card>}</div>}
        </CentreShell>
    );
}
