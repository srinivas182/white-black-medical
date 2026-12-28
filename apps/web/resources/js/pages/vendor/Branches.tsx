import { plain } from '@bwm/domain/place';
import { hoursWords } from '@bwm/domain/order';
import { router, useForm } from '@inertiajs/react';
import { CalendarClock, Check, Hourglass, PackageOpen, Plus, Timer, Warehouse } from 'lucide-react';
import { useState } from 'react';
import { BranchForm, type BranchLine } from '@/kit/branches';
import { BarList } from '@/kit/charts';
import { List } from '@/kit/List';
import { chip } from '@/kit/passport';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

interface Row extends BranchLine { people: number; pieces: number; waiting: number; send: number; took: number; missed: number }
interface Props extends VendorFrame { branches: Row[]; hours: number; choices: number[]; numbers: { open: number; waiting: number; inTime: number | null; soon: number; head: number }; goods: { id: string; name: string; all: number; where: { name: string; count: number }[] }[] }

export default function Branches({ branches, hours, choices, numbers: n, goods, ...frame }: Props) {
    const [adding, setAdding] = useState(false);
    const form = useForm({ hours });
    const admin = frame.me.admin;
    return (
        <VendorShell at="branches" title="Branches" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{branches.length === 0 ? 'Do you send from more than one place?' : n.head > 0 ? `${n.head} ${n.head === 1 ? 'order needs' : 'orders need'} you` : 'Every order has a branch'}</h2><p className="mt-1 text-lg">{branches.length === 0 ? 'Add your branches and what lies there. Then each order goes to the right one by itself.' : n.head > 0 ? 'No branch could take it. Choose one, or say no.' : 'If a branch does not answer in time, the order goes to the next one.'}</p></div>
                {n.head > 0 ? <Button icon={Hourglass} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/vendor/orders')}>Open the orders</Button> : admin && !adding && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdding(true)}>Add a branch</Button>}
            </section>
            {adding && <Card title="New branch" className="mt-4 max-w-4xl"><BranchForm onBack={() => setAdding(false)} /></Card>}
            {branches.length > 0 && <>
                <Tiles tiles={[
                    { area: 'store', icon: Warehouse, value: String(n.open), label: 'Open branches' }, { area: 'day', icon: Hourglass, value: String(n.waiting), label: 'Need an answer', note: 'In all branches' },
                    { area: 'money', icon: Timer, value: n.inTime === null ? 'None' : `${n.inTime}%`, label: 'Answered in time', note: 'Last 90 days' }, { area: 'support', icon: CalendarClock, value: String(n.soon), label: 'Batches to look at', note: 'Ended, end soon, called back' },
                ]} />
                <Card title="Branches" className="mt-4" action={admin && n.head > 0 && !adding ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setAdding(true)}>Add</Button> : undefined}><List rows={branches} id={(b) => b.id} caption="Branches" empty="No branch yet." columns={[
                    { title: 'Branch', cell: (b) => <span><b className="font-head text-lg break-words">{b.name}</b><span className="block text-mute break-words">{b.town}, {b.people === 0 ? 'nobody invited yet' : `${b.people} ${b.people === 1 ? 'person' : 'people'}`}</span></span> },
                    { title: 'To do', cell: (b) => <span className="flex flex-wrap gap-1.5">{!b.open && <Pill area="control">Closed</Pill>}{b.waiting > 0 && <Pill area="day" icon={Hourglass}>{b.waiting} to answer</Pill>}{b.send > 0 && <Pill area="store" icon={PackageOpen}>{b.send} to send</Pill>}{b.open && b.waiting + b.send === 0 && <Pill area="money" icon={Check}>All done</Pill>}</span> },
                    { title: 'In time', cell: (b) => (b.took + b.missed === 0 ? <span className="text-mute">No orders yet</span> : `${b.took} of ${b.took + b.missed}`) }, { title: 'Pieces', right: true, cell: (b) => <b className="num">{plain(b.pieces)}</b> },
                    { title: '', right: true, cell: (b) => <Button quiet className="!min-h-11" aria-label={`Open ${b.name}`} onClick={() => router.visit(`/vendor/branches/${b.id}`)}>Open</Button> },
                ]} /></Card>
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <Card title="What lies where" note="Good and ended batches together">{goods.length === 0 ? <p>Open a branch and write down what lies there.</p> : <ul className="grid gap-5">{goods.map((g) => <li key={g.id}><p className="mb-1.5 flex justify-between gap-3"><b className="break-words">{g.name}</b><span className="num shrink-0">{plain(g.all)}</span></p><BarList rows={g.where.map((w) => ({ name: w.name, value: w.count }))} /></li>)}</ul>}</Card>
                    <Card area="day" title="How long has a branch?" note="After that the order goes to the next branch that has all of it. The time that you promised the centre stays the same.">
                        <div role="group" aria-label="Time to answer" className="flex flex-wrap gap-2">{choices.map((h) => <button key={h} type="button" disabled={!admin} aria-pressed={form.data.hours === h} onClick={() => form.setData('hours', h)} className={chip(form.data.hours === h)}>{hoursWords(h)}</button>)}</div>
                        {admin && form.data.hours !== hours && <Button icon={Check} className="mt-4 max-sm:w-full" disabled={form.processing} onClick={() => form.put('/vendor/branches/hours', { preserveScroll: true })}>Save the time</Button>}
                        <p className="mt-3 text-mute">Working hours are from 8 to 17, Monday to Friday. Public holidays are not known here.</p>
                    </Card>
                </div>
            </>}
        </VendorShell>
    );
}
