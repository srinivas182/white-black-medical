import { levelsMost, levelsOpen, percent, planSays, readPercents, together, type AgentPlan } from '@bwm/domain/agents';
import { router, useForm } from '@inertiajs/react';
import { Banknote, Building2, Check, FileText, Lock, Megaphone, Pencil, Search } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Row { id: string; name: string; town: string; code: string; ended: boolean; people: number; centres: number; open: number; bank: boolean }
interface Unpaid { id: string; agent: string; agentId: string; number: number; on: string; total: number; by: string; mine: boolean; bank: { holder: string; bank: string; branch: string; account: string } | null }
interface Page { find: string; at: number; last: number; found: number; agents: Row[]; numbers: { agents: number; centres: number; unpaid: number; paid: number }; unpaid: Unpaid[]; plans: AgentPlan[]; today: string }

function Plan({ today, late, running, onDone }: { today: string; /** Agents have centres already, so the next plan begins next month. */ late: boolean; running: AgentPlan | undefined; onDone: () => void }) {
    const next = new Date(Date.UTC(Number(today.slice(0, 4)), Number(today.slice(5, 7)), 1)).toISOString().slice(0, 7);
    const first = late ? next : today.slice(0, 7);
    const [boxes, setBoxes] = useState<string[]>(() => Array.from({ length: levelsOpen }, (_, i) => (running?.percents[i] ? String(running.percents[i]).replace('.', ',') : '')));
    const form = useForm<{ from: string; months: string; words: string; percents: number[] }>({ from: first, months: running ? String(running.months) : '', words: '', percents: [] });
    const said = readPercents(boxes);
    const sum = said === null ? null : together(said);
    const bad = said === null ? 'Type numbers from 0 to 100, for example 7,5.' : sum! > 100 ? 'All levels together cannot be more than 100%.' : (Object.entries(form.errors).find(([k]) => k.startsWith('percents'))?.[1] ?? '');
    return (
        <form noValidate className="mb-4 grid gap-4 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); if (said === null || sum! > 100) return; form.transform((d) => ({ ...d, percents: said })); form.post('/hq/agents/plans', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <fieldset><legend className="font-semibold">Percent for each level, of what a centre has paid without VAT</legend>
                <div className="mt-2 grid grid-cols-2 gap-2.5 sm:grid-cols-5">{boxes.map((b, i) => <Field key={i} label={`Level ${i + 1}`} htmlFor={`level-${i + 1}`}><input id={`level-${i + 1}`} inputMode="decimal" maxLength={5} value={b} placeholder="0" onChange={(e) => setBoxes(boxes.map((x, n) => (n === i ? e.target.value : x)))} /></Field>)}</div>
                <p className="mt-2 flex items-center gap-2 text-mute"><Lock size={18} aria-hidden className="shrink-0" />Levels {levelsOpen + 1} to {levelsMost} are locked. A lawyer has to agree to them first.</p>{wrong(bad)}</fieldset>
            {sum !== null && sum > 0 && sum <= 100 && <p className="rounded-2xl bg-white p-3.5" aria-live="polite">Of each {money(100_000)} without VAT, agents get at most <b className="num">{money(Math.round(sum * 1000))}</b> and <b className="num">{money(100_000 - Math.round(sum * 1000))}</b> stays with us.</p>}
            <div className="grid gap-3 sm:grid-cols-2"><Field label="From which month?" htmlFor="p-from" error={form.errors.from}><input id="p-from" type="month" min={first} value={form.data.from} onChange={(e) => { form.setData('from', e.target.value); form.clearErrors('from'); }} /></Field>
                <Field label="For how many months of a centre?" unit="0: as long as it pays" htmlFor="p-months" error={form.errors.months}><input id="p-months" inputMode="numeric" maxLength={3} value={form.data.months} onChange={(e) => { form.setData('months', e.target.value); form.clearErrors('months'); }} /></Field></div>
            <Field label="What was discussed, and with whom?" htmlFor="p-words" error={form.errors.words}><textarea id="p-words" rows={3} maxLength={600} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Write the plan</Button></div>
        </form>
    );
}

