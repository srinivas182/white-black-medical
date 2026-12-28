import { land } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { countTotal, piecesOf } from '@bwm/domain/drawer';
import { router, useForm } from '@inertiajs/react';
import { ArrowDownToLine, ArrowUpFromLine, Check, RotateCcw, Scale, Vault } from 'lucide-react';
import { useState, type KeyboardEvent } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { DrawerPill, Difference, differs, type DrawerLine } from '@/kit/DrawerWords';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button, Card, Field } from '@/kit/ui';

interface Full extends DrawerLine {
    pieces: number[]; note: string | null; byItself: boolean; decidedBy: string | null; may: { count: boolean; /** Small: a reason is enough. */ finish: boolean; move: boolean; answer: boolean };
    moves: { id: string; amount: number; reason: string; time: string }[];
    counted: null | {
        cash: number; expected: number; total: number; toSafe: number; ways: { name: string; value: number }[]; payments: { id: string; number: number; bill: string; billNumber: number | null; amount: number; time: string }[];
        counts: { id: string; total: number; difference: number; by: string; time: string; pieces: { cents: number; n: number }[] }[];
    };
}

function Count({ drawer: d }: { drawer: Full }) {
    const [typed, setTyped] = useState<Record<string, string>>({});
    const form = useForm({ key: newKey(), pieces: {} as Record<string, number> });
    const total = countTotal(typed);
    const next = (e: KeyboardEvent<HTMLInputElement>, i: number) => { const to = document.getElementById(`piece-${i + 1}`); if (e.key === 'Enter' && to) { e.preventDefault(); to.focus(); } };
    const problem = total === null ? 'Type whole numbers only, up to 9999.' : Object.values(form.errors)[0];
    return (
        <Card title={d.state === 'open' ? 'How many are in the drawer?' : 'Count again'} note="Leave empty what is not there. The cash for change counts too.">
            <form noValidate onSubmit={(e) => { e.preventDefault(); if (total === null) return; form.transform((f) => ({ ...f, pieces: piecesOf(typed) })); form.post(`/centre/cash/${d.id}/counts`); }}>
                <div className="grid gap-x-8 gap-y-2 sm:grid-cols-2">
                    {d.pieces.map((c, i) => (
                        <div key={c} className="flex items-center gap-3">
                            <label htmlFor={`piece-${i}`} className="num w-16 text-xl">{c < 100 ? `${c}c` : money(c)}</label>
                            <input id={`piece-${i}`} inputMode="numeric" autoComplete="off" enterKeyHint="next" className="!w-24 text-center" value={typed[c] ?? ''} onChange={(e) => { form.clearErrors(); setTyped({ ...typed, [c]: e.target.value }); }} onKeyDown={(e) => next(e, i)} />
                            <span className="flex-1 text-right tabular-nums text-mute">{/^\d+$/.test(typed[c] ?? '') ? money(c * Number(typed[c])) : ''}</span>
                        </div>
                    ))}
                </div>
                {problem && <p role="alert" className="mt-3 font-semibold text-bad">{problem}</p>}
                <div className="hero mt-5 flex flex-wrap items-center gap-4 rounded-2xl p-4">
                    <p className="flex-1" aria-live="polite"><span className="block">Together</span><b className="num text-3xl">{money(total ?? 0)}</b></p>
                    <Button type="submit" icon={Scale} className="max-sm:w-full" disabled={form.processing || total === null}>This is my count</Button>
                </div>
            </form>
        </Card>
    );
}

function Move({ drawer }: { drawer: Full }) {
    const form = useForm({ key: newKey(), amount: '', out: true, reason: '' });
    return (
        <Card title="Cash without a bill" note="For example milk, or change from the bank">
            <form noValidate onSubmit={(e) => { e.preventDefault(); form.post(`/centre/cash/${drawer.id}/moves`, { preserveScroll: true, onSuccess: () => form.setData({ key: newKey(), amount: '', out: true, reason: '' }) }); }} className="grid gap-3.5">
                <div role="group" aria-label="Added or taken out?" className="grid grid-cols-2 gap-2">{([[true, 'Taken out'], [false, 'Added']] as const).map(([v, t]) => <button key={t} type="button" aria-pressed={form.data.out === v} onClick={() => form.setData('out', v)} className={`min-h-12 rounded-full border-2 font-semibold ${form.data.out === v ? 'border-k bg-k text-white' : 'border-line'}`}>{t}</button>)}</div>
                <Field label="Amount" unit={`${land().moneyName}`} htmlFor="move" error={form.errors.amount}><input id="move" inputMode="decimal" autoComplete="off" value={form.data.amount} onChange={(e) => form.setData('amount', e.target.value)} /></Field>
                <Field label="What for?" htmlFor="for" error={form.errors.reason}><input id="for" autoComplete="off" value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} /></Field>
                <Button quiet type="submit" icon={form.data.out ? ArrowUpFromLine : ArrowDownToLine} disabled={form.processing}>Write it down</Button>
            </form>
        </Card>
    );
}

function Reason({ drawer: d }: { drawer: Full }) {
    const form = useForm({ reason: '' });
    return (
        <Card title="Say why" note={d.may.finish ? 'This is a small difference. Your reason is enough.' : 'The owner or practice manager reads it and decides.'}>
            <form noValidate onSubmit={(e) => { e.preventDefault(); form.post(`/centre/cash/${d.id}/reason`); }} className="grid gap-3.5">
                <Field label="Reason" htmlFor="reason" error={form.errors.reason}><textarea id="reason" rows={2} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} placeholder="For example: gave wrong change" /></Field>
                <Button type="submit" icon={Check} disabled={form.processing}>{d.may.finish ? 'Finish my drawer' : 'Send for a yes'}</Button>
            </form>
        </Card>
    );
}

