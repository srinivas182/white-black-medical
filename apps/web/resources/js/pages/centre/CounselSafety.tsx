import { helpLines, type SafetyPlan } from '@bwm/domain/people-care';
import type { SpecialPatient } from '@bwm/domain/specialists';
import { Phone, Printer } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import type { CentreFrame } from '@/kit/page';
import { PatientHero } from '@/kit/special';
import { Button, Card } from '@/kit/ui';
import { PlanWords } from './Counsel';

/** What the care team may read. The notes stay locked. */
export default function CounselSafety({ patient: p, plan, emergency, ...frame }: CentreFrame & { patient: SpecialPatient; plan: SafetyPlan | null; emergency: { title: string; number: string }[] }) {
    return (
        <CentreShell at="patients" title="Safety plan" frame={frame}>
            <PatientHero p={p} text={plan ? 'There is a safety plan for you to read.' : 'No safety plan is shared with you. The notes of the counsellor are locked.'} >{plan && <Button quiet icon={Printer} className="print:hidden max-sm:w-full" onClick={() => window.print()}>Print it for the patient</Button>}</PatientHero>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {plan && <Card title="The plan"><PlanWords p={plan} />{plan.because && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3 break-words print:hidden">Shared without a yes of the patient. {plan.because}</p>}</Card>}
                <Card title="Somebody is in danger now?" note="Do not leave the person alone. Call first, write later">
                    <ul className="grid gap-2">{[...emergency, ...helpLines].map((l) => <li key={l.number}><a href={`tel:${l.number.replace(/\s/g, '')}`} className="flex min-h-12 flex-wrap items-center gap-2.5 rounded-2xl bg-[#fde7ea] px-3.5 py-2 font-semibold underline"><Phone size={20} aria-hidden />{l.title}<span className="num">{l.number}</span></a></li>)}</ul>
                </Card>
            </div>
        </CentreShell>
    );
}
