import { goesTo, looks, type CrewName, type WayBack } from '@bwm/domain/machines';
import { reasonTitle, returnTitle, type ReturnReason, type ReturnStage } from '@bwm/domain/order';
import { router, useForm } from '@inertiajs/react';
import { Check, Eye, PackageCheck, RotateCcw, Scale, Truck, X } from 'lucide-react';
import { useState } from 'react';
import { BarList } from '@/kit/charts';
import { Settle, WayCard } from '@/kit/goods';
import { day, money } from '@/kit/money';
import { SayWhy } from '@/kit/order';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

interface Row { id: string; order: string; number: number; centre: string; address: string; reason: ReturnReason | 'cancelled'; words: string; wants: 'money' | 'new'; lines: { name: string; amount: number }[]; amount: number; stage: ReturnStage; off: boolean; how: string | null; answer: string | null; at: string; due: string | null; way: WayBack }
interface Props extends VendorFrame { numbers: { answer: number; fetch: number; look: number; solve: number }; returns: Row[]; crew: CrewName[]; today: string; whys: { reason: ReturnReason; value: number }[]; products: { name: string; value: number }[] }
type What = 'yes' | 'no' | 'plan' | 'look' | 'settle';

function Plan({ r, crew, today, onBack }: { r: Row; crew: CrewName[]; today: string; onBack: () => void }) {
    const form = useForm({ who: crew.length === 1 ? crew[0]!.id : '', day: today });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/vendor/returns/${r.id}/plan`, { preserveScroll: true, onSuccess: onBack }); }}>
            <Field label="Who goes there?" htmlFor="who" error={form.errors.who}><select id="who" value={form.data.who} onChange={(e) => { form.setData('who', e.target.value); form.clearErrors('who'); }}><option value="">Choose</option>{crew.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>
            <Field label="Day" htmlFor="day" error={form.errors.day}><input id="day" type="date" min={today} value={form.data.day} onChange={(e) => form.setData('day', e.target.value)} /></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Save the plan</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

function Look({ r, onBack }: { r: Row; onBack: () => void }) {
    const form = useForm({ found: '', words: '', to: '' });
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/vendor/returns/${r.id}/look`, { preserveScroll: true, onSuccess: onBack }); }}>
            <fieldset><legend className="mb-2 font-semibold">What did you find?</legend><div className="grid gap-2.5 lg:grid-cols-3">{looks.map((l) => <Choice key={l.key} on={form.data.found === l.key} title={l.title} note={l.note} onPick={() => { form.setData('found', l.key); form.clearErrors('found'); }} />)}</div>{form.errors.found && <p role="alert" className="mt-2 font-semibold text-bad">{form.errors.found}</p>}</fieldset>
            <Field label="What do you see?" unit={form.data.found === 'not_as_said' ? 'the centre reads it' : 'if you want'} htmlFor="look-words" error={form.errors.words}><input id="look-words" autoComplete="off" maxLength={300} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <fieldset><legend className="mb-2 font-semibold">Where does it go?</legend><div className="grid gap-2.5 sm:grid-cols-2">{goesTo.map((g) => <Choice key={g.key} on={form.data.to === g.key} title={g.title} note={g.note} onPick={() => { form.setData('to', g.key); form.clearErrors('to'); }} />)}</div>{form.errors.to && <p role="alert" className="mt-2 font-semibold text-bad">{form.errors.to}</p>}</fieldset>
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Check} disabled={form.processing}>Write it down</Button><Button quiet onClick={onBack}>Back</Button></div>
        </form>
    );
}

