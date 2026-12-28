import { land } from '@bwm/domain/place';
import type { Area } from '@bwm/design';
import { newKey } from '@bwm/domain/bill';
import { router, useForm } from '@inertiajs/react';
import { ArrowDownToLine, ArrowUpFromLine, Check, Landmark, Scale, Search, Undo2, Vault, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { differs } from '@/kit/DrawerWords';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, IconBox, Pill } from '@/kit/ui';

type What = 'bank' | 'count' | 'out' | 'in';
interface Move { id: string; kind: What | 'undo'; amount: number; note: string | null; day: string; by: string; undone: boolean; seenBy: string | null; late: boolean; mayCheck: boolean; mayUndo: boolean }
interface Props extends CentreFrame { balance: number; numbers: { onTheWay: number; onTheWayCount: number; late: number; banked: number; difference: number; counted: string | null }; moves: Move[] }

const kinds: Record<What, { title: string; note: string; label: string; button: string; icon: LucideIcon; area: Area }> = {
    bank: { title: 'To the bank', note: 'With the number of the slip', label: 'Number on the deposit slip', button: 'Write down the deposit', icon: Landmark, area: 'money' },
    count: { title: 'Count the safe', note: 'Is everything there?', label: 'Reason, if it differs', button: 'Save the count', icon: Scale, area: 'centres' },
    out: { title: 'Take out', note: 'Not for the bank', label: 'What for?', button: 'Write it down', icon: ArrowUpFromLine, area: 'day' },
    in: { title: 'Put in', note: 'For example change', label: 'What is it?', button: 'Write it down', icon: ArrowDownToLine, area: 'support' },
};
const words = (m: Move) => (m.kind === 'bank' ? 'To the bank' : m.kind === 'count' ? `Counted: ${differs(m.amount).toLowerCase()}` : m.kind === 'undo' ? 'Undone' : m.kind === 'out' ? 'Taken out' : 'Put in');
const looks: Record<Move['kind'], [LucideIcon, Area]> = { bank: [Landmark, 'money'], count: [Scale, 'centres'], out: [ArrowUpFromLine, 'day'], in: [ArrowDownToLine, 'support'], undo: [Undo2, 'control'] };

function Write({ balance }: { balance: number }) {
    const form = useForm<{ what: What; amount: string; note: string; key: string }>({ what: 'bank', amount: '', note: '', key: newKey() });
    const k = kinds[form.data.what];
    return (
        <Card title="What happens with the cash?">
            <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/centre/safe', { preserveScroll: true, onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') form.setData((d) => ({ ...d, amount: '', note: '', key: newKey() })); } }); }}>
                <div role="group" aria-label="What happens with the cash?" className="grid gap-2.5 sm:grid-cols-2">{(Object.keys(kinds) as What[]).map((w) => <Choice key={w} on={form.data.what === w} onPick={() => { form.clearErrors(); form.setData('what', w); }} title={kinds[w].title} note={kinds[w].note} icon={kinds[w].icon} area={kinds[w].area} />)}</div>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label={form.data.what === 'count' ? 'Counted, all together' : 'Amount'} unit={`${land().moneyName}`} htmlFor="amount" error={form.errors.amount}><input id="amount" inputMode="decimal" autoComplete="off" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></Field>
                    <Field label={k.label} htmlFor="note" error={form.errors.note}><input id="note" autoComplete="off" maxLength={200} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field>
                </div>
                <div className="flex flex-wrap gap-2.5">{form.data.what === 'bank' && balance > 0 && <Button quiet onClick={() => form.setData('amount', String(balance / 100).replace('.', ','))}>All of it: {money(balance)}</Button>}<Button type="submit" icon={Check} className="flex-1 sm:flex-none" disabled={form.processing}>{k.button}</Button></div>
            </form>
        </Card>
    );
}

export default function Safe({ balance, numbers: n, moves, ...frame }: Props) {
    const [busy, setBusy] = useState(false);
    const send = (id: string, what: 'undo' | 'seen') => router.post(`/centre/safe/${id}/${what}`, {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    return (
        <CentreShell at="bills" title="Safe and bank" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><p className="text-lg">Should be in the safe now</p><h2 className="num text-5xl lg:text-6xl">{money(balance)}</h2><p className="mt-1.5 text-lg">Counted drawers bring it in. The cash for change stays in the drawers.</p></div>
                <Button quiet icon={Vault} className="max-sm:w-full" onClick={() => router.visit('/centre/cash')}>Cash-up</Button>
            </section>
            {n.late > 0 && <p role="alert" className="mt-4 rounded-3xl bg-[#fff1cf] p-4 text-lg"><b>{n.late === 1 ? 'One deposit is' : `${n.late} deposits are`} not found at the bank after 3 days.</b> Look at the bank statement.</p>}
            <Tiles tiles={[
                { area: 'centres', icon: Vault, value: money(balance), label: 'In the safe', note: n.counted ? `Counted ${day(n.counted)}` : 'Not counted yet' },
                { area: 'day', icon: Search, value: money(n.onTheWay), label: 'On the way', note: `${n.onTheWayCount} not seen at the bank` },
                { area: 'money', icon: Landmark, value: money(n.banked), label: 'To the bank', note: 'Last 30 days' },
                { area: 'store', icon: Scale, value: money(n.difference), label: 'Safe differed', note: 'Last 30 days' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1fr_1.2fr]">
                <Write balance={balance} />
                <Card title="History" note="Nothing is ever changed or taken away here">
                    {moves.length === 0 && <p>Nothing yet. Count the safe once, then start.</p>}
                    <ul className="grid gap-2.5">
                        {moves.map((m) => (
                            <li key={m.id} className={`rounded-2xl border-[1.5px] p-3 ${m.late && m.mayUndo ? 'border-warn' : 'border-line'}`}>
                                <div className="flex items-start gap-3">
                                    <IconBox icon={looks[m.kind][0]} area={looks[m.kind][1]} />
                                    <span className="min-w-0 flex-1"><b className="font-head text-lg">{words(m)}</b><span className="block text-mute">{day(m.day)}, {m.by}{m.note && `. ${m.kind === 'bank' ? 'Slip ' : ''}${m.note}`}</span>
                                        {m.kind === 'bank' && !m.undone && <span className="mt-1.5 block">{m.seenBy ? <><Pill area="money" icon={Check}>At the bank</Pill><span className="block text-mute">Seen by {m.seenBy}</span></> : <Pill area="day">Not seen yet</Pill>}</span>}
                                        {m.undone && <span className="mt-1.5 block"><Pill area="control">Undone</Pill></span>}
                                    </span>
                                    <b className="num whitespace-nowrap text-lg">{money(m.amount)}</b>
                                </div>
                                {(m.mayCheck || m.mayUndo) && <div className="mt-3 flex flex-wrap gap-2 max-sm:*:flex-auto">{m.mayCheck && <Button icon={Check} className="!min-h-11 !text-base" disabled={busy} onClick={() => send(m.id, 'seen')} aria-label={`I see ${money(-m.amount)} on the bank statement`}>I see it at the bank</Button>}{m.mayUndo && <Button quiet icon={Undo2} className="!min-h-11 !text-base" disabled={busy} onClick={() => send(m.id, 'undo')} aria-label={`Undo ${money(Math.abs(m.amount))} of ${day(m.day)}`}>Undo</Button>}</div>}
                            </li>
                        ))}
                    </ul>
                </Card>
            </div>
        </CentreShell>
    );
}
