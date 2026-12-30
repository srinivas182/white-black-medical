import type { PackageLine, PackageOffer } from '@bwm/domain/package';
import { router } from '@inertiajs/react';
import { Ambulance, IdCard, ArrowLeft, Baby, BookHeart, Bug, CalendarHeart, CalendarPlus, ClipboardCheck, Dumbbell, Glasses, Files, HeartPulse, ListPlus, LockKeyhole, MapPinned, MessageSquareWarning, NotebookPen, Pencil, ReceiptText, ScanLine, ShieldAlert, Smartphone, Smile, TestTubes, Waypoints } from 'lucide-react';
import { useState } from 'react';
import { BillList, type BillLine } from '@/kit/BillList';
import { VisitList, type VisitLine } from '@/kit/VisitList';
import { ActivityLines, type Line } from '@/kit/ActivityLines';
import { CentreShell } from '@/kit/CentreShell';
import { PatientPackages } from '@/kit/packages';
import type { CentreFrame } from '@/kit/page';
import { AppCode, WhoIsThis, type Check } from '@/kit/WhoIsThis';
import { day, idKinds, PatientForm, sexes, type PatientFile } from '@/kit/PatientForm';
import { HasDied, type DiedCard } from '@/kit/died';
import { cardLooks } from '@/kit/special';
import { Button, Card, IconBox, Pill } from '@/kit/ui';

