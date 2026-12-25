import type { DispenseList } from '@bwm/domain/shelf';
import { router } from '@inertiajs/react';
import { FileText, HandHelping, PackageCheck, PackageMinus } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { StatePill } from '@/kit/scripts';
import { Back, GiveCard } from '@/kit/shelf';
import { Button, Card } from '@/kit/ui';
import { Tiles } from '@/kit/Tiles';

export default function Dispensary({ list: l, ...frame }: CentreFrame & { list: DispenseList }) {
    const [find, setFind] = useState('');
    const rows = l.scripts.filter((s) => `${s.patient} ${s.number}`.toLowerCase().includes(find.trim().toLowerCase()));
    return (
        <CentreShell at="shelf" title="Give out medicine" frame={frame}>
            <Back />
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{l.gives.length > 0 ? `${l.gives.length} ready to hand out` : 'Choose a prescription'}</h2><p className="mt-1 text-lg">One person prepares it. Then somebody looks again and hands it out.</p></section>
            {!l.licence && <p data-area="day" className="mt-4 rounded-3xl bg-k-tint p-4"><b>You can prepare, not hand out.</b> For that you need an own licence that has not ended. Write it under Safety.</p>}
            <Tiles tiles={[{ area: 'support', icon: HandHelping, value: String(l.gives.length), label: 'Ready to hand out' }, { area: 'centres', icon: FileText, value: String(l.scripts.length), label: 'Open prescriptions' }, { area: 'money', icon: PackageCheck, value: String(l.today), label: 'Handed out today' }, { area: 'day', icon: PackageMinus, value: String(l.low), label: 'Medicines run out' }]} />
            {l.gives.length > 0 && <Card area="support" title="Look again and hand out" className="mt-4"><ul className="grid items-start gap-3 xl:grid-cols-2">{l.gives.map((g) => <GiveCard key={g.id} g={g} licence={l.licence} />)}</ul></Card>}
            <Card title="Open prescriptions" note="Patients can also take them to any pharmacy." className="mt-4">
                <input aria-label="Name or number" type="search" autoComplete="off" className="mb-4" value={find} onChange={(e) => setFind(e.target.value)} placeholder="Name or number" />
                <List rows={rows} id={(s) => s.id} caption="Open prescriptions" empty="No open prescription fits." columns={[{ title: 'Patient', cell: (s) => <b className="font-head break-words">{s.patient}</b> }, { title: 'Medicine', cell: (s) => <span className="break-words">{s.what}</span> }, { title: 'Written', cell: (s) => `${day(s.day)}, ${s.by}` }, { title: 'State', cell: (s) => <StatePill state={s.state} /> }, { title: '', right: true, cell: (s) => <Button quiet aria-label={`Prepare number ${s.number} for ${s.patient}`} onClick={() => router.visit(`/centre/shelf/give/${s.id}`)}>Prepare</Button> }]} />
            </Card>
        </CentreShell>
    );
}
