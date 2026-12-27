import type { PoliciesPage } from '@bwm/domain/checks';
import { methodSays } from '@bwm/domain/lab-quality';
import { router } from '@inertiajs/react';
import { ArrowLeft, BellRing, BookOpen, BookOpenCheck, CalendarClock, Plus, UsersRound } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList } from '@/kit/charts';
import { MethodForm } from '@/kit/labMethod';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** The rules of the centre, and what this person still has to read. */
export default function Policies({ page: p, ...frame }: CentreFrame & { page: PoliciesPage }) {
    const [add, setAdd] = useState(false);
    const [asking, setAsking] = useState(false);
    const counted = p.rows.filter((r) => r.number !== null);
    const mine = counted.filter((r) => r.mustRead && !r.read);
    const open = (id: string) => router.visit(`/centre/checks/policies/${id}`);
    return (
        <CentreShell at="quality" title="Policies" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/quality')}>Quality</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{mine.length ? `${mine.length} ${mine.length === 1 ? 'policy' : 'policies'} for you to read` : counted.length ? 'You have read everything' : 'No policy counts yet'}</h2><p className="mt-1 text-lg">How we work here. One person writes, another one approves, and everybody confirms.</p></div>
                {mine[0] ? <Button icon={BookOpen} className="min-h-14 max-sm:w-full" onClick={() => open(mine[0]!.id)}>Read {mine[0].name}</Button> : p.lead && !add && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdd(true)}>New policy</Button>}</section>
            <Tiles tiles={[{ area: 'centres', icon: BookOpenCheck, value: String(counted.length), label: 'Policies that count' }, { area: 'day', icon: BookOpen, value: String(mine.length), label: 'For you to read' }, { area: 'support', icon: CalendarClock, value: String(counted.filter((r) => r.days !== null && r.days < 0).length), label: 'Last day has passed' }, { area: 'control', icon: UsersRound, value: String(counted.reduce((s, r) => s + r.people - r.readers, 0)), label: 'Still to be read', note: 'People and policies' }]} />
            {add && <Card area="setup" title="New policy" note="Write your own, or add your PDF. We deliver none, and copy no standard" className="mt-4"><MethodForm kind="policy" start={{ id: null, name: '', tests: [], words: '', pdf: null, next: false, changed: '' }} tests={p.allRoles} onDone={() => setAdd(false)} /></Card>}
            <div className={`mt-4 grid items-start gap-4 ${p.lead && counted.length ? 'xl:grid-cols-[1.8fr_1fr]' : ''}`}>
                <Card title="All policies" action={p.lead && mine.length > 0 && !add ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setAdd(true)}>New policy</Button> : undefined}>
                    <List rows={[...mine, ...p.rows.filter((r) => !mine.includes(r))]} id={(r) => r.id} caption="Policies" empty={p.lead ? 'No policy is here yet. Begin with the one that people ask about most.' : 'No policy is here yet.'} columns={[
                        { title: 'Policy', cell: (r) => <span><b className="font-head text-lg break-words">{r.name}</b><span className="block break-words text-mute">{r.roles.length ? r.roles.join(', ') : 'Everybody'}</span></span> },
                        { title: 'Now', cell: (r) => { const s = methodSays(r, p.lead); return <Pill area={s.area}>{s.words}</Pill>; } },
                        { title: 'Counts until', cell: (r) => (r.until ? day(r.until) : '') },
                        { title: 'Read by', right: true, cell: (r) => (r.number === null ? '' : `${r.readers} of ${r.people}`) },
                        { title: '', right: true, cell: (r) => <Button quiet className={small} aria-label={`Open ${r.name}`} onClick={() => open(r.id)}>Open</Button> },
                    ]} />
                </Card>
                {p.lead && counted.length > 0 && <Card title="Who has read" note="Percent of the people who have to">
                    <BarList max={100} format={(v) => `${v}%`} rows={counted.map((r) => ({ name: r.name, value: r.people ? Math.round((100 * r.readers) / r.people) : 100 })).sort((a, b) => a.value - b.value)} />
                    {p.missing > 0 && (asking ? <div className="mt-4 grid gap-3 rounded-2xl bg-k-tint p-3.5"><p>{p.missing} {p.missing === 1 ? 'colleague gets' : 'colleagues get'} a message, at most one in three days. It says only that there is something to read.</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setAsking(false)}>Back</Button><Button icon={BellRing} onClick={() => router.post('/centre/checks/policies/ask', {}, { onFinish: () => setAsking(false) })}>Send it</Button></div></div>
                        : <Button quiet icon={BellRing} className="mt-4 w-full" onClick={() => setAsking(true)}>Remind who has not read</Button>)}
                </Card>}
            </div>
        </CentreShell>
    );
}
