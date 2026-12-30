import { dayHead, dayStates, sideWords, waitsFor, type MoneyDayFile } from '@bwm/domain/money-day';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Banknote, Check, CreditCard, Landmark, X } from 'lucide-react';
import { useState } from 'react';
import { at } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

const path = '/centre/money-today';
const drawerWords: Record<string, string> = { open: 'Still open', counted: 'Counted, different', waiting: 'Waits for a second person', agreed: 'Counted' };

/** First the number from there is typed. Only then ours stands beside it, so nobody types what they want to see. */
function Side({ f, way, title, label, icon: Icon }: { f: MoneyDayFile; way: 'card' | 'bank'; title: string; label: string; icon: typeof CreditCard }) {
    const s = f[way];
    const [again, setAgain] = useState(false);
    const form = useForm({ way, amount: '' });
    return (
        <Card area={s.read === null ? 'day' : s.read === s.ours ? 'money' : 'store'} title={title}>
            {s.read !== null && <dl className="grid gap-1.5"><div className="flex justify-between gap-3"><dt>There</dt><dd className="num text-xl">{money(s.read)}</dd></div><div className="flex justify-between gap-3"><dt>Here</dt><dd className="num text-xl">{money(s.ours ?? 0)}</dd></div></dl>}
            <p className={`mt-1.5 flex items-center gap-2 font-semibold ${s.read !== null && s.read !== s.ours ? 'text-bad' : ''}`}><Icon size={20} aria-hidden className="shrink-0" />{sideWords(s, money)}</p>
            {(s.read === null && s.waits) || again ? <form noValidate className="mt-3 grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`${path}/days/${f.day}/read`, { preserveScroll: true, onSuccess: (p) => { if (Object.keys(p.props.errors ?? {}).length === 0) { setAgain(false); form.setData('amount', ''); } } }); }}>
                <Field label={label} htmlFor={`r-${way}`} error={form.errors.amount}><input id={`r-${way}`} inputMode="decimal" autoComplete="off" maxLength={20} value={form.data.amount} onChange={(e) => { form.setData('amount', e.target.value); form.clearErrors('amount'); }} /></Field>
                <div className="flex flex-wrap gap-2.5">{again && <Button quiet onClick={() => setAgain(false)}>Back</Button>}<Button type="submit" disabled={form.processing}>Compare</Button></div>
            </form> : <Button quiet className={`${small} mt-3`} aria-label={s.read === null ? `There is money there: ${title}` : `Read it again: ${title}`} onClick={() => setAgain(true)}>{s.read === null ? 'There is money there' : 'Read it again'}</Button>}
        </Card>
    );
}

export default function MoneyDay({ file: f, ...frame }: CentreFrame & { file: MoneyDayFile }) {
    const head = dayHead(f, money);
    const form = useForm({ print: f.print, why: '' });
    const near = (n: number) => { const d = new Date(`${f.day}T12:00:00Z`); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
    const send = () => { form.transform((d) => ({ print: f.print, why: d.why })); form.post(`${path}/days/${f.day}/close`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) form.setData('why', ''); } }); };
    const can = f.waits.length === 0 && f.state !== 'closed' && f.state !== 'empty';
    return (
        <CentreShell at="stayBills" title={day(f.day)} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} className="!min-h-11" onClick={() => router.visit(path)}>Money today</Button><Button quiet className="!min-h-11" onClick={() => router.visit(`${path}/days/${near(-1)}`)}>Day before</Button>{f.day < f.today && <Button quiet icon={ArrowRight} className="!min-h-11" onClick={() => router.visit(`${path}/days/${near(1)}`)}>Next day</Button>}</div>
            <section data-area={dayStates[f.state].area} className="hero rounded-3xl p-5 lg:p-7"><p className="font-semibold">{dayStates[f.state].words}</p><h2 className="text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg break-words">{head.text}</p>
                {f.waits.length > 0 && <ul className="mt-3 grid gap-1.5">{f.waits.map((w) => <li key={w} className="flex gap-2"><X size={20} aria-hidden className="mt-0.5 shrink-0 text-bad" />{waitsFor[w]}</li>)}</ul>}
                {can && f.off === 0 && <Button icon={Check} className="mt-4 min-h-14 max-sm:w-full" disabled={form.processing} onClick={send}>Close this day</Button>}</section>
            {can && (f.off ?? 0) > 0 && <Card area="store" title={f.said ? 'Somebody has written why' : 'Why is it different?'} className="mt-4">
                {f.said ? <><p className="text-lg break-words">{f.said.words}</p><p className="text-mute">{f.said.by}</p>{f.said.mine ? <p className="mt-3 font-semibold">You wrote it. A second person has to agree.</p> : <Button icon={Check} className="mt-4 max-sm:w-full" disabled={form.processing} onClick={send}>I have looked, and close the day</Button>}</>
                    : <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); send(); }}><Field label="Write what you found" htmlFor="d-why" error={form.errors.why}><input id="d-why" maxLength={300} autoComplete="off" value={form.data.why} onChange={(e) => { form.setData('why', e.target.value); form.clearErrors('why'); }} /></Field><Button type="submit" className="justify-self-start max-sm:w-full" disabled={form.processing}>Write it down</Button></form>}
            </Card>}
            {f.state !== 'empty' && <div className="mt-4 grid items-start gap-4 lg:grid-cols-3">
                <Card area={f.waits.includes('drawers') ? 'day' : 'money'} title="Drawers"><p className="flex items-center gap-2"><Banknote aria-hidden className="shrink-0" /><span>Cash of patients: <b>{money(f.cash)}</b></span></p>{f.drawers.length === 0 ? <p className="mt-2">No drawer was opened.</p> : <ul className="mt-2 grid gap-2">{f.drawers.map((d, i) => <li key={i} className="flex flex-wrap items-center justify-between gap-2"><span className="min-w-0 break-words">{d.person}{d.off !== null && d.off !== 0 && <b className="block">{money(Math.abs(d.off))} {d.off > 0 ? 'too much' : 'missing'}</b>}</span><Pill area={d.state === 'agreed' ? 'money' : 'store'}>{drawerWords[d.state] ?? d.state}</Pill></li>)}</ul>}</Card>
                <Side f={f} way="card" title="Card machine" label="Total on the slip of the machine" icon={CreditCard} />
                <Side f={f} way="bank" title="Transfers at the bank" label="Transfers of patients on this day" icon={Landmark} />
            </div>}
            {(f.later.aid !== 0 || f.later.online !== 0) && <Card title="Comes to the bank later" note="It does not hold the day. The Money check of the month looks for it" className="mt-4"><p>Medical aids: <b>{money(f.later.aid)}</b>. Paid online: <b>{money(f.later.online)}</b>.</p></Card>}
            {f.story.length > 0 && <Card title="What was written about this day" className="mt-4"><ol className="grid gap-2.5">{f.story.map((s, i) => <li key={i} className="border-b border-line pb-2.5 break-words last:border-0 last:pb-0"><b className="font-head text-lg">{s.agrees ? 'Closed' : 'Said why'}{s.off > 0 && `, ${money(s.off)} different`}</b>{s.words && <p>{s.words}</p>}<p className="text-mute">{s.by}, {at(s.at)}{s.old && '. The numbers are others now'}</p></li>)}</ol></Card>}
            <p className="mt-4 text-mute">Nothing is changed by closing a day. Write no number of a card or an account here.</p>
        </CentreShell>
    );
}
