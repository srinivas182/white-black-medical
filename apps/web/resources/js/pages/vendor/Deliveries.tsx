import type { Area } from '@bwm/design';
import { dutyTitle, duties, share, type Duty } from '@bwm/domain/delivery';
import { router, useForm } from '@inertiajs/react';
import { Banknote, CalendarClock, Check, CircleAlert, Clock, Printer, Snowflake, Truck, UserPlus, Wrench, X, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { TripPill } from '@/kit/delivery';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { chip } from '@/kit/passport';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

interface PlanRow { id: string; number: number; centre: string; branch: string; branchName: string | null; until: string | null; late: boolean; stage: 'pick' | 'packed' | 'loaded' | 'back'; day: string | null; driver: string | null; driverName: string | null; cold: boolean; boxes: number }
interface JobRow { id: string; number: number; order: string; product: string; centre: string; stage: 'open' | 'planned' | 'unsafe' | 'done'; day: string | null; who: string | null; whoName: string | null; branch: string; words: string | null }
interface Person { id: string; name: string; phone: string; branch: { id: string; name: string }; duties: Duty[]; status: 'invited' | 'late' | 'active' | 'stopped'; cash: number }
interface Problem { id: string; order: string; number: number; centre: string; words: string; more: string | null; back: boolean }
interface Props extends VendorFrame {
    numbers: { pack: number; ready: number; road: number; look: number }; problems: Problem[]; plan: PlanRow[]; road: { id: string; number: number; centre: string; driver: string | null; left: string | null; until: string | null }[]; jobs: JobRow[]; crew: Person[]; branches: { id: string; name: string }[]; at: string | null; today: string;
    weeks: { labels: string[]; first: number[]; later: number[] }; rates: { given: number; first: number; code: number }; whys: { name: string; value: number }[];
}
const looks: Record<Person['status'], [Area, LucideIcon, string]> = { active: ['money', Check, 'Works here'], invited: ['day', Clock, 'Invited'], late: ['store', Clock, 'Came too late'], stopped: ['support', X, 'Stopped'] };

/** Who, and on which day. */
function PlanForm({ path, what, people, name, who, at, today, open, onBack }: { path: string; what: string; people: Person[]; name: 'driver' | 'technician'; who: string | null; at: string | null; today: string; /** Nobody is fine too. */ open: boolean; onBack: () => void }) {
    const form = useForm({ [name]: who ?? '', day: at && at >= today ? at : today } as Record<string, string>);
    return (
        <Card area="centres" title={what} className="mt-4 max-w-4xl">
            <form noValidate className="grid gap-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: onBack }); }}>
                <Field label={name === 'driver' ? 'Driver' : 'Technician'} htmlFor="who" error={form.errors[name]}><select id="who" autoFocus value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)}><option value="">{open ? 'Any driver of the branch' : 'Choose'}</option>{people.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>
                <Field label="Day" htmlFor="day" error={form.errors.day}><input id="day" type="date" min={today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field>
                {people.length === 0 && <p className="sm:col-span-2">No {name} works for this branch yet. Invite one below.</p>}
                <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Save the plan</Button><Button quiet onClick={onBack}>Back</Button></div>
            </form>
        </Card>
    );
}

function Invite({ branches, start, onBack }: { branches: Props['branches']; start: Person | null; onBack: () => void }) {
    const form = useForm({ name: start?.name ?? '', phone: start?.phone ?? '', branch: start?.branch.id ?? (branches.length === 1 ? branches[0]!.id : ''), duties: start?.duties ?? ([] as Duty[]) });
    const turn = (d: Duty) => { form.setData('duties', form.data.duties.includes(d) ? form.data.duties.filter((x) => x !== d) : [...form.data.duties, d]); form.clearErrors('duties'); };
    return (
        <form noValidate className="mb-4 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post('/vendor/deliveries/crew', { preserveScroll: true, onSuccess: onBack }); }}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Name" htmlFor="name" error={form.errors.name}><input id="name" autoComplete="off" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                <Field label="Phone number" htmlFor="phone" error={form.errors.phone}><input id="phone" type="tel" autoComplete="off" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} /></Field>
                {branches.length > 1 && <Field label="Branch" htmlFor="branch" error={form.errors.branch}><select id="branch" value={form.data.branch} onChange={(e) => form.setData('branch', e.target.value)}><option value="">Choose</option>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></Field>}
            </div>
            <fieldset><legend className="mb-2 font-semibold">What does this person do? One can do all.</legend><div className="grid gap-2.5 lg:grid-cols-3">{duties.map((d) => <Choice key={d.key} on={form.data.duties.includes(d.key)} title={d.title} note={d.note} onPick={() => turn(d.key)} />)}</div>{form.errors.duties && <p role="alert" className="mt-2 font-semibold text-[#b3261e]">{form.errors.duties}</p>}</fieldset>
            <p>They see no prices and no bank accounts. A driver sees only the own route.</p>
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Send the invitation</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

export default function Deliveries({ numbers: n, problems, plan, road, jobs, crew, branches, at, today, weeks, rates, whys, ...frame }: Props) {
    const [open, setOpen] = useState<{ kind: 'order' | 'job'; id: string } | null>(null);
    const [adding, setAdding] = useState<Person | 'new' | null>(null);
    const [sure, setSure] = useState('');
    const post = (path: string, data: Record<string, number> = {}) => router.post(`/vendor/deliveries/${path}`, data, { preserveScroll: true, onFinish: () => setSure('') });
    const people = (duty: Duty, branch: string) => crew.filter((p) => p.branch.id === branch && p.duties.includes(duty) && (p.status === 'active' || p.status === 'invited'));
    const first = share(rates.first, rates.given);
    const order = open?.kind === 'order' ? plan.find((p) => p.id === open.id) : undefined;
    const job = open?.kind === 'job' ? jobs.find((j) => j.id === open.id) : undefined;
    const start = (kind: 'order' | 'job', id: string) => { setOpen({ kind, id }); window.scrollTo(0, 0); };
    const title = branches.length === 0 ? 'First add a branch' : n.look > 0 ? `${n.look} ${n.look === 1 ? 'thing needs' : 'things need'} you` : crew.length === 0 ? 'Who brings your goods?' : n.road > 0 ? `${n.road} on the road` : n.pack + n.ready > 0 ? `${n.pack + n.ready} to go out` : 'Everything is delivered';
    return (
        <VendorShell at="deliveries" title="Deliveries" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{title}</h2><p className="mt-1 text-lg">{branches.length === 0 ? 'Goods leave from a branch. One is enough.' : crew.length === 0 ? 'Invite your warehouse, drivers and technicians. They work with the delivery app.' : 'Packed with a scan, handed over with a code, proved with a certificate.'}</p></div>
                {branches.length === 0 ? <Button className="min-h-14 max-sm:w-full" onClick={() => router.visit('/vendor/branches')}>Open the branches</Button> : crew.length === 0 && !adding && <Button icon={UserPlus} className="min-h-14 max-sm:w-full" onClick={() => setAdding('new')}>Invite somebody</Button>}
            </section>
            {!frame.me.branch && branches.length > 1 && <div role="group" aria-label="Branch" className="mt-4 flex flex-wrap gap-2">{[{ id: '', name: 'All branches' }, ...branches].map((b) => <button key={b.id} type="button" aria-pressed={(at ?? '') === b.id} className={chip((at ?? '') === b.id)} onClick={() => router.get('/vendor/deliveries', b.id ? { branch: b.id } : {}, { preserveScroll: true })}>{b.name}</button>)}</div>}
            {order && <PlanForm key={order.id} path={`/vendor/deliveries/orders/${order.id}/plan`} what={`Order ${order.number} to ${order.centre}`} name="driver" people={people('driver', order.branch)} who={order.driver} at={order.day} today={today} open onBack={() => setOpen(null)} />}
            {job && <PlanForm key={job.id} path={`/vendor/deliveries/machines/${job.id}/plan`} what={`Set up ${job.product} at ${job.centre}`} name="technician" people={people('technician', job.branch)} who={job.who} at={job.day} today={today} open={false} onBack={() => setOpen(null)} />}
            <Tiles tiles={[
                { area: 'day', icon: CalendarClock, value: String(n.pack), label: 'To pack' }, { area: 'centres', icon: Check, value: String(n.ready), label: 'Packed, ready to go' },
                { area: 'store', icon: Truck, value: String(n.road), label: 'On the road' }, { area: 'money', icon: Check, value: first === null ? 'None' : `${first}%`, label: 'Handed over at the first try', note: 'Last 8 weeks' },
            ]} />
            {problems.length > 0 && <Card area="support" title="Needs you" className="mt-4"><ul className="grid gap-3">{problems.map((p) => (
                <li key={p.id} className="flex flex-wrap items-center gap-3 rounded-2xl border-[1.5px] border-line p-4"><CircleAlert size={24} aria-hidden className="shrink-0 text-k-ink" /><span className="min-w-44 flex-1"><b className="block break-words">Order {p.number}, {p.centre}</b><span className="break-words">{p.words}{p.more && `. ${p.more}`}</span></span>
                    <span className="flex flex-wrap gap-2 max-sm:w-full max-sm:*:flex-auto">{p.back ? <Button className="!min-h-11" onClick={() => start('order', p.order)}>Plan it again</Button> : <Button quiet className="!min-h-11" aria-label={`Order ${p.number} is solved`} onClick={() => post(`${p.id}/solved`)}>It is solved</Button>}<Button quiet className="!min-h-11" aria-label={`Open order ${p.number}`} onClick={() => router.visit(`/vendor/orders/${p.order}`)}>Open</Button></span></li>
            ))}</ul></Card>}
            <Card title="Goes out" note="What has to be there first stands first" className="mt-4"><List rows={plan} id={(p) => p.id} caption="Orders to deliver" empty="Nothing waits. When you say yes to an order, it stands here." columns={[
                { title: 'Order', cell: (p) => <span><b className="font-head text-lg">{p.number}</b>, <span className="break-words">{p.centre}</span>{!at && p.branchName && <span className="block text-mute break-words">{p.branchName}</span>}</span> },
                { title: 'State', cell: (p) => <span className="flex flex-wrap gap-1.5"><TripPill stage={p.stage} />{p.cold && <Pill area="control" icon={Snowflake}>Cold</Pill>}{p.late && <Pill area="support" icon={Clock}>Late</Pill>}</span> },
                { title: 'There by', cell: (p) => (p.until ? day(p.until) : 'Not said') }, { title: 'Driver', cell: (p) => (p.driverName ?? (p.day ? 'Any driver' : <span className="text-mute">Not planned</span>)) },
                { title: '', right: true, cell: (p) => <span className="flex flex-wrap justify-end gap-2">{p.boxes > 0 && <Button quiet icon={Printer} className="!min-h-11 !px-3" aria-label={`Labels of order ${p.number}`} onClick={() => router.visit(`/vendor/deliveries/orders/${p.id}/label`)}>Labels</Button>}{p.stage !== 'loaded' && <Button quiet className="!min-h-11" aria-label={`Plan order ${p.number}`} onClick={() => start('order', p.id)}>Plan</Button>}</span> },
            ]} /></Card>
            {road.length > 0 && <Card area="store" title="On the road" className="mt-4"><List rows={road} id={(r) => r.id} caption="On the road" empty="" columns={[
                { title: 'Order', cell: (r) => <span><b className="font-head text-lg">{r.number}</b>, <span className="break-words">{r.centre}</span></span> }, { title: 'Driver', cell: (r) => r.driver ?? '' }, { title: 'Left', cell: (r) => r.left ?? '' },
                { title: '', right: true, cell: (r) => <Button quiet className="!min-h-11" aria-label={`Open order ${r.number}`} onClick={() => router.visit(`/vendor/orders/${r.id}`)}>Open</Button> },
            ]} /></Card>}
            {jobs.length > 0 && <Card area="money" title="Machines to set up" note="The centre may use a machine only after that" className="mt-4"><List rows={jobs} id={(j) => j.id} caption="Machines to set up" empty="" columns={[
                { title: 'Machine', cell: (j) => <span><b className="font-head text-lg break-words">{j.product}</b><span className="block text-mute break-words">{j.centre}</span>{j.words && <span className="block break-words">{j.words}</span>}</span> },
                { title: 'State', cell: (j) => (j.stage === 'unsafe' ? <Pill area="support" icon={CircleAlert}>Not safe yet</Pill> : j.stage === 'planned' ? <Pill area="centres" icon={Wrench}>Planned</Pill> : j.stage === 'done' ? <Pill area="day" icon={Clock}>Look at it</Pill> : <Pill area="day" icon={Clock}>No day yet</Pill>) },
                { title: 'Technician', cell: (j) => (j.whoName ? <span>{j.whoName}{j.day && `, ${day(j.day)}`}</span> : <span className="text-mute">Nobody yet</span>) },
                { title: '', right: true, cell: (j) => (j.stage === 'done' ? <Button quiet className="!min-h-11" aria-label={`Open the certificate of ${j.product}`} onClick={() => router.visit(`/vendor/deliveries/machines/${j.id}`)}>Open</Button> : <Button quiet className="!min-h-11" aria-label={`Plan ${j.product} at ${j.centre}`} onClick={() => start('job', j.id)}>Plan</Button>) },
            ]} /></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2 *:min-w-0">
                <ChartCard title="Handed over, each week" note="More at the first try saves a trip" first="Week" labels={weeks.labels} series={[{ name: 'First try', values: weeks.first }, { name: 'Later', values: weeks.later }]}><ColumnChart label="Handed over, each week" labels={weeks.labels} series={[{ name: 'First try', values: weeks.first }, { name: 'Later', values: weeks.later }]} /></ChartCard>
                <Card title="Why not at the first try?" note={rates.given > 0 ? `${share(rates.code, rates.given)}% were handed over with the code of the centre` : 'Last 8 weeks'}>{whys.length === 0 ? <p>No trip was for nothing in the last 8 weeks.</p> : <BarList rows={whys} />}</Card>
            </div>
            {branches.length > 0 && <Card area="centres" title="People with the app" action={!adding ? <Button quiet icon={UserPlus} className="!min-h-11" onClick={() => setAdding('new')}>Invite</Button> : undefined} className="mt-4">
                {adding && <Invite key={adding === 'new' ? 'new' : adding.id} branches={branches} start={adding === 'new' ? null : adding} onBack={() => setAdding(null)} />}
                <List rows={crew} id={(p) => p.id} caption="People with the app" empty="Nobody yet." columns={[
                    { title: 'Name', cell: (p) => <span><b className="font-head text-lg break-words">{p.name}</b><span className="block text-mute">{p.phone}</span></span> },
                    { title: 'Work', cell: (p) => <span className="break-words">{p.duties.map(dutyTitle).join(', ')}{branches.length > 1 && <span className="block text-mute">{p.branch.name}</span>}</span> },
                    { title: 'State', cell: (p) => { const [area, icon, words] = looks[p.status]; return <Pill area={area} icon={icon}>{words}</Pill>; } },
                    { title: 'Cash', cell: (p) => (p.cash > 0 ? <Button quiet icon={Banknote} className="!min-h-11 !px-3" aria-label={`I have the ${money(p.cash)} of ${p.name}`} onClick={() => post(`crew/${p.id}/cash`, { total: p.cash })}>I have {money(p.cash)}</Button> : <span className="text-mute">None</span>) },
                    { title: '', right: true, cell: (p) => (p.status === 'stopped' || p.status === 'late' ? <Button quiet className="!min-h-11" aria-label={`Invite ${p.name} again`} onClick={() => setAdding(p)}>Invite again</Button> : sure === p.id ? <Button className="!min-h-11" onClick={() => post(`crew/${p.id}/stop`)}>Yes, stop</Button> : <Button quiet className="!min-h-11" aria-label={`Stop the access of ${p.name}`} onClick={() => setSure(p.id)}>Stop</Button>) },
                ]} />
            </Card>}
        </VendorShell>
    );
}
