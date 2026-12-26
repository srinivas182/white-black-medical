import type { CounselBoard as Board, CounselRow } from '@bwm/domain/people-care';
import { router } from '@inertiajs/react';
import { HeartHandshake, LockKeyhole, LockKeyholeOpen, MessagesSquare, PhoneCall, Search, Users } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { day } from '@/kit/money';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

export default function CounselBoard({ board: b, may, open, ...frame }: CentreFrame & { board: Board; may: boolean; open: boolean }) {
    const n = b.numbers;
    const series = [{ name: 'Talks', values: b.months.values }];
    return (
        <CentreShell at="counsel" title="Private talks" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.late ? `${n.late} ${n.late === 1 ? 'person waits' : 'people wait'} for your call` : 'Nobody waits for a call'}</h2><p className="mt-1 text-lg">The notes have an extra lock. Here stand only names and days.</p></div>
                {open ? <Button quiet icon={LockKeyhole} className="max-sm:w-full" onClick={() => router.post('/centre/counsel/close')}>Lock the notes now</Button> : <Pill area="support" icon={LockKeyhole}>Notes are locked</Pill>}
                {may && <Button icon={Search} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/patients')}>Find a patient</Button>}
            </section>
            <Tiles tiles={[
                { area: 'store', icon: PhoneCall, value: String(n.late), label: 'To call', note: 'The day has come' }, { area: 'support', icon: Users, value: String(n.on), label: 'People now' },
                { area: 'money', icon: HeartHandshake, value: String(n.plans), label: 'With a safety plan' }, { area: 'centres', icon: MessagesSquare, value: String(n.month), label: 'Talks this month' },
            ]} />
            <Card title="People" className="mt-4">
                <List<CounselRow> rows={b.rows} id={(r) => r.id} caption="People" empty="Nobody now. Find a patient, open Counsellor, and begin." columns={[
                    { title: 'Patient', cell: (r) => <span><b className="font-head text-lg break-words">{r.patient}</b><span className="block text-mute">File {r.number}{r.phone && `, ${r.phone}`}{!r.mine && `. ${r.with} let you read`}</span></span> },
                    { title: 'Next contact', cell: (r) => (r.next ? <Pill area={r.late ? 'store' : 'money'}>{r.late ? `Since ${day(r.next)}` : day(r.next)}</Pill> : <Pill area="setup">No day set</Pill>) },
                    { title: 'Safety plan', cell: (r) => (r.plan ? 'Yes' : <span className="text-mute">None</span>) },
                    { title: 'Talks', cell: (r) => `${r.talks}${r.last ? `, last ${day(r.last)}` : ''}` },
                    { title: '', right: true, cell: (r) => <Button quiet icon={open ? LockKeyholeOpen : LockKeyhole} className={small} aria-label={`Open ${r.patient}`} onClick={() => router.visit(`/centre/counsel/${r.id}`)}>Open</Button> },
                ]} />
            </Card>
            <div className="mt-4"><ChartCard title="Talks per month" note="Only the number" first="Month" labels={b.months.labels} series={series}><ColumnChart label="Talks per month" labels={b.months.labels} series={series} /></ChartCard></div>
        </CentreShell>
    );
}
