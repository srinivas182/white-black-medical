import { land } from '@bwm/domain/place';
import { kindTitle, monthsOn, type LoanFile, type ServicePage, type VendorJob } from '@bwm/domain/machines';
import { router, useForm } from '@inertiajs/react';
import { BadgeCheck, CalendarClock, CalendarDays, Check, FileCheck, HandCoins, MapPin, Phone, Plus, Truck, Wrench, X } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { JobPill, LoanCard, Pairs, Tick, Warn } from '@/kit/machines';
import { day, money } from '@/kit/money';
import { SayWhy } from '@/kit/order';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

type Props = VendorFrame & ServicePage;
type What = 'price' | 'no' | 'plan' | 'offer' | 'loan' | 'longer' | 'lost';

function PriceForm({ j, onBack }: { j: VendorJob; onBack: () => void }) {
    const form = useForm({ free: null as boolean | null, price: '', words: '' });
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/vendor/service/${j.id}/price`, { preserveScroll: true, onSuccess: onBack }); }}>
            <div className="grid gap-2.5 sm:grid-cols-2"><Choice on={form.data.free === true} title="It is free" note={j.inWarranty ? 'It was in the warranty' : 'We do not ask for money'} onPick={() => { form.setData('free', true); form.clearErrors(); }} /><Choice on={form.data.free === false} title="It costs something" note="The centre says yes first" onPick={() => { form.setData('free', false); form.clearErrors(); }} /></div>
            {form.errors.free && <p role="alert" className="font-semibold text-bad">{form.errors.free}</p>}
            {form.data.free === false && <Field label="Price" unit={`${land().sign}, with VAT`} htmlFor="price" error={form.errors.price}><input id="price" inputMode="decimal" autoComplete="off" value={form.data.price} onChange={(e) => { form.setData('price', e.target.value); form.clearErrors('price'); }} /></Field>}
            {form.data.free !== null && <Field label={form.data.free ? 'Why is it free?' : 'What is in the price?'} htmlFor="price-words" error={form.errors.words}><input id="price-words" autoComplete="off" maxLength={300} value={form.data.words} placeholder={form.data.free ? 'In the warranty' : 'The way, one hour and the parts'} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>}
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>{form.data.free === false ? 'Send the price' : 'We come'}</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

/** Who goes there, and on which day. */
function Who({ path, people, today, only, onBack }: { path: string; people: ServicePage['crew']; today: string; only: boolean; onBack: () => void }) {
    const list = only ? people.filter((p) => p.technician) : people;
    const form = useForm({ who: list.length === 1 ? list[0]!.id : '', day: today });
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: onBack }); }}>
            <Field label={only ? 'Technician' : 'Who goes there?'} htmlFor="who" error={form.errors.who}><select id="who" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors('who'); }}><option value="">Choose</option>{list.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>
            <Field label="Day" htmlFor="day" error={form.errors.day}><input id="day" type="date" min={today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field>
            {list.length === 0 && <p className="sm:col-span-2">Nobody works with the delivery app yet. Invite somebody under Deliveries.</p>}
            <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Save the plan</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

function Offer({ j, machines, today, onBack }: { j: VendorJob; machines: ServicePage['machines']; today: string; onBack: () => void }) {
    const free = machines.filter((m) => m.stage === 'home');
    const form = useForm({ machine: '', due: '' });
    const chosen = free.find((m) => m.id === form.data.machine);
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/vendor/service/${j.id}/offer`, { preserveScroll: true, onSuccess: onBack }); }}>
            <Field label="Loan machine" htmlFor="machine" error={form.errors.machine}><select id="machine" value={form.data.machine} onChange={(e) => { form.setData('machine', e.target.value); form.clearErrors('machine'); }}><option value="">Choose</option>{free.map((m) => <option key={m.id} value={m.id}>{m.name}, {m.serial}</option>)}</select></Field>
            <Field label="Comes back until" htmlFor="due" error={form.errors.due}><input id="due" type="date" min={today} max={chosen?.good} value={form.data.due} onChange={(e) => { form.setData('due', e.target.value); form.clearErrors('due'); }} /></Field>
            {free.length === 0 && <p className="sm:col-span-2">No loan machine is at home. Add one below.</p>}
            <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:w-full"><Button type="submit" icon={Truck} disabled={form.processing}>Offer it</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

