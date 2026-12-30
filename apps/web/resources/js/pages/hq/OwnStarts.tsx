import { funnel, minutesSay, startSays, type OwnStartRow, type OwnStartsPage } from '@bwm/domain/own-start';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, DoorClosed, DoorOpen, Hourglass, Rocket, SearchCheck, Timer } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Rules({ p, onDone }: { p: OwnStartsPage; onDone: () => void }) {
    const form = useForm({ open: p.rules.open, free: String(p.rules.freeDays), keep: String(p.rules.keepDays), day: String(p.rules.perDay) });
    const e = form.errors as Record<string, string | undefined>;
    const box = (key: 'free' | 'keep' | 'day', label: string, unit: string) => <Field label={label} unit={unit} htmlFor={`r-${key}`} error={e[key]}><input id={`r-${key}`} inputMode="numeric" maxLength={4} className="sm:!w-40" value={form.data[key]} onChange={(x) => { form.setData(key, x.target.value.replace(/\D/g, '')); form.clearErrors(key); }} /></Field>;
    return (
        <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post('/hq/own-starts/rules', { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.open} onChange={(x) => form.setData('open', x.target.checked)} className="!size-6 !min-h-0 shrink-0" />Doctors who work alone may begin at once</label>
            <div className="grid gap-4 sm:grid-cols-3">{box('free', 'Free days', 'after we open a practice')}{box('keep', 'Keep an unfinished start', 'days')}{box('day', 'May begin on one day', 'at most')}</div>
            <p className="text-mute">Our free days of 30 are only a beginning. The owner of the platform decides them. Who is open already keeps what was promised.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Save</Button></div>
        </form>
    );
}

export default function OwnStarts({ page: p, ...frame }: HqFrame & { page: OwnStartsPage }) {
    const [edit, setEdit] = useState(false);
    const [all, setAll] = useState(false);
    const n = p.numbers;
    const calls = p.rows.filter((r) => ['check', 'leaves', 'silent'].includes(r.state) || (r.state === 'sets' && r.quiet >= 3));
    const rows = all ? p.rows : calls;
    const series = [{ name: 'Began', values: p.weeks.began }, { name: 'Opened by us', values: p.weeks.opened }];
    return (
        <HqShell at="requests" title="Doctors who begin alone" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/requests')}>Requests</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{p.closed ? 'Nobody can begin alone now' : calls.length ? `${calls.length} ${calls.length === 1 ? 'doctor waits' : 'doctors wait'} for us` : 'Nobody waits for us'}</h2><p className="mt-1 max-w-[62ch] text-lg">{p.closed && p.rules.open ? p.closed : 'They set up and practise at once. Real patients come only after one of us has looked up doctor and practice.'}</p></div><Pill area={p.closed ? 'control' : 'money'} icon={p.closed ? DoorClosed : DoorOpen}>{p.closed ? 'Closed' : 'Open'}</Pill></section>
            <Tiles tiles={[{ area: 'centres', icon: Rocket, value: String(n.began), label: 'Began', note: 'in 90 days' }, { area: 'support', icon: SearchCheck, value: String(p.rows.filter((r) => r.state === 'check').length), label: 'Wait for our check' }, { area: 'day', icon: Timer, value: minutesSay(n.minutes), label: 'To set up', note: 'the middle one' }, { area: 'store', icon: Hourglass, value: minutesSay(n.hours === null ? null : n.hours * 60), label: 'Our check takes', note: 'the middle one' }]} />
            <Card title={all ? 'All of them' : 'Who needs us'} note="Only how far they are. Nothing of patients" className="mt-4" action={<Button quiet className={small} onClick={() => setAll(!all)}>{all ? 'Only who needs us' : 'Show all'}</Button>}>
                <List rows={rows} id={(r: OwnStartRow) => r.id} caption="Doctors who begin alone" empty={all ? 'Nobody has begun yet.' : 'Nobody needs us now.'} columns={[
                    { title: 'Practice', cell: (r) => <span><b className="font-head text-lg break-words">{r.name}</b><span className="block text-mute">Began {day(r.begun)}{r.words && `. "${r.words}"`}</span></span> },
                    { title: 'State', cell: (r) => <Pill area={startSays[r.state].area}>{startSays[r.state].words}</Pill> },
                    { title: 'Set up', cell: (r) => `${r.steps} of 5` },
                    { title: 'Next', cell: (r) => (r.state === 'free' ? `${r.left} days left` : startSays[r.state].todo || 'Nothing') },
                    { title: '', right: true, cell: (r) => (r.request && ['check', 'refused', 'sets'].includes(r.state) ? <Button quiet={r.state !== 'check'} className={small} aria-label={`Open the request of ${r.name}`} onClick={() => router.visit(`/hq/requests/${r.request}`)}>{r.state === 'check' ? 'Check now' : 'Open'}</Button> : !['ended', 'refused', 'sets', 'check'].includes(r.state) ? <Button quiet className={small} aria-label={`Open ${r.name}`} onClick={() => router.visit(`/hq/centres/${r.id}`)}>Open</Button> : null) },
                ]} /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="How far they come" note="Doctors who work alone, in 90 days"><BarList rows={funnel(n)} max={Math.max(1, n.asked, n.began)} /></Card>
                <ChartCard title="By week" note="Last 8 weeks" first="Week of" labels={p.weeks.labels} series={series}><ColumnChart side labels={p.weeks.labels} series={series} label={`${n.began} began in 90 days, ${n.opened} were opened by us.`} /></ChartCard>
            </div>
            <Card area="setup" title="Who may begin, and how long is it free?" note={p.rules.by ? `Last changed by ${p.rules.by}` : 'Nobody has opened it yet'} className="mt-4" action={p.maySet && !edit ? <Button quiet className={small} onClick={() => setEdit(true)}>Change</Button> : undefined}>
                {edit ? <Rules p={p} onDone={() => setEdit(false)} /> : <ul className="grid gap-1.5 sm:grid-cols-2"><li>Free after we open it: <b>{p.rules.freeDays} days</b></li><li>Then: <b>{money(p.price)}</b> a month for one doctor, only with a yes</li><li>An unfinished start is kept <b>{p.rules.keepDays} days</b></li><li>At most <b>{p.rules.perDay}</b> begin on one day</li></ul>}
                {!p.maySet && <p className="mt-2 text-mute">Only the super admin changes this.</p>}
            </Card>
        </HqShell>
    );
}
