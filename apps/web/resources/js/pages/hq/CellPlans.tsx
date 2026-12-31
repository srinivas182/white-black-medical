import { growthHead, growthYears, planLooks, planNext, type CellPlan, type Growth } from '@bwm/domain/cell-plans';
import { spaced } from '@bwm/domain/hosting';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Boxes, Check, CircleAlert, Coins, Copy, Hourglass, KeyRound, Rocket, Wallet } from 'lucide-react';
import { useState } from 'react';
import { ChartCard, LineChart } from '@/kit/charts';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { List } from '@/kit/List';
import { money } from '@/kit/money';
import { Chips, small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Prepare({ countries, country, onDone }: { countries: [string, string][]; country: string; onDone: () => void }) {
    const form = useForm({ title: '', name: '', address: '', country, place: '', test: '', person: '', phone: '' });
    type Key = 'title' | 'name' | 'address' | 'place' | 'person' | 'phone';
    const line = (k: Key, label: string, unit?: string) => <Field label={label} unit={unit} htmlFor={`plan-${k}`} error={form.errors[k]}><input id={`plan-${k}`} autoComplete="off" autoCapitalize={k === 'name' || k === 'address' ? 'none' : undefined} maxLength={k === 'address' ? 200 : 120} value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    return (
        <Card area="control" title="Prepare the next cell" note="Nothing is rented and nothing is started here" className="mt-4"><form noValidate className="grid gap-4 lg:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, test: d.test === '' ? null : d.test === 'yes' }) as never); form.post('/hq/cell-plans', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {line('title', 'Name for people', 'for example Cape Town 2')}{line('name', 'Short name', 'for example za-2')}{line('address', 'Address', 'begins with https://')}
            <Field label="Country" htmlFor="plan-country" error={form.errors.country}><select id="plan-country" value={form.data.country} onChange={(e) => form.setData('country', e.target.value)}>{countries.map(([c, t]) => <option key={c} value={c}>{t}</option>)}</select></Field>
            {line('place', 'Where do its servers stand?', 'town and country')}
            <Chips label="Who comes in?" options={[['no', 'Real centres'], ['yes', 'Only made-up ones']]} value={form.data.test} onPick={(v) => { form.setData('test', v); form.clearErrors('test'); }} error={form.errors.test} />
            {line('person', 'First person of HQ there')}{line('phone', 'Phone number of this person')}
            <div className="flex flex-wrap gap-2.5 lg:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>Prepare it</Button></div>
        </form></Card>
    );
}

function Code({ code, here }: { code: string; here: string }) {
    const [copied, setCopied] = useState(false);
    const words = `export CELL_ADMIN_USER=…  CELL_ADMIN_PASSWORD=…  CELL_CODE=${code}\nphp artisan cell:setup --plan=${here}`;
    return (
        <section data-testid="cell-code" className="mt-4 rounded-3xl bg-[#fff1cf] p-5"><h2 className="flex items-center gap-2 text-xl"><KeyRound aria-hidden />One command on the new server</h2><p className="mt-1">You see the code only now. Only the first server that uses it gets the plan. Never send it by email or WhatsApp.</p>
            <pre tabIndex={0} aria-label="The command" className="num my-3 rounded-2xl bg-white p-3.5 text-base break-all whitespace-pre-wrap">{words}</pre><Button quiet icon={Copy} onClick={() => void navigator.clipboard?.writeText(words).then(() => setCopied(true), () => undefined)}>{copied ? 'Copied' : 'Copy it'}</Button></section>
    );
}

function One({ p }: { p: CellPlan }) {
    const [no, setNo] = useState(false);
    const send = (what: string) => router.post(`/hq/cell-plans/${p.id}/${what}`, {}, { preserveScroll: false });
    return (
        <li data-testid="plan" className="grid content-start gap-2 rounded-2xl border-[1.5px] border-line p-4"><div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 basis-40 font-head text-xl break-words">{p.title}</b><Pill area={planLooks[p.state].area}>{planLooks[p.state].words}</Pill>{p.test && <Pill area="setup">Test cell</Pill>}</div>
            <dl className="grid gap-1">{([['Short name', p.name], ['Address', p.address], ['Country', p.country], ['Servers stand in', p.place], ['First person of HQ', p.person], ['Prepared by', `${p.by}, ${p.on}`], ...(p.yes ? [['Allowed by', `${p.yes.by}, ${p.yes.on}`]] : []), ...(p.taken ? [['Fetched', p.taken]] : [])] as [string, string][]).map(([t, v]) => <div key={t} className="flex flex-wrap justify-between gap-x-3"><dt className="text-mute">{t}</dt><dd className="min-w-0 break-all">{v}</dd></div>)}</dl>
            <p className="font-semibold">{planNext(p)}</p>
            {no ? <WordsForm path={`/hq/cell-plans/${p.id}/drop`} name="why" label="Why?" button="Take it back" onDone={() => setNo(false)} /> : <div className="flex flex-wrap gap-2.5">
                {p.state === 'asks' && !p.mine && <Button icon={Check} className={small} aria-label={`Allow ${p.title}`} onClick={() => send('allow')}>Allow it</Button>}
                {p.yes && <Button quiet className={small} aria-label={`Steps of ${p.title}`} onClick={() => router.visit(`/hq/cells/${p.name}/setup`)}>Its steps</Button>}
                {p.yes && <Button quiet className={small} aria-label={`New code for ${p.title}`} onClick={() => send('code')}>New code</Button>}
                <Button quiet className={small} aria-label={`Take back ${p.title}`} onClick={() => setNo(true)}>Take it back</Button></div>}</li>
    );
}

/** From one cell to ten and more: how many, what they cost, and the next one with a button. */
export default function CellPlans({ page: g, plans, countries, country, here, code, ...frame }: HqFrame & { page: Growth; plans: CellPlan[]; countries: [string, string][]; country: string; here: string; code: string | null }) {
    const [open, setOpen] = useState(false);
    const labels = g.steps.map((s) => (s >= 1000 ? `${s / 1000}k` : String(s)));
    const series = [{ name: 'One centre costs', values: g.chart ?? [] }];
    return (
        <HqShell at="updates" title="The next cells" frame={frame}>
            <div className="mb-3 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} className="!min-h-11" onClick={() => router.visit('/hq/cells')}>Cells</Button><Button quiet icon={Coins} className="!min-h-11" onClick={() => router.visit('/hq/room')}>Room and cost</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{growthHead(g)}</h2><p className="mt-1 max-w-[62ch] text-lg">We put at most {spaced(g.fits)} centres into one. When it breaks, all others go on.</p></div>{!open && <Button icon={Rocket} className="min-h-14 max-sm:w-full" onClick={() => setOpen(true)}>Prepare the next cell</Button>}</section>
            {code && <Code code={code} here={here} />}
            {open && <Prepare countries={countries} country={country} onDone={() => setOpen(false)} />}
            {plans.length > 0 && <Card area="control" title="On their way" className="mt-4"><ul className="grid gap-3 lg:grid-cols-2">{plans.map((p) => <One key={`${p.id}${p.state}`} p={p} />)}</ul></Card>}
            <div className="mt-4"><Chips label="For how many centres?" options={g.steps.filter((s) => s >= 1000).map((s) => [String(s), spaced(s)] as [string, string])} value={String(g.to)} onPick={(v) => router.get('/hq/cell-plans', { to: v }, { preserveScroll: true, preserveState: true })} /></div>
            <Tiles tiles={[{ area: 'centres', icon: Boxes, value: String(g.aim.cells), label: 'Cells', note: `${g.now.cells} today` }, { area: 'money', icon: Coins, value: g.aim.perCentre === null ? 'Not known' : money(g.aim.perCentre), label: 'One centre costs', note: 'a month' }, { area: 'store', icon: Wallet, value: g.aim.month === null ? 'Not known' : money(g.aim.month), label: 'All cells together', note: 'a month' }, { area: 'day', icon: Hourglass, value: growthYears(g) ?? 'Not known', label: 'At this pace', note: `${g.perWeek} new a week` }]} />
            {g.missing.length > 0 && <p className="mt-4 flex items-start gap-2 rounded-2xl bg-[#fff1cf] p-3.5"><CircleAlert size={22} aria-hidden className="mt-0.5 shrink-0" /><span className="min-w-0 break-words"><b>It costs more than this.</b> These prices are missing: {g.missing.join(', ')}. Type them under Room and cost.</span></p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {g.chart ? <ChartCard title="What one centre costs" note="In a month, by number of centres. Without VAT and without the work of people" first="Centres" labels={labels} series={series} format={(c) => money(c)}><LineChart labels={labels} series={series} format={(c) => money(c)} target={g.income === null ? undefined : { value: g.income, name: 'Brings' }} label={`One centre costs: ${g.steps.map((s, i) => `${money(g.chart![i]!)} with ${spaced(s)}`).join(', ')}.`} /></ChartCard>
                    : <Card title="What one centre costs"><p>Nothing was measured yet. It is counted each night.</p></Card>}
                <Card title="How it is counted"><ul className="grid list-disc gap-2 pl-5"><li>From the {spaced(g.measured)} centres of this cell last night, and the prices that HQ has typed.</li><li>Each cell costs the same, full or not. So one centre more than fits costs a whole new cell.</li><li>It counts on: twice as many centres need twice as much. Real centres can be different.</li><li>{g.income === null ? 'No invoice went out last month, so nobody can say what a centre brings.' : `A centre brought ${money(g.income)} last month, without VAT.`}</li></ul></Card>
            </div>
            <Card area="centres" title="The cells" note="With the bills of last month, as they were typed" className="mt-4"><List rows={g.cells} id={(c) => c.name} caption="The cells" empty="None." columns={[
                { title: 'Cell', cell: (c) => <span><b className="font-head text-lg break-words">{c.title}</b>{c.test && <span className="block text-mute">Only made-up centres</span>}</span> },
                { title: 'Centres', right: true, cell: (c) => `${spaced(c.used)} of ${spaced(c.room)}` }, { title: 'Bills', right: true, cell: (c) => (c.bill === null ? 'None typed' : money(c.bill)) }, { title: 'One centre', right: true, cell: (c) => (c.perCentre === null ? 'Not known' : <b>{money(c.perCentre)}</b>) },
            ]} /></Card>
        </HqShell>
    );
}
