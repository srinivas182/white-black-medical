import { router } from '@inertiajs/react';
import { Clock, CreditCard, FileUp, HeartPulse, IdCard, Search, UserPlus, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { day, PatientForm } from '@/kit/PatientForm';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Line { id: string; number: number; name: string; birthDate: string; age: number; payer: string; phone: string | null; unchecked: boolean }
interface Numbers { all: number; week: number; medicalAid: number; noId: number; seconds: number | null; days: { labels: string[]; values: number[] } }

export default function Patients({ find, patients, numbers, medicalAids, ...frame }: CentreFrame & { find: string; patients: Line[]; numbers: Numbers; medicalAids: string[] }) {
    const [adding, setAdding] = useState(() => frame.can.register && new URLSearchParams(window.location.search).has('new'));
    const [typed, setTyped] = useState(find);
    const search = (text: string) => { setTyped(text); router.post('/centre/patients/find', { find: text }, { preserveState: true, preserveScroll: true }); };
    const start = () => { setAdding(true); window.scrollTo(0, 0); };

    if (adding) return <CentreShell at="patients" title="Patients" frame={frame}><PatientForm medicalAids={medicalAids} onBack={() => setAdding(false)} /></CentreShell>;
    return (
        <CentreShell at="patients" title="Patients" frame={frame}>
            <section className="hero grid gap-4 rounded-3xl p-5 lg:grid-cols-[1fr_auto] lg:items-end lg:p-7">
                <form role="search" onSubmit={(e: FormEvent) => { e.preventDefault(); search(typed); }}>
                    <h2 className="mb-3 text-3xl">Who is here?</h2>
                    <Field label="Name, phone, ID or file number" htmlFor="find">
                        <span className="flex gap-2"><input id="find" type="search" autoComplete="off" value={typed} onChange={(e) => setTyped(e.target.value)} placeholder="For example: Khumalo" /><Button quiet type="submit" icon={Search} aria-label="Find" className="shrink-0 !px-4" /></span>
                    </Field>
                </form>
                <div className="grid gap-2.5">{frame.can.register && <Button icon={UserPlus} className="max-lg:w-full" onClick={start}>Register a patient</Button>}{frame.can.bringIn && frame.new.includes('import') && <Button quiet icon={FileUp} className="max-lg:w-full" onClick={() => router.visit('/centre/import')}>Bring in a list</Button>}</div>
            </section>
            <Tiles tiles={[
                { area: 'store', icon: HeartPulse, value: String(numbers.all), label: 'Patients', note: `${numbers.week} new in 7 days` },
                { area: 'control', icon: Clock, value: numbers.seconds === null ? 'None yet' : `${numbers.seconds} s`, label: 'Time to register', note: 'The middle one. Aim: 60 s' },
                { area: 'support', icon: CreditCard, value: String(numbers.medicalAid), label: 'Medical aid', note: `${numbers.all - numbers.medicalAid} pay themselves` },
                { area: 'day', icon: IdCard, value: String(numbers.noId), label: 'Without ID', note: numbers.noId ? 'Ask at the next visit' : 'All complete' },
            ]} />
            <Card title={find ? `Found for "${find}"` : 'Newest patients'} className="mt-4" action={find ? <Button quiet icon={X} className="!min-h-11 !px-3 !text-base" onClick={() => search('')}>Clear</Button> : undefined}>
                <List rows={patients} id={(p) => p.id} caption="Patients" empty={find ? 'Nobody found. Check the spelling, or register a new patient.' : 'No patients yet. Register the first one.'} columns={[
                    { title: 'Name', cell: (p) => <span className="inline-flex flex-wrap items-center gap-2"><b className="font-head text-lg">{p.name}</b>{p.unchecked && <Pill area="day" icon={IdCard}>Check who this is</Pill>}</span> },
                    { title: 'Born', cell: (p) => `${day(p.birthDate)} (${p.age})` },
                    { title: 'File', cell: (p) => p.number },
                    { title: 'Phone', cell: (p) => p.phone ?? 'None' },
                    { title: 'Who pays', cell: (p) => (p.payer === 'medical_aid' ? <Pill area="support">Medical aid</Pill> : <Pill area="money">Patient</Pill>) },
                    { title: '', right: true, cell: (p) => <Button quiet className="!min-h-11" onClick={() => router.visit(`/centre/patients/${p.id}`)} aria-label={`Open the file of ${p.name}`}>Open</Button> },
                ]} />
                {patients.length === 20 && <p className="mt-3 text-mute">The first 20 are shown. Type more to find somebody.</p>}
            </Card>
            {numbers.all > 0 && (
                <div className="mt-4 grid gap-4 lg:grid-cols-2">
                    <ChartCard title="New patients" note="Per day, last 7 days" labels={numbers.days.labels} series={[{ name: 'Patients', values: numbers.days.values }]}><ColumnChart label="New patients per day" labels={numbers.days.labels} series={[{ name: 'Patients', values: numbers.days.values }]} /></ChartCard>
                    <Card title="Who pays" note="All patients of this centre"><BarList rows={[{ name: 'Patient', value: numbers.all - numbers.medicalAid }, { name: 'Medical aid', value: numbers.medicalAid }]} /></Card>
                </div>
            )}
        </CentreShell>
    );
}
