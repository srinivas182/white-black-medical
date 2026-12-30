import { talkStates, type PartnerPage, type Paper, type TalkState } from '@bwm/domain/partners';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Banknote, Building2, Check, Clock, FileText, Pencil, Target } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { Few } from '@/kit/few';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import { AimLine, CentreList, FeeLines, MonthChart, TermCard } from '@/kit/partners';
import { small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Propose({ path, today, onDone }: { path: string; today: string; onDone: () => void }) {
    const form = useForm({ from: today.slice(0, 7), percent: '', once: '', months: '', target: '', words: '' });
    const box = (k: Exclude<keyof typeof form.data, 'words'>) => ({ id: `t-${k}`, value: form.data[k], onChange: (e: { target: { value: string } }) => { form.setData(k, e.target.value); form.clearErrors(k); } });
    return (
        <form noValidate className="mb-4 grid gap-3 rounded-2xl bg-k-tint p-3.5 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <Field label="From which month?" htmlFor="t-from" error={form.errors.from}><input type="month" min={today.slice(0, 7)} {...box('from')} /></Field>
            <Field label="Percent of what a centre pays us" unit="without VAT" htmlFor="t-percent" error={form.errors.percent}><input inputMode="decimal" maxLength={5} {...box('percent')} /></Field>
            <Field label="For how many months of a centre?" htmlFor="t-months" error={form.errors.months}><input inputMode="numeric" maxLength={3} {...box('months')} /></Field>
            <Field label="Once for each centre" unit="after its first payment" htmlFor="t-once" error={form.errors.once}><input inputMode="decimal" maxLength={12} {...box('once')} /></Field>
            <Field label="Target" unit="new centres in three months" htmlFor="t-target" error={form.errors.target}><input inputMode="numeric" maxLength={5} {...box('target')} /></Field>
            <div className="sm:col-span-2"><Field label="What does the partner do for it?" htmlFor="t-words" error={form.errors.words}><textarea id="t-words" rows={3} maxLength={600} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field></div>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Write it</Button></div>
        </form>
    );
}

function PaperLine({ x, path, pay, today }: { x: Paper; path: string; pay: boolean; today: string }) {
    const [open, setOpen] = useState(false);
    return (
        <li data-testid="paper" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="mb-2 flex flex-wrap items-center justify-between gap-2"><b className="font-head text-lg">Paper {x.number}, {money(x.total)}</b>{x.paid ? <Pill area="money" icon={Check}>Paid on {day(x.paid)}</Pill> : <Pill area="day" icon={Clock}>Not paid yet</Pill>}</div>
            <p className="mb-2 text-mute">Written by {x.by}, {day(x.on)}{x.paidBy && `. Paid by ${x.paidBy}`}</p><FeeLines lines={x.lines} caption={`Paper ${x.number}`} />
            {!x.paid && pay && (x.mine ? <p className="mt-2">You wrote it. Somebody else pays it at the bank and says so here.</p> : open ? <Few path={`${path}/papers/${x.id}/paid`} button="It is paid" onDone={() => setOpen(false)} words="Only after the bank has sent it. This program sends no money." boxes={[{ key: 'on', label: 'On which day?', date: { max: today }, first: today }]} /> : <Button className="mt-3" icon={Banknote} onClick={() => setOpen(true)} aria-label={`Say that paper ${x.number} is paid`}>We have paid it</Button>)}</li>
    );
}

export default function Partner({ page: p, may, ...frame }: HqFrame & { page: PartnerPage; may: { write: boolean; pay: boolean } }) {
    const [open, setOpen] = useState('');
    const path = `/hq/partners/${p.partner.id}`;
    const m = p.money;
    const works = p.partner.ended === null;
    const write = useForm({});
    const ending = p.centres.find((c) => c.id === open);
    return (
        <HqShell at="partners" title={p.partner.name} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/hq/partners')}>All partners</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{!works ? 'We do not work together any more' : m.terms.some((t) => t.state === 'hq') ? 'An agreement waits for a second person' : m.terms.some((t) => t.state === 'yes') ? 'We work together' : 'Write what you agree'}</h2><p className="mt-1 text-lg break-words">{p.partner.town}, partner since {day(p.partner.since)}.{p.partner.ended && ` Ended on ${day(p.partner.ended.on)} by ${p.partner.ended.by}: ${p.partner.ended.why}`}</p></section>
            <Tiles tiles={[{ area: 'centres', icon: Building2, value: String(p.numbers.centres), label: 'Centres', note: `${p.numbers.asked} ask to join` }, { area: 'support', icon: Target, value: p.aim.target > 0 ? `${p.aim.came} of ${p.aim.target}` : String(p.aim.came), label: 'New in three months' }, { area: 'day', icon: FileText, value: money(Math.max(0, m.open.total)), label: 'To write on a paper' }, { area: 'money', icon: Banknote, value: money(m.paid), label: 'Paid so far' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="store" title="What is agreed" note="Two people of HQ, then the partner" action={may.write && works && open !== 'terms' ? <Button quiet icon={Pencil} className={small} onClick={() => setOpen('terms')}>Write a new one</Button> : undefined}>
                    {open === 'terms' && <Propose path={`${path}/terms`} today={m.today} onDone={() => setOpen('')} />}
                    {m.terms.length === 0 ? <p>Nothing yet. Without an agreement there is no fee.</p> : <ul className="grid gap-3">{m.terms.map((t) => <TermCard key={t.id} t={t}>
                        <p className="text-mute">Written by {t.by}, {day(t.made)}</p>
                        {(t.state === 'hq' || t.state === 'partner') && (open === t.id ? <WordsForm path={`${path}/terms/${t.id}/off`} name="why" label="Why?" button="Take it back" onDone={() => setOpen('')} /> : <div className="flex flex-wrap gap-2.5">{t.state === 'hq' && may.pay && !t.mine && <Button icon={Check} className={small} onClick={() => write.post(`${path}/terms/${t.id}/agree`, { preserveScroll: true })}>I agree</Button>}<Button quiet className={small} onClick={() => setOpen(t.id)}>Take it back</Button></div>)}
                        {t.state === 'hq' && t.mine && <p>You wrote it. Somebody else who looks after invoices agrees.</p>}</TermCard>)}</ul>}</Card>
                <div className="grid gap-4">
                    <Card area="day" title="For the next paper" note={m.open.waits > 0 ? `${money(m.open.waits)} more when centres have paid` : 'Only what centres have paid'}>{m.open.ready.length === 0 ? <p>Nothing yet.</p> : <><FeeLines lines={m.open.ready} caption="For the next paper" /><p className="mt-2 flex justify-between"><b>Together</b><b className="num text-xl">{money(m.open.total)}</b></p>{may.pay && m.open.total > 0 && <Button icon={FileText} className="mt-3 max-sm:w-full" onClick={() => router.post(`${path}/papers`, { seen: m.open.total }, { preserveScroll: true })}>Write the paper</Button>}</>}</Card>
                    <Card area="money" title="Papers">{m.papers.length === 0 ? <p>No paper yet.</p> : <ul className="grid gap-3">{m.papers.map((x) => <PaperLine key={x.id} x={x} path={path} pay={may.pay} today={m.today} />)}</ul>}</Card>
                </div>
            </div>
            <Card area="centres" title="Centres" note="The owner decides if the set-up is shown here. HQ sees it under First steps" className="mt-4">
                {ending && <div className="mb-3 rounded-2xl bg-k-tint p-3.5"><p className="font-semibold break-words">{ending.name} does not count any more</p><WordsForm path={`${path}/centres/${ending.id}/end`} name="why" label="Why? Fees end with this month" button="End it" onDone={() => setOpen('')} /></div>}
                <CentreList centres={p.centres} end={may.write ? (c) => (c.ended ? null : <Button quiet className={small} aria-label={`End for ${c.name}`} onClick={() => setOpen(c.id)}>End it</Button>) : undefined} /></Card>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="support" title="People" action={may.write && works && open !== 'person' ? <Button quiet className={small} onClick={() => setOpen('person')}>Invite somebody</Button> : undefined}>{open === 'person' && <Few path={`${path}/people`} button="Invite" onDone={() => setOpen('')} boxes={[{ key: 'name', label: 'Name', most: 120 }, { key: 'phone', label: 'Phone number', most: 30 }]} />}
                    <List rows={p.people} id={(x) => x.id} caption="People" empty="Nobody." columns={[{ title: 'Name', cell: (x) => <span><b className="break-words">{x.name}</b><span className="block text-mute">{x.phone}</span></span> }, { title: 'State', cell: (x) => ({ active: 'Works', invited: 'Invited', over: 'Invitation is over' })[x.state] }, { title: '', right: true, cell: (x) => (may.write ? <Button quiet className={small} aria-label={`Stop the access of ${x.name}`} onClick={() => router.post(`${path}/people/${x.id}/stop`, {}, { preserveScroll: true })}>Stop</Button> : null) }]} /></Card>
                <div className="grid gap-4"><Card area="control" title="Their talks" note="How many. Which practices, only the partner sees"><AimLine a={p.aim} /><div className="mt-4"><BarList rows={(Object.keys(talkStates) as TalkState[]).map((s) => ({ name: talkStates[s].title, value: p.talks[s] }))} /></div></Card><MonthChart title="New centres" note="Last 6 months" name="New centres" m={p.months} /></div>
            </div>
            {may.write && works && <div className="mt-4">{open === 'end' ? <Card area="control" title="End this partner"><WordsForm path={`${path}/end`} name="why" label="Why? The partner does not read it" button="End the partner" onDone={() => setOpen('')} /></Card> : <Button quiet onClick={() => setOpen('end')}>End this partner</Button>}</div>}
        </HqShell>
    );
}