const looks = { hq: ['day', 'Waits for a second person'], yes: ['money', 'Agreed'], no: ['setup', 'Does not count'] } as const;

/** The one who pays ticks what the bank has sent, and types the day once. */
function Pay({ rows, today, pay }: { rows: Unpaid[]; today: string; pay: boolean }) {
    const form = useForm<{ papers: string[]; on: string }>({ papers: [], on: today });
    const sum = rows.filter((r) => form.data.papers.includes(r.id)).reduce((a, r) => a + r.total, 0);
    if (rows.length === 0) return <p>Nothing waits for the bank.</p>;
    return (
        <form noValidate onSubmit={(e) => { e.preventDefault(); form.post('/hq/agents/papers/paid', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) form.reset(); } }); }}>
            <ul className="grid gap-2.5 lg:grid-cols-2">{rows.map((r) => <li key={r.id} data-testid="unpaid" className="rounded-2xl border-[1.5px] border-line p-3.5"><label className="flex items-start gap-3">{pay && !r.mine && <input type="checkbox" className="mt-1 !size-6 !min-h-0 shrink-0" checked={form.data.papers.includes(r.id)} onChange={(e) => { form.setData('papers', e.target.checked ? [...form.data.papers, r.id] : form.data.papers.filter((x) => x !== r.id)); form.clearErrors(); }} />}
                <span className="min-w-0 flex-1"><span className="flex flex-wrap justify-between gap-2"><b className="font-head text-lg break-words">{r.agent}</b><b className="num text-lg">{money(r.total)}</b></span>
                    {r.bank && <span className="num block break-words">{r.bank.holder}, {r.bank.bank}, branch {r.bank.branch}, account {r.bank.account}</span>}<span className="block text-mute">Paper {r.number}, written by {r.by} on {day(r.on)}{r.mine && '. You wrote it, so somebody else pays it'}</span></span></label></li>)}</ul>
            {pay && form.data.papers.length > 0 && <div className="mt-3 flex flex-wrap items-end gap-3 rounded-2xl bg-k-tint p-3.5"><Field label="Sent by the bank on" htmlFor="paid-on" error={form.errors.on ?? Object.values(form.errors)[0]}><input id="paid-on" type="date" max={today} value={form.data.on} onChange={(e) => form.setData('on', e.target.value)} /></Field><Button type="submit" icon={Banknote} disabled={form.processing}>{money(sum)} is paid</Button><p className="basis-full">Only after the bank has sent it. This program sends no money.</p></div>}
        </form>
    );
}

