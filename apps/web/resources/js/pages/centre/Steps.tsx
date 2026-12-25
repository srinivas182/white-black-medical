import { parts, waited, type BoardRow, type Part } from '@bwm/domain/way';
import { router } from '@inertiajs/react';
import { ClockAlert, Footprints, ListChecks, Plus, ShieldAlert, SkipForward, Timer, Users } from 'lucide-react';
import { useEffect, useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

type Bars = { name: string; value: number; note?: string }[];
interface Props extends CentreFrame {
    rows: BoardRow[]; mayBuild: boolean; asked: number; any: boolean;
    ways: { id: string; name: string; live: boolean; open: 'draft' | 'asked' | null; steps: number; for: string }[];
    numbers: { visits: number; middle: number | null; skipped: number; safety: number; slow: Bars; left: Bars; days: { labels: string[]; values: number[] } } | null;
}

function Row({ r }: { r: BoardRow }) {
    return (
        <li>
            <button type="button" onClick={() => router.visit(`/centre/visits/${r.visit}/steps`)} aria-label={`Open the steps of ${r.patient}`} className={`grid w-full gap-2 rounded-2xl border-[1.5px] bg-white p-3.5 text-left hover:border-k-light ${r.late || r.urgent ? 'border-bad' : 'border-line'}`}>
                <span className="flex items-start justify-between gap-3"><b className="min-w-0 font-head text-lg break-words">{r.patient}</b><span className={`num shrink-0 text-lg ${r.late ? 'text-bad' : ''}`}>{waited(r.minutes)}</span></span>
                <span className="break-words"><b>{r.next}</b><span className="block text-mute">{r.who}. {r.service}</span></span>
                <span className="flex flex-wrap gap-1.5">{r.urgent && <Pill area="store" icon={ShieldAlert}>Cannot wait</Pill>}{r.late && <Pill area="store" icon={ClockAlert}>Over {r.limit} min</Pill>}{r.mine && <Pill area="money">Your turn</Pill>}{!r.today && <Pill area="day">From yesterday</Pill>}</span>
                <span className="flex gap-1" aria-hidden>{Array.from({ length: r.of }, (_, i) => <span key={i} className={`h-1.5 flex-1 rounded-full ${i < r.done ? 'bg-k' : 'bg-line'}`} />)}</span>
            </button>
        </li>
    );
}

export default function StepsBoard({ rows, mayBuild, ways, asked, numbers: n, any, ...frame }: Props) {
    const [mine, setMine] = useState(false);
    const late = rows.filter((r) => r.late).length;
    const shown = mine ? rows.filter((r) => r.mine) : rows;
    const waiting = ways.find((w) => w.open === 'asked');
    // Somebody looks at this board from across the room.
    useEffect(() => { const t = setInterval(() => { if (!document.hidden) router.reload({ only: ['rows'] }); }, 20_000); return () => clearInterval(t); }, []);
    return (
        <CentreShell at="steps" title="Steps" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{!any ? 'Nobody forgets a step' : rows.length === 0 ? 'Nobody waits for a step' : `${rows.length} ${rows.length === 1 ? 'person is' : 'people are'} on the way`}</h2><p className="mt-1 text-lg">{!any ? 'Build the way of a patient, from the door to going home.' : late > 0 ? `${late} ${late === 1 ? 'waits' : 'wait'} longer than planned.` : 'Everybody is in time.'}</p></div>
                {mayBuild && (asked > 0 && waiting ? <Button icon={ListChecks} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/steps/${waiting.id}`)}>Look at the change</Button> : !any && ways.length === 0 && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/steps/new')}>Build a way</Button>)}
            </section>
            {n && <Tiles tiles={[
                { area: 'centres', icon: Users, value: String(rows.length), label: 'On the way now' }, { area: 'store', icon: ClockAlert, value: String(late), label: 'Longer than planned' },
                { area: 'day', icon: Timer, value: n.middle === null ? 'None yet' : waited(n.middle), label: 'From door to done', note: 'Half of all visits are faster, 30 days' }, { area: 'control', icon: SkipForward, value: String(n.skipped), label: 'Steps left out', note: n.safety > 0 ? `${n.safety} of them for safety` : 'In 30 days' },
            ]} />}
            {rows.length > 0 && <div className="mt-4 flex flex-wrap gap-2" role="group" aria-label="Whose turn">{([['Everybody', false], ['My turn', true]] as const).map(([t, on]) => <button key={t} type="button" aria-pressed={mine === on} onClick={() => setMine(on)} className={`min-h-11 rounded-full px-4 font-semibold ${mine === on ? 'bg-ink text-white' : 'border-[1.5px] border-line bg-white'}`}>{t}{on && ` (${rows.filter((r) => r.mine).length})`}</button>)}</div>}
            {any && <div className="mt-4 grid items-start gap-4 lg:grid-cols-3">{parts.map((p) => {
                const list = shown.filter((r) => r.part === (p.key as Part));
                return <Card key={p.key} area={p.area} title={`${p.title}: ${list.length}`} className={list.length === 0 ? 'max-lg:hidden' : ''}>{list.length === 0 ? <p className="text-mute">Nobody.</p> : <ul className="grid gap-2.5">{list.map((r) => <Row key={r.visit} r={r} />)}</ul>}</Card>;
            })}</div>}
            {any && rows.length === 0 && <p className="mt-4 rounded-3xl bg-k-tint p-4 sm:p-5 lg:hidden">Who arrives next stands here.</p>}
            {n && any && <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <ChartCard title="Where people wait" note="Middle time until the step is done, 30 days" first="Step" labels={n.slow.map((r) => r.name)} series={[{ name: 'Minutes', values: n.slow.map((r) => r.value) }]}>{n.slow.length === 0 ? <p>Nothing yet.</p> : <BarList rows={n.slow} format={(v) => `${v} min`} />}</ChartCard>
                <ChartCard title="Visits with steps" note="14 days" labels={n.days.labels} series={[{ name: 'Visits', values: n.days.values }]}><ColumnChart label="Visits with steps per day" labels={n.days.labels} series={[{ name: 'Visits', values: n.days.values }]} /></ChartCard>
                {n.left.length > 0 && <ChartCard title="Left out" note="How often, 30 days. Ask why, not who" first="Step" labels={n.left.map((r) => r.name)} series={[{ name: 'Times', values: n.left.map((r) => r.value) }]}><BarList rows={n.left} /></ChartCard>}
            </div>}
            {mayBuild && (ways.length > 0 || any) && <Card title="Your ways" note="A change counts for who arrives after it." className="mt-4" action={<Button quiet icon={Plus} className="!min-h-11 !px-4 whitespace-nowrap" onClick={() => router.visit('/centre/steps/new')}>New way</Button>}>
                <ul className="grid gap-2.5">{ways.map((w) => <li key={w.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><Footprints size={24} className="shrink-0 text-k-ink max-sm:hidden" aria-hidden /><span className="min-w-40 flex-1"><b className="font-head text-lg break-words">{w.name}</b><span className="block break-words text-mute">{w.for}. {w.steps} steps</span></span><span className="flex flex-wrap gap-1.5"><Pill area={w.live ? 'money' : 'control'}>{w.live ? 'In use' : 'Not in use'}</Pill>{w.open && <Pill area="day">{w.open === 'asked' ? 'Owner is asked' : 'Draft'}</Pill>}</span><Button quiet className="!min-h-11" aria-label={`Change ${w.name}`} onClick={() => router.visit(`/centre/steps/${w.id}`)}>Change</Button></li>)}</ul>
            </Card>}
            {!mayBuild && !any && <p className="mt-4 rounded-3xl bg-k-tint p-4 sm:p-5">The owner or the practice manager builds the steps.</p>}
        </CentreShell>
    );
}