export default function Patient({ patient: p, medicalAids, bills, visits, check, code, packages, specialists, apart, died, mayTell, ...frame }: CentreFrame & { died: DiedCard | null; mayTell: boolean; /** Null: does not look after infections here. */ apart: string[] | null; specialists: { key: 'teeth' | 'eyes' | 'therapy' | 'lab' | 'counsel' | 'births' | 'rounds'; title: string; words: string; path: string }[]; packages: { mine: PackageLine[]; offers: PackageOffer[] } | null; check: Check | null; code: string | null; bills: BillLine[] | null; visits: VisitLine[] | null; patient: PatientFile & { looks: Line[]; unchecked: boolean }; medicalAids: string[] }) {
    const [changing, setChanging] = useState(false);
    const aid = p.medicalAid;
    const rows: [string, string][] = [
        ['Birth date', `${day(p.birthDate)}, ${p.age} years old`],
        ['Sex', sexes[p.sex as keyof typeof sexes] ?? p.sex],
        [p.idKind === 'none' ? 'ID' : (idKinds()[p.idKind] ?? 'ID'), p.idNumber ?? (p.unchecked ? 'Not checked yet' : 'Not given yet')],
        ['Phone', p.phone ?? 'None'],
        ['Reminders', p.messages ? { yes: 'Yes', no: 'No', stop: 'Wrote STOP, gets no messages' }[p.messages] : 'Not asked yet'],
        ...(aid ? [['Medical aid', [aid.scheme, aid.plan].filter(Boolean).join(', ')], ['Member number', aid.member], ['Dependant code', aid.dependant || 'Not given']] as [string, string][] : []),
        ['Patient since', p.since], ...(p.oldNumber ? [['Old file number', p.oldNumber] as [string, string]] : []),
        ['In the app of the patient', p.app ? 'Yes' : 'No'],
    ];
    return (
        <CentreShell at="patients" title="Patients" frame={frame}>
            {changing ? <PatientForm patient={p} medicalAids={medicalAids} onBack={() => setChanging(false)} /> : (
                <>
                    <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                        <div className="min-w-60 flex-1">
                            <h2 className="text-3xl break-words">{p.name}</h2>
                            <p className="mt-1 text-lg">Born {day(p.birthDate)}, file {p.number}</p>
                            <p className="mt-2"><Pill area={aid ? 'support' : 'money'}>{aid ? 'Medical aid' : 'Patient pays'}</Pill></p>
                        </div>
                        <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto">
                            <Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/patients')}>All patients</Button>
                            {frame.can.register && <Button quiet icon={Pencil} onClick={() => setChanging(true)}>Correct</Button>}
                            {frame.can.makeBills && <Button quiet icon={ReceiptText} onClick={() => router.visit(`/centre/patients/${p.id}/bill`)}>Make a bill</Button>}
                            {aid && frame.can.makeBills && frame.claims != null && <Button quiet icon={IdCard} onClick={() => router.visit(`/centre/claims/patients/${p.id}`)}>Medical aid</Button>}
                            {frame.can.localPapers && frame.new.includes('country-rules') && !p.unchecked && <Button quiet icon={Files} onClick={() => router.visit(`/centre/patients/${p.id}/local-papers`)}>Papers of the country</Button>}
                            {frame.can.notes && <Button quiet icon={NotebookPen} onClick={() => router.visit(`/centre/patients/${p.id}/story`)}>Story and notes</Button>}
                            {frame.ambulances != null && p.birthDate && <Button quiet icon={Ambulance} onClick={() => router.visit(`/centre/ambulances/new?file=${p.number}`)}>Ask for an ambulance</Button>}
                            <Button quiet icon={MessageSquareWarning} onClick={() => router.visit(`/centre/safety/report?patient=${p.id}`)}>Something went wrong</Button>
                            {frame.can.care && <Button quiet icon={HeartPulse} onClick={() => router.visit(`/centre/patients/${p.id}/care`)}>Vitals and treatment</Button>}
                            {frame.can.care && !p.unchecked && <Button quiet icon={BookHeart} onClick={() => router.visit(`/centre/patients/${p.id}/passport`)}>Health passport</Button>}
                            {frame.can.register && frame.new.includes('exchange') && !p.unchecked && <Button quiet icon={Waypoints} onClick={() => router.visit(`/centre/exchange/patients/${p.id}`)}>Other systems</Button>}
                            {frame.can.care && frame.new.includes('programmes') && <Button quiet icon={CalendarHeart} onClick={() => router.visit(`/centre/programmes/new/${p.id}`)}>Care programmes</Button>}
                            {apart && <Button quiet icon={Bug} onClick={() => router.visit(`/centre/infections?patient=${p.id}`)}>Infection</Button>}
                            {frame.can.queue && !died && <Button quiet icon={ListPlus} onClick={() => router.visit(`/centre/patients/${p.id}/walk-in`)}>Is here now</Button>}
                            {frame.can.book && !died && <Button icon={CalendarPlus} onClick={() => router.visit(`/centre/patients/${p.id}/visit`)}>Book a visit</Button>}
                        </div>
                    </section>
                    {(died || mayTell) && <HasDied id={p.id} name={p.name} birthDate={p.birthDate} died={died} may={mayTell} />}
                    {!!apart?.length && <p role="note" className="mt-4 flex flex-wrap items-center gap-3 rounded-3xl border-2 border-warn bg-[#fffaf0] p-4"><ShieldAlert size={24} aria-hidden className="shrink-0" /><span className="min-w-52 flex-1 break-words"><b className="block font-head text-lg">Keep apart from other patients</b>{apart.join(', ')}. Wear what your centre wears for it, and do not say it aloud at the desk.</span></p>}
                    {check && <WhoIsThis patient={p} check={check} />}
                    {code && <AppCode code={code} name={p.name} />}
                    {specialists.length > 0 && <Card title="Tests and specialists" className="mt-4"><ul className="grid gap-2.5 md:grid-cols-2 xl:grid-cols-4">{specialists.map((s) => <li key={s.key} data-area={cardLooks[s.key]}><button type="button" onClick={() => router.visit(s.path)} className="flex h-full w-full items-center gap-3 rounded-2xl bg-k-tint p-3.5 text-left"><IconBox icon={{ teeth: Smile, eyes: Glasses, therapy: Dumbbell, lab: TestTubes, imaging: ScanLine, counsel: LockKeyhole, births: Baby, rounds: MapPinned }[s.key] ?? ClipboardCheck} /><span className="min-w-0"><b className="block font-head text-lg">{s.title}</b><span className="break-words">{s.words}</span></span></button></li>)}</ul></Card>}
                    {visits && <Card title="Visits" className="mt-4"><VisitList visits={visits} show="day" empty="No visits yet." /></Card>}
                    {packages && <PatientPackages patient={p.id} name={p.name} {...packages} maySell={frame.can.makeBills} />}
                    {bills && <Card title="Bills" className="mt-4"><BillList bills={bills} withPatient={false} empty="No bills yet." /></Card>}
                    <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                        <Card title="Details">
                            <dl className="grid gap-2.5">{rows.map(([k, v]) => <div key={k} className="flex flex-wrap justify-between gap-x-4 border-b border-line pb-2.5 last:border-0 last:pb-0"><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}</dl>
                            {frame.can.register && !p.unchecked && <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet icon={Smartphone} onClick={() => router.post(`/centre/patients/${p.id}/code`, {}, { onSuccess: () => window.scrollTo(0, 0) })}>Show in the app of the patient</Button>{p.app && <Button quiet onClick={() => router.delete(`/centre/patients/${p.id}/app`)}>Take out of the app</Button>}</div>}
                        </Card>
                        <Card title="Who looked at this file" note="Each person who opens it is written down"><ActivityLines lines={p.looks} /></Card>
                    </div>
                </>
            )}
        </CentreShell>
    );
}