export default function Returns({ numbers: n, returns, crew, today, whys, products, ...frame }: Props) {
    const [open, setOpen] = useState<{ id: string; what: What } | null>(null);
    const close = () => setOpen(null);
    const officer = frame.me.key === 'returns-officer';
    const post = (r: Row, path: string, data: Record<string, string | boolean> = {}) => router.post(`/vendor/returns/${r.id}/${path}`, data, { preserveScroll: true, onSuccess: close });
    const solved = (r: Row) => (r.off ? 'We took it off the invoice' : r.wants === 'new' ? 'New goods are out' : 'We sent the money back');
    const step = (r: Row): number => (r.stage === 'asked' ? 0 : r.way.taken && !r.way.looked ? 1 : r.stage === 'agreed' ? 2 : r.stage === 'referee' ? 3 : 4);
    const list = [...returns].sort((a, b) => step(a) - step(b));
    const todo = n.answer + n.look + n.fetch;
    return (
        <VendorShell at="returns" title="Returns" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{todo === 0 ? (n.solve > 0 ? `${n.solve} to solve` : 'Nothing comes back now') : `${todo} ${todo === 1 ? 'thing waits' : 'things wait'} for you`}</h2><p className="mt-1 text-lg">Answer, fetch, look, solve. A photo at the door ends most questions.</p></section>
            <Tiles tiles={[{ area: 'day', icon: RotateCcw, value: String(n.answer), label: 'To answer' }, { area: 'centres', icon: Truck, value: String(n.fetch), label: 'To fetch' }, { area: 'support', icon: Eye, value: String(n.look), label: 'To look at' }, { area: 'money', icon: Scale, value: String(n.solve), label: 'Money or new goods to send' }]} />
            {list.length === 0 && <Card title="Goods that come back" className="mt-4"><p>Nothing in the last 14 days.</p></Card>}
            {list.map((r) => (
                <Card key={r.id} area={r.stage === 'asked' ? 'day' : r.stage === 'agreed' ? 'centres' : r.stage === 'no' || r.stage === 'referee' ? 'support' : 'money'} title={reasonTitle(r.reason)} note={`Order ${r.number}, ${r.centre}. ${r.at}`} action={<Pill area={r.stage === 'asked' ? 'day' : 'centres'}>{returnTitle(r.stage)}</Pill>} className="mt-4">
                    <p className="break-words"><b>{r.lines.map((l) => `${l.amount} × ${l.name}`).join(', ')}</b>{r.words && <span className="block">“{r.words}”</span>}<span className="block">{r.wants === 'new' ? 'They want new goods' : r.off ? `${money(r.amount)} comes off what is to pay` : `They want ${money(r.amount)} back`}{r.due && ['asked', 'agreed'].includes(r.stage) && `. Time until ${day(r.due)}`}</span></p>
                    <WayCard w={r.way} photo={`/vendor/returns/${r.id}/photo`} />
                    {open?.id === r.id ? (open.what === 'yes' ? <div className="mt-3"><SayWhy label="How does it come back?" hint="For example: we fetch it on Tuesday" button="We take it back" icon={Check} busy={false} onSend={(words) => post(r, 'answer', { yes: true, words })} onBack={close} /></div>
                        : open.what === 'no' ? <div className="mt-3"><SayWhy label="Why not?" hint="The centre can ask us to decide" button="Say no" icon={X} busy={false} onSend={(words) => post(r, 'answer', { yes: false, words })} onBack={close} /></div>
                            : open.what === 'plan' ? <Plan r={r} crew={crew} today={today} onBack={close} /> : open.what === 'look' ? <Look r={r} onBack={close} /> : <Settle path={`/vendor/returns/${r.id}/settle`} money={r.wants === 'money'} words={solved(r)} onBack={close} />)
                        : <div className="mt-3 flex flex-wrap gap-2.5 max-sm:*:w-full empty:hidden">
                            {r.stage === 'asked' && <><Button icon={Check} aria-label={`Take back from order ${r.number}`} onClick={() => setOpen({ id: r.id, what: 'yes' })}>We take it back</Button><Button quiet icon={X} onClick={() => setOpen({ id: r.id, what: 'no' })}>We say no</Button></>}
                            {r.stage === 'agreed' && r.way.goods && !r.way.taken && <><Button quiet={!!r.way.day} icon={Truck} onClick={() => setOpen({ id: r.id, what: 'plan' })}>{r.way.day ? 'Change the plan' : 'Plan who fetches it'}</Button><Button quiet icon={PackageCheck} onClick={() => post(r, 'here')}>It is here already</Button></>}
                            {r.way.taken && !r.way.looked && ['agreed', 'settled'].includes(r.stage) && <Button icon={Eye} onClick={() => setOpen({ id: r.id, what: 'look' })}>Look at it</Button>}
                            {r.stage === 'agreed' && (officer && r.wants === 'money' ? <p>Head office sends the money.</p> : <Button quiet={!r.way.looked && r.way.goods} icon={Check} onClick={() => setOpen({ id: r.id, what: 'settle' })}>{solved(r)}</Button>)}
                        </div>}
                </Card>
            ))}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title="Why things come back" note="Last 6 months">{whys.length === 0 ? <p>Nothing came back yet.</p> : <BarList rows={whys.map((w) => ({ name: reasonTitle(w.reason), value: w.value }))} />}</Card>
                <Card title="What comes back most" note="Last 6 months. Look at the photo and the text of these products">{products.length === 0 ? <p>Nothing came back yet.</p> : <BarList rows={products} />}</Card>
            </div>
        </VendorShell>
    );
}