export default function Agents({ page: p, may, ...frame }: HqFrame & { page: Page; may: { write: boolean; pay: boolean } }) {
    const [open, setOpen] = useState('');
    const [find, setFind] = useState(p.find);
    const go = useForm({});
    const now = p.plans.filter((x) => x.state === 'yes' && x.from <= p.today).sort((a, b) => b.from.localeCompare(a.from))[0];
    const agreed = p.plans.find((x) => x.state === 'yes' && x.id !== '');
    const counts = now ?? agreed;
    const waiting = p.plans.some((x) => x.state === 'hq');
    const visit = (at: number) => router.get('/hq/agents', { ...(find.trim() && { find: find.trim() }), ...(at > 1 && { page: at }) }, { preserveScroll: at > 1 });
    return (
        <HqShell at="agents" title="Agents" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{waiting ? 'A plan waits for a second person' : `${p.numbers.centres} ${p.numbers.centres === 1 ? 'centre' : 'centres'} came through agents`}</h2><p className="mt-1 max-w-[62ch] text-lg">Commission comes only out of package money that a centre has paid to us. Nobody earns because an agent joined.</p></section>
            <Tiles tiles={[{ area: 'store', icon: Megaphone, value: String(p.numbers.agents), label: 'Agents' }, { area: 'centres', icon: Building2, value: String(p.numbers.centres), label: 'Centres through them' }, { area: 'day', icon: FileText, value: money(p.numbers.unpaid), label: 'Written, not paid' }, { area: 'money', icon: Banknote, value: money(p.numbers.paid), label: 'Paid so far' }]} />
            {may.write && <div className="mt-4"><Button quiet icon={Megaphone} onClick={() => router.visit('/hq/share-library')}>Share and Earn library</Button></div>}
            <Card area="money" title="Commission plan" note="The same for all agents. Two people of HQ" className="mt-4" action={may.write && open !== 'plan' ? <Button quiet icon={Pencil} className={small} onClick={() => setOpen('plan')}>Write a plan</Button> : undefined}>
                {open === 'plan' && <Plan today={p.today} late={agreed !== undefined || p.numbers.centres > 0} running={counts} onDone={() => setOpen('')} />}
                <ul className="grid gap-3 lg:grid-cols-2">{p.plans.map((x) => <li key={x.id || 'start'} data-testid="plan" className="grid content-start gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg">From {day(x.from)}</b><Pill area={looks[x.state][0]}>{x === now ? 'Counts now' : looks[x.state][1]}</Pill></div>
                    <p className="break-words first-letter:uppercase">{planSays(x)}. Together {percent(together(x.percents))}.</p><p className="break-words whitespace-pre-line text-mute">{x.words}</p><p className="text-mute">{x.id ? `Written by ${x.by}` : 'It stands in the program'}{x.second && `, agreed by ${x.second}`}</p>
                    {x.state === 'hq' && (open === x.id ? <WordsForm path={`/hq/agents/plans/${x.id}/off`} name="why" label="Why?" button="Take it back" onDone={() => setOpen('')} /> : <div className="flex flex-wrap items-center gap-2.5">{may.pay && !x.mine && <Button icon={Check} className={small} onClick={() => go.post(`/hq/agents/plans/${x.id}/agree`, { preserveScroll: true })}>I agree</Button>}<Button quiet className={small} onClick={() => setOpen(x.id)}>Take it back</Button>{x.mine && <p>Somebody else who looks after invoices agrees.</p>}</div>)}</li>)}</ul></Card>
            <Card area="day" title="Papers for the bank" note="One person writes them, another one pays" className="mt-4" action={may.pay ? <Button quiet icon={FileText} className={small} disabled={go.processing} onClick={() => go.post('/hq/agents/papers', { preserveScroll: true })}>Write all papers</Button> : undefined}><Pay key={p.unpaid.map((x) => x.id).join()} rows={p.unpaid} today={p.today} pay={may.pay} /></Card>
            <Card area="store" title="Agents" note="The newest first. Nobody is ranked" className="mt-4">
                <form className="mb-3 flex flex-wrap items-end gap-2.5" role="search" onSubmit={(e) => { e.preventDefault(); visit(1); }}><div className="min-w-56 flex-1 sm:max-w-sm"><Field label="Find by phone number, code or town" htmlFor="find"><input id="find" type="search" maxLength={60} value={find} onChange={(e) => setFind(e.target.value)} /></Field></div><Button type="submit" quiet icon={Search}>Find</Button></form>
                <List rows={p.agents} id={(x) => x.id} caption="Agents" empty={p.find ? 'Nobody found.' : 'No agent yet.'} columns={[
                    { title: 'Name', cell: (x) => <span><b className="font-head text-lg break-words">{x.name}</b><span className="block text-mute">{x.town}, {x.code}</span></span> }, { title: 'People in 30 days', right: true, cell: (x) => x.people }, { title: 'Centres', right: true, cell: (x) => x.centres },
                    { title: 'For the next paper', right: true, cell: (x) => <span>{money(x.open)}{x.open > 0 && !x.bank && <span className="block text-mute">No bank account</span>}</span> }, { title: 'State', cell: (x) => (x.ended ? <Pill area="setup">Stopped</Pill> : <Pill area="money">Works</Pill>) },
                    { title: '', right: true, cell: (x) => <Button quiet className={small} aria-label={`Open ${x.name}`} onClick={() => router.visit(`/hq/agents/${x.id}`)}>Open</Button> }]} />
                {p.last > 1 && <div className="mt-3 flex items-center justify-between gap-2"><Button quiet disabled={p.at <= 1} onClick={() => visit(p.at - 1)}>Newer</Button><p>{p.at} of {p.last}</p><Button quiet disabled={p.at >= p.last} onClick={() => visit(p.at + 1)}>Older</Button></div>}</Card>
        </HqShell>
    );
}
