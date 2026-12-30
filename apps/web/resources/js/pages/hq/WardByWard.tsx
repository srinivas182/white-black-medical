import { callFirst, hospitalNeeds, type HospitalRow } from '@bwm/domain/ward-plan';
import { BedDouble, Building2, CalendarDays, PhoneCall } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, BarList } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

const columns = [
    { title: 'Hospital', cell: (r: HospitalRow) => <span><b className="font-head text-lg break-words">{r.name}</b>{r.stale && <span className="block text-mute">Old numbers</span>}</span> },
    { title: 'Wards that work with it', cell: (r: HospitalRow) => <span className="block min-w-36"><b className="num">{r.live} of {r.wards}</b><span className="mt-1 flex h-3 overflow-hidden rounded-full bg-line" role="img" aria-label={`${r.live} work with it, ${r.pilot} try it, ${r.dated} have a day`}><span className="bg-k" style={{ width: `${(r.live / Math.max(1, r.wards)) * 100}%` }} /><span className="bg-k opacity-40" style={{ width: `${((r.pilot + r.dated) / Math.max(1, r.wards)) * 100}%` }} /></span></span> },
    { title: 'Next day', cell: (r: HospitalRow) => (r.next ? day(r.next) : 'None') },
    { title: 'Questions wait', cell: (r: HospitalRow) => String(r.open) },
    { title: 'Now', cell: (r: HospitalRow) => { const n = hospitalNeeds(r); return <Pill area={n ? 'store' : r.live === r.wards && r.wards > 0 ? 'money' : 'day'}>{n ?? (r.live === r.wards && r.wards > 0 ? 'All wards' : 'On its way')}</Pill>; } },
];

/** How far each hospital is. Numbers only, and no hospital is compared by speed. */
export default function WardByWard({ page: p, ...frame }: HqFrame & { page: { rows: HospitalRow[] } }) {
    const [most, setMost] = useState(30);
    const rows = callFirst(p.rows);
    const sum = (k: 'wards' | 'live' | 'pilot' | 'dated') => rows.reduce((n, r) => n + r[k], 0);
    const calls = rows.filter((r) => hospitalNeeds(r) !== null).length;
    const states = [{ name: 'Work with it', value: sum('live') }, { name: 'Try it', value: sum('pilot') }, { name: 'Have a day', value: sum('dated') }, { name: 'No day yet', value: sum('wards') - sum('live') - sum('pilot') - sum('dated') }];
    const next = rows.map((r) => r.next).filter((d): d is string => d !== null).sort()[0];
    return (
        <HqShell at="wards" title="Ward by ward" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{rows.length === 0 ? 'No hospital plans its wards yet' : calls === 0 ? 'No hospital needs a call' : calls === 1 ? 'One hospital needs a call' : `${calls} hospitals need a call`}</h2><p className="mt-1 text-lg">A hospital goes at its own speed. Call to help, never to push.</p><p className="mt-2 text-mute">Only numbers come to HQ: no name of a ward or a person, and no words.</p></section>
            <Tiles tiles={[
                { area: 'centres', icon: Building2, value: String(rows.length), label: 'Hospitals' }, { area: 'money', icon: BedDouble, value: String(sum('live')), label: 'Wards work with it', note: `Of ${sum('wards')}` },
                { area: 'day', icon: CalendarDays, value: next ? day(next).replace(/ \d{4}$/, '') : 'None', label: 'Next day of a ward' }, { area: 'store', icon: PhoneCall, value: String(calls), label: 'To call' },
            ]} />
            <Card title="Hospitals" note="Who needs a call stands on top, then by name" className="mt-4"><List rows={rows.slice(0, most)} id={(r) => r.id} caption="Hospitals and their wards" empty="No hospital has it yet." columns={columns} />{rows.length > most && <Button quiet className="mt-3 w-full" onClick={() => setMost(most + 30)}>Show more</Button>}</Card>
            <ChartCard title="All wards" note="Of all hospitals that plan here" first="State" labels={states.map((s) => s.name)} series={[{ name: 'Wards', values: states.map((s) => s.value) }]} className="mt-4"><BarList rows={states} /></ChartCard>
        </HqShell>
    );
}
