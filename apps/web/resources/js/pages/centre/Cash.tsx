import { land } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { Banknote, Landmark, Printer, ReceiptText, Scale, Target, Vault } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { DrawerPill, Difference, differs, type DrawerLine } from '@/kit/DrawerWords';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

interface Props extends CentreFrame {
    limit: { cents: number; maySet: boolean }; mayPrint: boolean; mine: DrawerLine | null; mayStart: boolean; lastFloat: number; all: boolean; waiting: (DrawerLine & { mayAnswer: boolean })[]; open: DrawerLine[]; history: DrawerLine[];
    numbers: { open: number; waiting: number; toSafe: number; closed: number; right: number; difference: number };
    days: { labels: string[]; values: number[] }; people: { name: string; value: number; note: string }[];
}
const go = (id: string) => router.visit(`/centre/cash/${id}`);

function Start({ last }: { last: number }) {
    const form = useForm({ amount: String(last / 100).replace('.', ',') });
    return (
        <form noValidate onSubmit={(e) => { e.preventDefault(); form.post('/centre/cash'); }} className="flex flex-wrap items-end gap-3 max-sm:w-full">
            <div className="min-w-48 flex-1"><Field label="Cash for change" unit={`${land().moneyName}`} htmlFor="amount" error={form.errors.amount}><input id="amount" inputMode="decimal" autoComplete="off" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></Field></div>
            <Button type="submit" icon={Vault} className="max-sm:w-full" disabled={form.processing}>Start my drawer</Button>
        </form>
    );
}

function Limit({ cents }: { cents: number }) {
    const form = useForm({ limit: String(cents / 100).replace('.', ',') });
    return (
        <Card title="Small differences" note="Up to this amount a person finishes the own drawer with a reason, without a yes. Three times in 30 days. 0 means: always ask.">
            <form noValidate className="flex flex-wrap items-end gap-3" onSubmit={(e) => { e.preventDefault(); form.put('/centre/cash/limit', { preserveScroll: true }); }}><div className="min-w-40 flex-1"><Field label="Up to" unit={`${land().moneyName}, 100 at most`} htmlFor="limit" error={form.errors.limit}><input id="limit" inputMode="decimal" autoComplete="off" value={form.data.limit} onChange={(e) => form.setData('limit', e.target.value)} /></Field></div><Button quiet type="submit" disabled={form.processing}>Save the limit</Button></form>
        </Card>
    );
}

