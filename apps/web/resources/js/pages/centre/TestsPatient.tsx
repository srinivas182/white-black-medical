import type { QuickOrder } from '@bwm/domain/inbox';
import { labRules, type LabPlace, type LabTest, type SampleRow } from '@bwm/domain/lab';
import type { WorkRow } from '@bwm/domain/lab-results';
import type { Beside } from '@bwm/domain/local-lab';
import type { SpecialPatient } from '@bwm/domain/specialists';
import { router } from '@inertiajs/react';
import { CircleAlert, Syringe } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { Letters } from '@/kit/results';
import { BesideCard } from '@/kit/localLab';
import { OrderForm } from '@/kit/orders';
import { NothingYet, StatePill, TubeWords, when } from '@/kit/lab';
import type { CentreFrame } from '@/kit/page';
import { PatientHero, small } from '@/kit/special';
import { Button, Card, Pill } from '@/kit/ui';

interface Order { id: string; number: number; at: string; reason: string; urgent: boolean; samples: SampleRow[] }
interface File { patient: SpecialPatient; unchecked: boolean; may: { order: boolean; take: boolean }; orders: Order[]; labs: LabPlace[]; tests: LabTest[]; quick?: QuickOrder | null; alike?: Record<string, string[]> | []; beside?: Beside[] }

/** So many results stand there at once. Else a doctor scrolls past a whole year to order something. */
const FIRST = 4;

export default function TestsPatient({ file: f, doubts, results, ...frame }: CentreFrame & { file: File; doubts: string[]; results: WorkRow[] }) {
    const [all, setAll] = useState(false);
    const wait = f.orders.flatMap((o) => o.samples).filter((s) => s.state === 'wait' || s.state === 'label').length;
    return (
        <CentreShell at="tests" title="Tests" frame={frame}>
            <PatientHero p={f.patient} text={wait ? `${wait} ${wait === 1 ? 'tube has' : 'tubes have'} to be taken.` : 'Nothing has to be taken now.'}>{wait > 0 && f.may.take && <Button icon={Syringe} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/tests/take/${f.patient.id}`)}>Take the samples</Button>}</PatientHero>
            {results.length > 0 && <Card area="money" title="Results" note="New ones first" className="mt-4"><Letters rows={all ? results : results.slice(0, FIRST)} name={false} />{!all && results.length > FIRST && <Button quiet className="mt-3 max-sm:w-full" onClick={() => setAll(true)}>All {results.length} results</Button>}</Card>}
            <BesideCard all={f.beside ?? []} />
            {f.may.order && (f.unchecked ? <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>First check who this is.</b> The label carries this name. Open the file of the patient.</p> : f.tests.length ? <Card area="money" title="Order tests" className="mt-4"><OrderForm f={{ ...f, inApp: f.patient.inApp }} doubts={doubts} /></Card> : <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>The list of tests is empty.</b> The owner, a practice manager or the laboratory fills it in under Tests.</p>)}
            <Card title="Orders" note={`A test within ${labRules.repeatDays} days asks for a second look`} className="mt-4">{f.orders.length ? <ul className="grid gap-3">{f.orders.map((o) => <li key={o.id} className="rounded-2xl border-[1.5px] border-line p-3.5">
                <p><b className="font-head text-lg">Order {o.number}</b> {o.urgent && <Pill area="support" icon={CircleAlert}>Urgent</Pill>}<span className="block text-mute break-words">{when(o.at)}, {o.samples[0]?.by}. {o.reason}</span></p>
                <ul className="mt-3 grid gap-2.5">{o.samples.map((s) => <li key={s.id} className="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-2.5"><TubeWords s={s} /><span className="flex items-center gap-2.5"><StatePill s={s} /><Button quiet className={small} aria-label={`Open ${s.tests.join(', ')}`} onClick={() => router.visit(`/centre/tests/samples/${s.id}`)}>Open</Button></span></li>)}</ul>
            </li>)}</ul> : <NothingYet>No tests yet.</NothingYet>}</Card>
        </CentreShell>
    );
}
