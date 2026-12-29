import { heldAll, standsWords, type AdmissionFile } from '@bwm/domain/admissions';
import { money } from '@bwm/domain/place';
import { router } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, HandCoins, PackageOpen, Printer, ShieldQuestion } from 'lucide-react';
import { BandCard, DepositCard, PermissionCard, ThingsCard } from '@/kit/admission';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Pill } from '@/kit/ui';

/** One person who is taken in: who it is, what is paid, and what we keep. */
export default function Admission({ admission: a, ...frame }: CentreFrame & { admission: AdmissionFile }) {
    const band = a.bands.find((b) => !b.ended);
    const here = a.things.filter((t) => !t.back).length;
    const pill = { comes: ['day', 'Comes'], here: ['centres', 'Is here'], gone: ['control', 'Has gone'], off: ['control', 'Called off'] }[a.state] as ['day', string];
    return (
        <CentreShell at="beds" title="Taking in" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/admissions')}>Everybody</Button>{a.stay && <Button quiet onClick={() => router.visit(`/centre/stays/${a.stay}`)}>Bed and stay</Button>}{a.plan && frame.new.includes('stay-ahead') && <Button quiet onClick={() => router.visit(`/centre/coming/${a.plan}`)}>What was prepared</Button>}{(a.money.length > 0 || a.things.length > 0) && <Button quiet icon={Printer} onClick={() => router.visit(`/centre/admissions/${a.id}/paper`)}>Paper for the patient</Button>}</div>
            <section className="hero rounded-3xl p-5 lg:p-7"><Pill area={pill[0]}>{pill[1]}</Pill><h2 className="mt-2 text-3xl break-words">{a.patient.name}</h2><p className="mt-1">File {a.patient.number}{a.number && `, stay ${a.number}`}</p><p>{a.state === 'comes' ? 'Comes on' : 'Since'} {day(a.day.slice(0, 10))}{a.day.slice(11) && `, ${a.day.slice(11)}`}</p></section>
            <Tiles tiles={[
                { area: 'support', icon: BadgeCheck, value: band ? (band.known ? 'Yes' : 'Not known') : 'No', label: 'Wears a band' }, { area: 'day', icon: ShieldQuestion, value: a.stands || a.aid ? standsWords(a.stands, !!a.aid).words : 'None', label: 'Medical aid' },
                { area: 'money', icon: HandCoins, value: money(heldAll(a.held)), label: 'Deposit here' }, { area: 'store', icon: PackageOpen, value: String(here), label: 'Things that we keep' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2"><div className="grid gap-4"><BandCard a={a} /><ThingsCard a={a} /></div><div className="grid gap-4"><PermissionCard a={a} /><DepositCard a={a} /></div></div>
        </CentreShell>
    );
}
