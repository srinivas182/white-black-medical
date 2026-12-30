import { land } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { Banknote, Check, HandCoins, Hourglass, Package, Vault, ReceiptText, Settings, Smartphone, UserRound, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { BillList, type BillLine } from '@/kit/BillList';
import { CentreShell } from '@/kit/CentreShell';
import { BarList, ChartCard, ColumnChart } from '@/kit/charts';
import { money } from '@/kit/money';
import { MoneyChanges, type MoneyChange } from '@/kit/MoneyChanges';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

interface Waiting { id: string; patient: string; asker: string; discount: string; reason: string; total: number }
interface Refund { id: string; amount: number; reason: string; asker: string; bill: string; number: number; patient: string }
interface Props extends CentreFrame {
    refunds: Refund[]; changes: MoneyChange[];
    bills: BillLine[]; waiting: Waiting[]; /** Decisions and questions that wait. Null: not here. */ own: number | null; localMoney: boolean; onlyOpen: boolean; mayApprove: boolean; settings: { address: string; bank: string; percent: string } | null;
    numbers: { billedToday: number; receivedToday: number; open: number; openCount: number; ways: { name: string; value: number }[]; days: { labels: string[]; values: number[] } };
}

function SettingsForm({ settings, onDone }: { settings: NonNullable<Props['settings']>; onDone: () => void }) {
    const form = useForm(settings);
    const save = (e: FormEvent) => { e.preventDefault(); form.put('/centre/bills/settings', { onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') onDone(); } }); };
    return (
        <Card title="What stands on your bills" note="Your own name and your own account. Money never passes through us." className="lg:max-w-3xl lg:p-7">
            <form onSubmit={save} noValidate className="grid gap-5">
                <Field label="Address of the centre" htmlFor="address" error={form.errors.address}><textarea id="address" rows={3} value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} /></Field>
                <Field label="Bank details for a transfer" unit="if you want them on the bill" htmlFor="bank" error={form.errors.bank}><textarea id="bank" rows={3} value={form.data.bank} onChange={(e) => form.setData('bank', e.target.value)} /></Field>
                <Field label="Discount without asking" unit="percent" htmlFor="percent" error={form.errors.percent}>
                    <input id="percent" inputMode="decimal" className="sm:max-w-40" value={form.data.percent} onChange={(e) => form.setData('percent', e.target.value)} />
                    <p className="mt-1.5 text-mute">Reception may give up to this. Above it, you or the practice manager must say yes.</p>
                </Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} className="flex-1 sm:flex-none" disabled={form.processing}>Save</Button></div>
            </form>
        </Card>
    );
}

export default function Bills({ bills, waiting, refunds, changes, own, localMoney, onlyOpen, mayApprove, settings, numbers: n, ...frame }: Props) {
    const [setting, setSetting] = useState(() => new URLSearchParams(window.location.search).has('settings'));
    const [busy, setBusy] = useState(false);
    const answer = (id: string, yes: boolean) => router.post(`/centre/discounts/${id}`, { yes }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    const giveBack = (id: string, yes: boolean) => router.post(`/centre/refunds/${id}`, { yes }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    if (setting && settings) return <CentreShell at="bills" title="Bills" frame={frame}><SettingsForm settings={settings} onDone={() => setSetting(false)} /></CentreShell>;
    return (
        <CentreShell at="bills" title="Bills" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.openCount === 0 ? 'Everything is paid' : `${n.openCount} ${n.openCount === 1 ? 'bill is' : 'bills are'} still open`}</h2><p className="mt-1 text-lg">All money goes straight to your centre. Here you write it down.</p></div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:flex-auto">
                    {frame.owed !== null && <Button quiet icon={Package} onClick={() => router.visit('/centre/visit-packages')}>Paid ahead{frame.owed > 0 && ` (${frame.owed})`}</Button>}
                    {own !== null && <Button quiet icon={HandCoins} onClick={() => router.visit('/centre/bills/own')}>What patients pay{own > 0 && ` (${own})`}</Button>}
                    {localMoney && <Button quiet icon={Smartphone} onClick={() => router.visit('/centre/local-money')}>More ways to pay, and tax</Button>}
                    <Button quiet icon={Vault} onClick={() => router.visit('/centre/cash')}>Cash-up</Button>
                    {settings && <Button quiet icon={Settings} onClick={() => setSetting(true)}>Settings</Button>}
                    {frame.can.makeBills && <Button icon={UserRound} onClick={() => router.visit('/centre/patients')}>Choose a patient</Button>}
                </div>
            </section>
            <MoneyChanges changes={changes} />
            {waiting.length > 0 && (
                <Card title="Waiting for a yes" note={mayApprove ? 'The bill is made when you agree' : 'The owner or practice manager decides'} className="mt-4">
                    <ul className="grid gap-2.5">
                        {waiting.map((w) => (
                            <li key={w.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-k-tint p-3.5">
                                <span className="min-w-52 flex-1"><b className="font-head text-lg">{w.patient}</b><span className="block">Discount {w.discount.includes('%') ? w.discount : `${land().sign}${w.discount.replace(/^R\s*/i, '')}`}, then {money(w.total)} to pay</span><span className="block text-mute">{w.asker}: {w.reason}</span></span>
                                {mayApprove && <span className="flex gap-2.5 max-sm:w-full max-sm:*:flex-1"><Button quiet icon={X} disabled={busy} onClick={() => answer(w.id, false)} aria-label={`No to the discount for ${w.patient}`}>No</Button><Button icon={Check} disabled={busy} onClick={() => answer(w.id, true)} aria-label={`Yes to the discount for ${w.patient}`}>Yes</Button></span>}
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
            {refunds.length > 0 && (
                <Card title="Money to give back" note={mayApprove ? 'It goes to the card or account it came from' : 'The owner or practice manager decides'} className="mt-4">
                    <ul className="grid gap-2.5">
                        {refunds.map((r) => (
                            <li key={r.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-k-tint p-3.5">
                                <span className="min-w-52 flex-1"><b className="font-head text-lg">{money(r.amount)} to {r.patient}</b><span className="block">Bill {r.number}, paid online</span><span className="block text-mute">{r.asker}: {r.reason}</span></span>
                                {mayApprove && <span className="flex gap-2.5 max-sm:w-full max-sm:*:flex-1"><Button quiet icon={X} disabled={busy} onClick={() => giveBack(r.id, false)} aria-label={`No to giving money back to ${r.patient}`}>No</Button><Button icon={Check} disabled={busy} onClick={() => giveBack(r.id, true)} aria-label={`Yes to giving money back to ${r.patient}`}>Yes</Button></span>}
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
            <Tiles tiles={[
                { area: 'money', icon: Banknote, value: money(n.receivedToday), label: 'Received today', note: `${n.ways[0]?.name}: ${money(n.ways[0]?.value ?? 0)}` },
                { area: 'day', icon: ReceiptText, value: money(n.billedToday), label: 'Billed today' },
                { area: 'store', icon: Hourglass, value: money(n.open), label: 'Still open', note: `${n.openCount} ${n.openCount === 1 ? 'bill' : 'bills'}` },
                { area: 'support', icon: HandCoins, value: String(waiting.length), label: 'Discounts waiting', note: waiting.length ? 'Needs a yes or no' : 'Nothing to decide' },
            ]} />
            <Card title={onlyOpen ? 'Open bills' : 'Newest bills'} className="mt-4" action={<Button quiet className="!min-h-11 !px-3 !text-base" onClick={() => router.visit(onlyOpen ? '/centre/bills' : '/centre/bills?open=1', { preserveScroll: true })}>{onlyOpen ? 'Show all' : 'Only open'}</Button>}>
                <BillList bills={bills} empty={onlyOpen ? 'No open bills. Well done.' : 'No bills yet. Open a patient and tap Make a bill.'} />
                {bills.length === 30 && <p className="mt-3 text-mute">The newest 30 are shown. Older ones stand in the file of the patient.</p>}
            </Card>
            <div className="mt-4 grid gap-4 lg:grid-cols-2">
                <ChartCard title="Received" note="Per day, last 7 days" labels={n.days.labels} series={[{ name: 'Rand', values: n.days.values.map((v) => v / 100) }]} format={(v) => money(Math.round(v * 100))}><ColumnChart label="Received per day" labels={n.days.labels} series={[{ name: 'Rand', values: n.days.values.map((v) => v / 100) }]} format={(v) => money(Math.round(v * 100))} /></ChartCard>
                <Card title="How it came in today" note="All people together"><BarList rows={n.ways} format={money} /></Card>
            </div>
        </CentreShell>
    );
}