function Longer({ l, today, onBack }: { l: LoanFile; today: string; onBack: () => void }) {
    const form = useForm({ due: l.due > today ? l.due : today });
    return <form noValidate className="flex flex-wrap items-end gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/vendor/service/loans/${l.id}/longer`, { preserveScroll: true, onSuccess: onBack }); }}><div className="min-w-52 flex-1"><Field label="New day" htmlFor="longer" error={form.errors.due}><input id="longer" type="date" min={today} value={form.data.due} onChange={(e) => form.setData('due', e.target.value)} /></Field></div><Button type="submit" icon={Check} disabled={form.processing}>Save</Button><Button quiet onClick={onBack}>Back</Button></form>;
}

function OwnForm({ start, branches, today, onBack }: { start: ServicePage['machines'][number] | null; branches: ServicePage['branches']; today: string; onBack: () => void }) {
    const form = useForm({ name: start?.name ?? '', serial: start?.serial ?? '', value: start ? String(start.value / 100) : '', good: start?.good ?? monthsOn(today, 12), data: start?.data ?? false, branch: start?.branch ?? (branches.length === 1 ? branches[0]!.id : ''), stage: start?.stage === 'away' ? '' : (start?.stage ?? '') });
    const text = (key: 'name' | 'serial' | 'value' | 'good') => ({ id: `own-${key}`, autoComplete: 'off', value: form.data[key], onChange: (e: { target: { value: string } }) => { form.setData(key, e.target.value); form.clearErrors(key); } });
    return (
        <form noValidate className="mb-4 grid gap-4 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); const o = { preserveScroll: true, onSuccess: onBack }; if (start) form.put(`/vendor/service/own/${start.id}`, o); else form.post('/vendor/service/own', o); }}>
            <Field label="Name" htmlFor="own-name" error={form.errors.name}><input {...text('name')} maxLength={160} /></Field><Field label="Serial number" htmlFor="own-serial" error={form.errors.serial}><input {...text('serial')} maxLength={60} /></Field>
            <Field label="Value now" unit="R. The centre never pays more" htmlFor="own-value" error={form.errors.value}><input {...text('value')} inputMode="decimal" /></Field><Field label="Its own next service" htmlFor="own-good" error={form.errors.good}><input {...text('good')} type="date" min={today} /></Field>
            {branches.length > 1 && <Field label="Branch" htmlFor="own-branch" error={form.errors.branch}><select id="own-branch" value={form.data.branch} onChange={(e) => form.setData('branch', e.target.value)}><option value="">Choose</option>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></Field>}
            {start && start.stage !== 'away' && <Field label="Where is it?" htmlFor="own-stage"><select id="own-stage" value={form.data.stage} onChange={(e) => form.setData('stage', e.target.value as 'home')}><option value="home">At home, ready</option><option value="repair">Has to be repaired</option><option value="gone">We do not have it any more</option></select></Field>}
            <div className="sm:col-span-2"><Tick on={form.data.data} onTurn={(on) => form.setData('data', on)}>It keeps names or pictures of patients</Tick></div>
            {form.errors.branch && branches.length <= 1 && <p role="alert" className="font-semibold text-bad">{form.errors.branch}</p>}
            <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Save</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

const order: Record<string, number> = { asked: 0, unsafe: 1, away: 2, agreed: 3, planned: 4, priced: 5 };

export default function Service({ numbers: n, jobs, due, loans, machines, crew, branches, today, days, weeks, ...frame }: Props) {
    const [open, setOpen] = useState<{ id: string; what: What } | null>(null);
    const [own, setOwn] = useState<string | null>(null);
    const [all, setAll] = useState(false);
    const close = () => setOpen(null);
    const is = (id: string, what: What) => open?.id === id && open.what === what;
    const post = (path: string, data: Record<string, string> = {}) => router.post(`/vendor/service/${path}`, data, { preserveScroll: true, onSuccess: close });
    const mine = [...jobs].filter((j) => order[j.stage] !== undefined || j.problem).sort((a, b) => (order[a.stage] ?? 0) - (order[b.stage] ?? 0) || a.number - b.number);
    const done = jobs.filter((j) => !mine.includes(j));
    const shown = all ? mine : mine.slice(0, 8);
    const todo = n.answer + n.plan;
    const series = [{ name: 'Repairs', values: weeks.repair }, { name: 'Services and tests', values: weeks.service }];
    return (
        <VendorShell at="service" title="Service" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{n.answer > 0 ? `${n.answer} ${n.answer === 1 ? 'centre waits' : 'centres wait'} for your answer` : todo > 0 ? `${todo} to plan` : loans.some((l) => l.late) ? 'A loan machine is late' : 'Nobody waits for you'}</h2><p className="mt-1 text-lg">Answer, plan a technician, and the signed report writes itself.</p></section>
            <Tiles tiles={[{ area: 'day', icon: Wrench, value: String(n.answer), label: 'To answer' }, { area: 'centres', icon: CalendarDays, value: String(n.plan), label: 'To plan' }, { area: 'store', icon: CalendarClock, value: String(n.due), label: 'Services in the next 60 days' }, { area: 'money', icon: Truck, value: String(n.loans), label: 'Loan machines with centres' }]} />
            {mine.length === 0 && <Card title="Work" className="mt-4"><p>Nothing is open. When a centre asks for help with a machine, it stands here.</p></Card>}
            {shown.map((j) => (
                <Card key={j.id} area="money" title={`${kindTitle(j.kind)} ${j.number}: ${j.product}`} note={`${j.centre}, asked ${j.at}${j.branchName && !frame.me.branch ? `. ${j.branchName}` : ''}`} action={<span className="flex flex-wrap gap-1.5"><JobPill stage={j.stage} side="vendor" />{j.late && <Pill area="support">Late</Pill>}</span>} className="mt-4">
                    <div className="grid gap-4">
                        {j.problem && <Warn><b>{j.problem}</b></Warn>}
                        {j.again && <Warn><b>You repaired it less than 3 months ago.</b> The centre may ask for a new one or the money in place of another repair.</Warn>}
                        {j.stage === 'unsafe' && <Warn><b>Not safe:</b> {j.words}</Warn>}
                        <Pairs rows={[['The centre writes', j.asked], ['Serial number', j.serial ?? 'Not known'], ['Place', j.door && `${j.door.address}\n${j.door.person}, ${j.door.phone}`], ['Warranty', j.warranty ? `${j.inWarranty ? 'Yes, until' : 'Ended on'} ${day(j.warranty)}` : 'Not known'], ['Price', j.price === null ? null : j.price === 0 ? 'Free' : money(j.price)], ['Goes there', j.who && j.day ? `${j.who}, ${day(j.day)}` : null], ['In the workshop', j.stage === 'away' ? j.words : null], ['The centre said no to the price', j.stage === 'away' ? j.reason : null]]} />
                        {is(j.id, 'price') ? <PriceForm j={j} onBack={close} /> : is(j.id, 'no') ? <SayWhy label="Why can you not do it?" hint="The centre can read it" button="Say no" icon={X} busy={false} onSend={(reason) => post(`${j.id}/refuse`, { reason })} onBack={close} />
                            : is(j.id, 'plan') ? <Who path={`/vendor/service/${j.id}/plan`} people={crew} today={today} only onBack={close} /> : is(j.id, 'offer') ? <Offer j={j} machines={machines} today={today} onBack={close} />
                                : <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                                    {j.stage === 'asked' && <Button icon={HandCoins} onClick={() => setOpen({ id: j.id, what: 'price' })}>Free, or a price</Button>}
                                    {['agreed', 'unsafe', 'away', 'planned'].includes(j.stage) && <Button quiet={j.stage === 'planned'} icon={CalendarDays} aria-label={`Plan ${j.number}`} onClick={() => setOpen({ id: j.id, what: 'plan' })}>{j.stage === 'away' ? 'Plan the way home' : j.stage === 'planned' ? 'Change the day' : 'Plan a technician'}</Button>}
                                    {['priced', 'unsafe', 'away'].includes(j.stage) && <Button quiet icon={HandCoins} onClick={() => setOpen({ id: j.id, what: 'price' })}>Write a new price</Button>}
                                    {!j.loan && !j.radiation && order[j.stage] !== undefined && <Button quiet icon={Truck} onClick={() => setOpen({ id: j.id, what: 'offer' })}>Offer a loan machine</Button>}
                                    {j.problem && <Button quiet icon={Check} onClick={() => post(`${j.id}/solved`)}>We looked at it</Button>}
                                    {['asked', 'agreed'].includes(j.stage) && <Button quiet icon={X} onClick={() => setOpen({ id: j.id, what: 'no' })}>We cannot</Button>}
                                    {j.stage === 'done' && <Button quiet icon={FileCheck} onClick={() => router.visit(`/vendor/service/${j.id}`)}>Report</Button>}
                                </div>}
                    </div>
                </Card>
            ))}
            {mine.length > shown.length && <Button quiet className="mt-4 max-sm:w-full" onClick={() => setAll(true)}>Show all {mine.length}</Button>}
            {loans.map((l) => (
                <LoanCard key={l.id} l={l} side="vendor" path="/vendor/service/loans">
                    <p><b>{l.centre}</b></p>
                    {is(l.id, 'loan') ? <Who path={`/vendor/service/loans/${l.id}/plan`} people={crew} today={today} only={false} onBack={close} /> : is(l.id, 'longer') ? <Longer l={l} today={today} onBack={close} />
                        : <div className="flex flex-wrap gap-2.5 max-sm:*:w-full">
                            {l.stage !== 'offered' && <Button quiet={!!l.day} icon={Truck} aria-label={`Plan loan ${l.number}`} onClick={() => setOpen({ id: l.id, what: 'loan' })}>{l.stage === 'out' ? 'Plan who fetches it' : 'Plan who brings it'}</Button>}
                            {l.stage === 'out' && <Button quiet icon={CalendarClock} onClick={() => setOpen({ id: l.id, what: 'longer' })}>They keep it longer</Button>}
                            {l.stage !== 'out' && <Button quiet icon={X} onClick={() => post(`loans/${l.id}/end`)}>Take the offer back</Button>}
                            {l.stage === 'out' && l.late && (is(l.id, 'lost') ? <Button icon={X} onClick={() => post(`loans/${l.id}/lost`)}>Yes, it is lost</Button> : <Button quiet onClick={() => setOpen({ id: l.id, what: 'lost' })}>It is lost</Button>)}
                        </div>}
                </LoanCard>
            ))}
            {days.length > 0 && <Card area="centres" title="Days of the technicians" note="Same town one after the other. We have no map yet" className="mt-4"><div className="grid gap-4 lg:grid-cols-2">{days.map((d) => <section key={d.day + d.who} aria-label={`${d.who}, ${day(d.day)}`} className="rounded-2xl border-[1.5px] border-line p-4"><h3 className="text-lg">{day(d.day)}, {d.who}</h3><ol className="mt-2 grid gap-2.5">{d.stops.map((s) => <li key={s.id} className="flex items-start gap-2.5"><MapPin size={20} aria-hidden className="mt-0.5 shrink-0 text-k-ink" /><span className="min-w-0 break-words"><b>{s.centre}</b>, {s.product}<span className="block text-mute whitespace-pre-line">{s.address}</span></span></li>)}</ol></section>)}</div></Card>}
            <Card title="Needs a service soon" note="Machines that you set up or looked after. A call now is better than a repair later" className="mt-4"><List rows={due} id={(r) => r.centre + r.serial} caption="Machines that need a service" empty="Nothing in the next 60 days." columns={[
                { title: 'Machine', cell: (r) => <span><b className="font-head text-lg break-words">{r.product}</b><span className="block text-mute">Number {r.serial}</span></span> }, { title: 'Centre', cell: (r) => <span className="break-words">{r.centre}<span className="block text-mute">{r.address}</span></span> },
                { title: 'Day', cell: (r) => <span className="flex flex-wrap gap-1.5"><span>{day(r.on)}</span>{r.on < today && <Pill area="support">Late</Pill>}</span> }, { title: '', right: true, cell: (r) => <a href={`tel:${r.phone}`} aria-label={`Call ${r.person} at ${r.centre}`} className="inline-flex min-h-11 items-center gap-2 rounded-2xl border-[1.5px] border-line px-3.5 font-semibold"><Phone size={18} aria-hidden />Call</a> },
            ]} /></Card>
            <Card title="Your loan machines" action={own === null ? <Button quiet icon={Plus} className="!min-h-11" onClick={() => setOwn('new')}>Add one</Button> : undefined} className="mt-4">
                {own === 'new' && <OwnForm start={null} branches={branches} today={today} onBack={() => setOwn(null)} />}
                {own && own !== 'new' && <OwnForm key={own} start={machines.find((m) => m.id === own) ?? null} branches={branches} today={today} onBack={() => setOwn(null)} />}
                <List rows={machines} id={(m) => m.id} caption="Loan machines" empty="With a loan machine a centre goes on working while you repair." columns={[
                    { title: 'Machine', cell: (m) => <span><b className="font-head text-lg break-words">{m.name}</b><span className="block text-mute">Number {m.serial}{branches.length > 1 && `, ${m.branchName}`}</span></span> }, { title: 'State', cell: (m) => <Pill area={{ home: 'money', away: 'store', repair: 'support' }[m.stage] as 'money'} icon={m.stage === 'home' ? BadgeCheck : m.stage === 'away' ? Truck : Wrench}>{{ home: 'Ready', away: 'Lent', repair: 'To repair' }[m.stage]}</Pill> },
                    { title: 'Value', cell: (m) => <span className="num">{money(m.value)}</span> }, { title: 'Its service', cell: (m) => day(m.good) }, { title: '', right: true, cell: (m) => <Button quiet className="!min-h-11" aria-label={`Change ${m.name}, ${m.serial}`} onClick={() => setOwn(m.id)}>Change</Button> },
                ]} />
            </Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {weeks.repair.concat(weeks.service).every((v) => v === 0) ? <Card title="Work per week"><p>The chart starts with your first finished work.</p></Card> : <ChartCard title="Work per week" note="Finished, last 8 weeks. Many repairs of one kind are a sign" first="Week" labels={weeks.labels} series={series}><ColumnChart labels={weeks.labels} series={series} label="Finished work per week" /></ChartCard>}
                {done.length > 0 && <Card title="Finished in the last 14 days"><ul className="grid gap-3">{done.map((j) => <li key={j.id} className="flex flex-wrap items-center gap-2.5"><span className="min-w-40 flex-1 break-words"><b>{kindTitle(j.kind)} {j.number}</b>, {j.product}<span className="block text-mute">{j.centre}</span></span>{j.stage === 'done' && !j.signed ? <Pill area="day">Not signed</Pill> : <JobPill stage={j.stage} side="vendor" />}{j.stage === 'done' && <Button quiet className="!min-h-11" aria-label={`Open report ${j.number}`} onClick={() => router.visit(`/vendor/service/${j.id}`)}>Report</Button>}</li>)}</ul></Card>}
            </div>
        </VendorShell>
    );
}
