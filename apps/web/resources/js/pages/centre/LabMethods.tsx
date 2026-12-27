import { methodSays, type MethodsPage } from '@bwm/domain/lab-quality';
import { router } from '@inertiajs/react';
import { ArrowLeft, BookOpen, BookOpenCheck, CalendarClock, Plus, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { MethodForm } from '@/kit/labMethod';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** How each test is done here, and what this person still has to read. */
export default function LabMethods({ page: p, ...frame }: CentreFrame & { page: MethodsPage }) {
    const [add, setAdd] = useState(false);
    const mine = p.rows.filter((m) => m.number !== null && m.mustRead && !m.read);
    const over = p.rows.filter((m) => m.days !== null && m.days < 0).length;
    const missing = p.rows.reduce((s, m) => s + (m.number === null ? 0 : m.people - m.readers), 0);
    return (
        <CentreShell at={p.keep ? 'labQuality' : 'bench'} title="Methods" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(p.keep ? '/centre/lab-quality' : '/centre/bench')}>{p.keep ? 'Lab quality' : 'Laboratory'}</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{mine.length ? `${mine.length} ${mine.length === 1 ? 'method' : 'methods'} for you to read` : 'You have read everything'}</h2><p className="mt-1 text-lg">How each test is done in this laboratory. One person writes, another one approves.</p></div>
                {mine[0] ? <Button icon={BookOpen} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/lab-quality/methods/${mine[0]!.id}`)}>Read {mine[0].name}</Button> : p.keep && !add && <Button icon={Plus} className="max-sm:w-full" onClick={() => setAdd(true)}>New method</Button>}</section>
            <Tiles tiles={[{ area: 'centres', icon: BookOpenCheck, value: String(p.rows.filter((m) => m.number !== null).length), label: 'Methods that count' }, { area: 'day', icon: BookOpen, value: String(mine.length), label: 'For you to read' }, { area: 'support', icon: CalendarClock, value: String(over), label: 'Last day has passed' }, { area: 'control', icon: UsersRound, value: String(missing), label: 'Still to be read', note: 'People and methods' }]} />
            {add && <Card area="setup" title="New method" note="Write your own. We deliver none, and copy no standard" className="mt-4"><MethodForm start={{ id: null, name: '', tests: [], words: '', pdf: null, next: false, changed: '' }} tests={p.tests} onDone={() => setAdd(false)} /></Card>}
            {p.keep && p.without.length > 0 && <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>Tests without a method:</b> {p.without.join(', ')}.</p>}
            <Card title="All methods" note="Nobody is stopped from working. You see it, and you decide" className="mt-4" action={p.keep && mine.length > 0 && !add ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setAdd(true)}>New</Button> : undefined}>
                <List rows={[...mine, ...p.rows.filter((m) => !mine.includes(m))]} id={(m) => m.id} caption="Methods" empty="No method is here yet." columns={[
                    { title: 'Method', cell: (m) => <span><b className="font-head text-lg break-words">{m.name}</b><span className="block break-words text-mute">{m.tests.length ? m.tests.join(', ') : 'Whole laboratory'}</span></span> },
                    { title: 'Now', cell: (m) => { const s = methodSays(m, p.keep); return <Pill area={s.area}>{s.words}</Pill>; } },
                    { title: 'Version', right: true, cell: (m) => m.number ?? 'None' },
                    { title: 'Counts until', cell: (m) => (m.until ? day(m.until) : '') },
                    { title: 'Read by', right: true, cell: (m) => (m.number === null ? '' : `${m.readers} of ${m.people}`) },
                    { title: '', right: true, cell: (m) => <Button quiet className={small} aria-label={`Open ${m.name}`} onClick={() => router.visit(`/centre/lab-quality/methods/${m.id}`)}>Open</Button> },
                ]} />
            </Card>
        </CentreShell>
    );
}
