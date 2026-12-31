import { bytesWords, everyWords, limitArea, limitWords, roomHead, spaced, tightest, tookWords, type CostPage, type RoomCost, type RoomNumber, type RoomPage } from '@bwm/domain/hosting';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Building2, CircleAlert, Coins, Database, Hourglass } from 'lucide-react';
import { useState } from 'react';
import { BarList, ChartCard, LineChart } from '@/kit/charts';
import { Costs } from '@/kit/Costs';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const groups = [['fixed', 'Each month, however many centres'], ['use', 'By how much is used'], ['room', 'What this cell can take']] as const;
const shown = (n: RoomNumber) => (n.value === null ? 'Empty' : n.kind === 'money' ? money(n.value) : String(n.value));

function Change({ n, onDone }: { n: RoomNumber; onDone: () => void }) {
    const form = useForm({ key: n.key, value: n.value === null ? '' : n.kind === 'money' ? (n.value / 100).toFixed(2) : String(n.value), source: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/hq/room', { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Field label={n.kind === 'money' ? 'Price without VAT' : 'Number'} unit="leave empty if you do not know it" htmlFor="room-value" error={form.errors.value}><input id="room-value" inputMode="decimal" maxLength={15} autoComplete="off" value={form.data.value} onChange={(e) => { form.setData('value', e.target.value); form.clearErrors('value'); }} /></Field>
            <Field label="Where does it come from?" unit="for example the offer of 3 May" htmlFor="room-source" error={form.errors.source}><input id="room-source" maxLength={200} autoComplete="off" value={form.data.source} onChange={(e) => { form.setData('source', e.target.value); form.clearErrors('source'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

function Cost({ c }: { c: RoomCost }) {
    const good = c.income !== null && c.income > c.perCentre;
    return (
        <Card area="money" title="What one centre costs" note="In a month, without VAT and without the work of people" className="mt-4">
            {c.missing.length > 0 && <p className="mb-3 flex items-start gap-2 rounded-2xl bg-[#fff1cf] p-3.5"><CircleAlert size={22} aria-hidden className="mt-0.5 shrink-0" /><span><b>It is more than this.</b> {c.missing.length} {c.missing.length === 1 ? 'price is' : 'prices are'} missing: {c.missing.join(', ')}.</span></p>}
            <dl className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{([[`Now, with ${spaced(c.centres)}`, money(c.perCentre)], [`When it is full, with ${spaced(c.fullWith)}`, money(c.whenFull)], ['Each new centre adds', money(c.use)], ['One centre brings', c.income === null ? 'No invoices of last month' : money(c.income)]] as const).map(([k, v]) => <div key={k} className="min-w-0 rounded-2xl bg-k-tint p-3.5"><dt className="text-mute">{k}</dt><dd className="num text-2xl break-words">{v}</dd></div>)}</dl>
            <p className="mt-3 text-lg">{c.income === null ? 'When invoices are out, you see here if a centre pays for its place.' : c.breakEven === null ? <b>Each centre costs more than it brings, however many come. Look at the prices.</b> : good ? <>The hosting is paid. It pays for itself from <b>{c.breakEven} {c.breakEven === 1 ? 'centre' : 'centres'}</b> on.</> : <>The hosting is not paid yet. It pays for itself from <b>{c.breakEven} centres</b> on.</>}</p>
            <div className="mt-4 grid gap-5">
                <List rows={c.packages} id={(p) => p.title} caption="By package" empty="No centres yet." columns={[
                    { title: 'Package', cell: (p) => <span><b className="font-head text-lg">{p.title}</b><span className="block text-mute">{p.centres} {p.centres === 1 ? 'centre' : 'centres'}{p.patients !== null && `, about ${spaced(p.patients)} patients each`}</span></span> },
                    { title: 'Costs us', right: true, cell: (p) => (p.cost === null ? <span className="text-mute">Too few to show</span> : <span className="tabular-nums whitespace-nowrap">{money(p.cost)}</span>) },
                    { title: 'Brings', right: true, cell: (p) => (p.income === null ? <span className="text-mute">No invoice</span> : <span className="tabular-nums whitespace-nowrap">{money(p.income)}</span>) },
                    { title: 'Price', right: true, cell: (p) => <span className="tabular-nums whitespace-nowrap">{money(p.price)}<span className="block text-mute">per {p.per}, with VAT</span></span> },
                ]} />
                <div><h3 className="mb-2 text-xl">Where the money goes</h3><BarList rows={[{ name: 'Machines and all that is there anyway', value: c.month.fixed }, { name: 'Database space', value: c.month.database }, { name: 'Files', value: c.month.files }, { name: 'Messages', value: c.month.messages }]} format={money} /><p className="mt-2 font-semibold">Together {money(c.month.total)} a month</p></div>
            </div>
        </Card>
    );
}

/** How full is this cell, when does the next one have to stand, and what does one centre cost? */
export default function Room({ page: p, costs, ...frame }: HqFrame & { page: RoomPage; costs: CostPage }) {
    const [change, setChange] = useState('');
    const head = roomHead(p);
    const first = tightest(p.limits);
    const s = p.size;
    return (
        <HqShell at="packages" title="Room and cost" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/packages')}>Packages</Button>{frame.mayUpdate && <Button quiet icon={Building2} onClick={() => router.visit('/hq/cells')}>Cells</Button>}{frame.mayUpdate && <Button quiet icon={Coins} onClick={() => router.visit('/hq/cell-plans')}>The next cells</Button>}</div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{head.title}</h2><p className="mt-1 text-lg">{head.text}{first && ` What decides: ${first.title.toLowerCase()}.`}</p></section>
            <Tiles tiles={[{ area: 'centres', icon: Building2, value: `${spaced(p.used)} of ${spaced(p.fits)}`, label: 'Centres', note: `${p.perWeek} new a week` }, { area: 'day', icon: Hourglass, value: p.weeksLeft === null ? 'Not known' : p.weeksLeft > 520 ? '10 years +' : `${p.weeksLeft} weeks`, label: 'Until it is full' }, { area: 'setup', icon: Database, value: s ? bytesWords(s.database) : 'Tonight', label: 'Database', note: s && s.centres > 0 ? `${bytesWords(s.database / s.centres)} a centre` : 'First measured at night' }, { area: 'money', icon: Coins, value: p.cost && p.cost.month.total > 0 ? money(p.cost.perCentre) : 'No prices', label: 'One centre costs', note: p.cost && p.cost.missing.length > 0 ? 'Some prices are missing' : 'In a month' }]} />
            <Card title="What makes it full" note={`Each one by itself. It counts on: twice as many centres need twice as much. We stop at ${p.full} percent`} className="mt-4">
                <ul className="grid gap-2.5 lg:grid-cols-2">{p.limits.map((l) => (
                    <li key={l.key} data-area={limitArea(l.share, p.full)} className={`min-w-0 rounded-2xl border-[1.5px] p-3.5 ${l.share !== null && l.share >= p.full ? 'border-k bg-k-tint' : 'border-line'}`}>
                        <div className="flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg">{l.title}</b><Pill area={limitArea(l.share, p.full)}>{limitWords(l.share, p.full)}</Pill></div>
                        <p className="mt-1">{l.now === null ? 'Not measured yet' : <><b>{l.key === 'centres' ? spaced(l.now) : l.now}</b>{l.most !== null ? ` of ${l.key === 'centres' ? spaced(l.most) : l.most}` : ''}</>}{l.about && <span className="text-mute">. {l.about}</span>}</p>
                        <svg viewBox="0 0 100 6" preserveAspectRatio="none" className="mt-2 h-3 w-full" aria-hidden><rect width="100" height="6" rx="3" className="fill-[#eceff6]" /><rect width={Math.min(100, l.share ?? 0)} height="6" rx="3" className="fill-k" /></svg>
                        <p className="mt-2 text-mute">{l.share === null ? (l.now === null ? 'It comes by itself, after the first nights.' : 'Type below what this cell can do.') : l.fits === null ? `${l.share} percent. It says nothing about the number of centres.` : `${l.share} percent. Enough for ${spaced(l.fits)} centres.`}</p>
                        {l.share !== null && l.share >= p.full && <p className="mt-1 font-semibold">{l.todo}</p>}
                    </li>))}</ul>
            </Card>
            <Costs p={costs} />
            {p.cost ? <Cost c={p.cost} /> : <Card title="What one centre costs" className="mt-4"><p>The program measures this cell each night. Tomorrow you see it here.</p></Card>}
            <Card title="Prices and sizes" note="From an offer, an invoice or a test. We put none in" className="mt-4">
                <div className="grid gap-5">{groups.map(([g, title]) => <section key={g}><h3 className="mb-2 text-xl">{title}</h3><ul className="grid gap-2.5 lg:grid-cols-2">{p.numbers.filter((n) => n.group === g).map((n) => (
                    <li key={n.key} className="min-w-0 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center justify-between gap-3"><span className="min-w-0 flex-1"><b className="font-head">{n.title}</b><span className="block text-mute">{n.hint}</span></span><b className={`num text-lg ${n.value === null ? 'text-mute' : ''}`}>{shown(n)}</b>{p.sets && change !== n.key && <Button quiet className={small} aria-label={`Change: ${n.title}`} onClick={() => setChange(n.key)}>Change</Button>}</div>
                        {n.value !== null && n.on && <p className="mt-1 break-words text-mute">{n.source}. {n.by}, {day(n.on)}</p>}
                        {change === n.key && <Change n={n} onDone={() => setChange('')} />}</li>))}</ul></section>)}</div>
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {p.days.labels.length > 1 && <ChartCard title="The database grows" note="GB, the last 60 days" first="Day" labels={p.days.labels} series={[{ name: 'GB', values: p.days.database }]}><LineChart label="GB in the database" labels={p.days.labels} series={[{ name: 'GB', values: p.days.database }]} /></ChartCard>}
                {s && <Card title="What fills the database" note={`${day(s.day)}. Files outside of it: ${s.files === null ? 'not known' : bytesWords(s.files)}`}><BarList rows={s.tables.map((x) => ({ name: x.name.replaceAll('_', ' '), value: x.bytes }))} format={bytesWords} /></Card>}
            </div>
            <Card title="Regular work" note="The longest time in 14 days. It has to be finished before it starts again" className="mt-4">
                <List rows={p.jobs} id={(j) => j.job} caption="Regular work" empty="Nothing has run yet." columns={[
                    { title: 'Work', cell: (j) => <span className="break-all"><b>{j.job}</b><span className="block text-mute">{everyWords(j.every)}, {j.runs} times{j.failed > 0 && `, ${j.failed} broke`}</span></span> },
                    { title: 'Usual', right: true, cell: (j) => tookWords(j.usual) }, { title: 'Longest', right: true, cell: (j) => tookWords(j.longest) },
                    { title: 'Of its time', right: true, cell: (j) => (j.share === null ? <span className="text-mute">Does not matter</span> : <Pill area={limitArea(j.share, 50)}>{j.share} percent</Pill>) },
                ]} />
            </Card>
        </HqShell>
    );
}