function Answer({ drawer: d }: { drawer: Full }) {
    const form = useForm({ yes: true, note: '' });
    const [back, setBack] = useState(false);
    const send = (yes: boolean) => { form.transform((f) => ({ ...f, yes })); form.post(`/centre/cash/${d.id}/answer`); };
    return (
        <Card title="Do you agree?" note={`${d.person}: ${d.reason ?? ''}`}>
            {back && <div className="mb-3.5"><Field label="What should be looked at again?" htmlFor="note" error={form.errors.note}><input id="note" autoComplete="off" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></Field></div>}
            <div className="flex flex-wrap gap-2.5 *:flex-auto">
                {back ? <><Button quiet onClick={() => setBack(false)}>Back</Button><Button icon={RotateCcw} disabled={form.processing} onClick={() => send(false)}>Send back</Button></>
                    : <><Button quiet icon={RotateCcw} onClick={() => setBack(true)}>Count again</Button><Button icon={Check} disabled={form.processing} onClick={() => send(true)}>Yes, finish it</Button></>}
            </div>
        </Card>
    );
}

export default function Drawer({ drawer: d, ...frame }: CentreFrame & { drawer: Full }) {
    const [again, setAgain] = useState(false);
    const c = d.counted;
    const row = (k: string, cents: number, strong = false) => <div key={k} className={`flex justify-between gap-4 border-b border-line pb-2.5 last:border-0 last:pb-0 ${strong ? 'font-head text-xl' : ''}`}><dt className={strong ? '' : 'text-mute'}>{k}</dt><dd className="font-semibold tabular-nums">{money(cents)}</dd></div>;
    return (
        <CentreShell at="bills" title="Drawer" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{d.difference === null ? d.person : d.difference === 0 ? 'The drawer is right' : differs(d.difference)}</h2><p className="mt-1 text-lg">{d.difference !== null && `${d.person}. `}Open since {d.openedAt}, {day(d.openedDay)}{d.byItself && ', started by the first cash'}.</p><p className="mt-2"><DrawerPill state={d.state} /></p></div>
                {c && <p><span className="block">To the safe</span><b className="num text-3xl">{money(c.toSafe)}</b><span className="block text-mute">{money(d.float)} stays for change</span></p>}
            </section>
            {d.note && d.state === 'counted' && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>Sent back:</b> {d.note}</p>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <div className="grid gap-4">
                    {d.may.answer && <Answer drawer={d} />}
                    {d.may.count && d.state === 'counted' && <Reason drawer={d} />}
                    {d.may.count && (d.state === 'open' || again ? <Count key={c?.counts.length ?? 0} drawer={d} /> : <Button quiet icon={RotateCcw} onClick={() => setAgain(true)}>Count again</Button>)}
                    {c && <Card title="How we got there"><dl className="grid gap-2.5">{row('Cash for change at the start', d.float)}{row('Cash from patients', c.cash)}{d.moves.map((m) => row(`${m.reason}, ${m.time}`, m.amount))}{row('Should be there', c.expected, true)}{row('Counted', c.total, true)}</dl></Card>}
                    {c && c.payments.length > 0 && (
                        <Card title="Cash from patients" note="Look for a payment that is missing or doubled">
                            <ul className="grid gap-2">{c.payments.map((p) => <li key={p.id}><button type="button" onClick={() => router.visit(`/centre/bills/${p.bill}`)} className="flex min-h-12 w-full items-center gap-4 rounded-2xl border-[1.5px] border-line px-3.5 text-left hover:border-k-light"><span className="tabular-nums text-mute">{p.time}</span><span className="flex-1">Bill {p.billNumber}, receipt {p.number}</span><b className="tabular-nums">{money(p.amount)}</b></button></li>)}</ul>
                        </Card>
                    )}
                </div>
                <div className="grid gap-4">
                    {d.may.move && <Move drawer={d} />}
                    {!c && d.moves.length > 0 && <Card title="Cash without a bill until now"><dl className="grid gap-2.5">{d.moves.map((m) => row(`${m.reason}, ${m.time}`, m.amount))}</dl></Card>}
                    {c && c.counts.map((n, i) => (
                        <Card key={n.id} title={c.counts.length > 1 ? `Count ${i + 1}` : 'The count'} note={`${n.by}, ${n.time}`}>
                            <p className="mb-3 flex flex-wrap items-center gap-3"><b className="num text-2xl">{money(n.total)}</b><Difference cents={n.difference} /></p>
                            <ul className="grid gap-1">{n.pieces.map((p) => <li key={p.cents} className="flex justify-between gap-4"><span>{p.n} × {p.cents < 100 ? `${p.cents}c` : money(p.cents)}</span><span className="tabular-nums">{money(p.n * p.cents)}</span></li>)}{n.pieces.length === 0 && <li>Empty</li>}</ul>
                        </Card>
                    ))}
                    {c && c.ways.length > 0 && <Card title="All money of this shift" note="Compare Card with the slip of the card machine"><dl className="grid gap-2.5">{c.ways.map((w) => row(w.name, w.value))}</dl></Card>}
                    {(d.reason || d.decidedBy) && d.state !== 'counted' && !d.may.answer && <Card title="Why it differed"><p>{d.reason}</p>{d.decidedBy && <p className="mt-2 text-mute">{d.decidedBy} agreed.</p>}</Card>}
                    <Button quiet icon={Vault} onClick={() => router.visit('/centre/cash')}>All drawers</Button>
                </div>
            </div>
        </CentreShell>
    );
}