export default function Cash({ limit, mayPrint, mine, mayStart, lastFloat, all, waiting, open, history, numbers: n, days, people, ...frame }: Props) {
    const busy = mine !== null && mine.state !== 'waiting';
    const title = mine?.state === 'counted' ? `${differs(mine.difference ?? 0)} in your drawer` : mine?.state === 'open' ? 'Your drawer is open' : mayStart ? 'Start your shift' : 'Cash-up';
    const text = mine?.state === 'counted' ? 'Count again, or say why.' : mine?.state === 'open' ? `Since ${mine.openedAt}, ${day(mine.openedDay)}. Count it at the end of your shift.` : mine?.state === 'waiting' ? 'Your last drawer waits for a yes. You can start a new one.' : mayStart ? 'Count the change that you start with.' : 'All drawers of this centre.';
    return (
        <CentreShell at="bills" title="Cash-up" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{title}</h2><p className="mt-1 text-lg">{text}</p></div>
                {mayPrint && <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto"><Button quiet icon={Landmark} onClick={() => router.visit('/centre/safe')}>Safe and bank</Button><Button quiet icon={Printer} onClick={() => router.visit('/centre/cash/paper')}>Print the day</Button></div>}
                {busy ? <Button icon={Scale} className="max-sm:w-full" onClick={() => go(mine.id)}>{mine.state === 'open' ? 'Count my drawer' : 'Look at it'}</Button> : mayStart && <Start last={lastFloat} />}
            </section>
            {waiting.length > 0 && (
                <Card title="Waiting for a yes" note="Somebody else than the person of the drawer decides" className="mt-4">
                    <ul className="grid gap-2.5">
                        {waiting.map((w) => (
                            <li key={w.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-k-tint p-3.5">
                                <span className="min-w-52 flex-1"><b className="font-head text-lg">{w.person}: {differs(w.difference ?? 0)}</b><span className="block">{w.reason}</span><span className="block text-mute">{day(w.day ?? w.openedDay)}, counted {money(w.total ?? 0)}</span></span>
                                <Button quiet={!w.mayAnswer} className="max-sm:w-full" onClick={() => go(w.id)} aria-label={`Open the drawer of ${w.person}`}>{w.mayAnswer ? 'Look and decide' : 'Open'}</Button>
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
            <Tiles tiles={[
                { area: 'money', icon: Banknote, value: money(n.toSafe), label: 'To the safe today', note: 'Without the change' },
                { area: 'centres', icon: Vault, value: String(n.open), label: 'Open now', note: n.waiting ? `${n.waiting} waiting for a yes` : 'Nothing waits for a yes' },
                { area: 'support', icon: Target, value: n.closed ? `${n.right} of ${n.closed}` : '0', label: 'Drawers right', note: 'Last 30 days' },
                { area: 'store', icon: Scale, value: money(n.difference), label: 'Difference', note: 'Last 30 days, all together' },
            ]} />
            {open.length > 0 && (
                <Card title="Still open" note="Did somebody leave without counting? You can count it." className="mt-4">
                    <ul className="grid gap-2.5 sm:grid-cols-2">{open.map((o) => <li key={o.id} className="flex items-center gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="flex-1"><b className="font-head text-lg">{o.person}</b><span className="block text-mute">Since {o.openedAt}, {day(o.openedDay)}</span></span><Button quiet onClick={() => go(o.id)} aria-label={`Open the drawer of ${o.person}`}>Open</Button></li>)}</ul>
                </Card>
            )}
            <Card title="Last drawers" note={all ? 'Of everybody' : 'Your own'} className="mt-4">
                <List rows={history} id={(d) => d.id} caption="Last drawers" empty="No drawer has been counted yet." columns={[
                    { title: 'Name', cell: (d) => <b className="font-head text-lg">{d.person}</b> },
                    { title: 'Day', cell: (d) => day(d.day ?? d.openedDay) },
                    { title: 'Counted', right: true, cell: (d) => money(d.total ?? 0) },
                    { title: 'Result', cell: (d) => <Difference cents={d.difference} /> },
                    { title: 'State', cell: (d) => <DrawerPill state={d.state} /> },
                    { title: '', right: true, cell: (d) => <Button quiet className="!min-h-11" onClick={() => go(d.id)} aria-label={`Open the drawer of ${d.person}, ${day(d.day ?? d.openedDay)}`}>Open</Button> },
                ]} />
            </Card>
            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                <ChartCard title="To the safe" note="Cash per day, last 7 days" labels={days.labels} series={[{ name: 'Rand', values: days.values.map((v) => v / 100) }]} format={(v) => money(Math.round(v * 100))}><ColumnChart label="Cash to the safe per day" labels={days.labels} series={[{ name: 'Rand', values: days.values.map((v) => v / 100) }]} format={(v) => money(Math.round(v * 100))} /></ChartCard>
                <Card title="Drawers that were right" note="Per person, last 30 days">{people.length === 0 ? <p>No drawer has been counted yet.</p> : <BarList rows={people} max={100} format={(v) => `${v}%`} />}</Card>
            </div>
            {limit.maySet && <div className="mt-4 lg:max-w-3xl"><Limit cents={limit.cents} /></div>}
            <Button quiet icon={ReceiptText} className="mt-4 max-sm:w-full" onClick={() => router.visit('/centre/bills')}>Bills</Button>
        </CentreShell>
    );
}
