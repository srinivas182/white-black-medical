import { remitSays, type RemitLineRow, type RemitPage } from '@bwm/domain/matching';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, CircleHelp, HandCoins, Landmark, ListChecks, Sparkles, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { when } from '@/kit/lab';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

/** The number of the bill, when it is another one than we thought. */
function Other({ path, onDone }: { path: string; onDone: () => void }) {
    const form = useForm({ number: '' });
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Field label="Number of the bill" htmlFor="o-number" error={form.errors.number}><input id="o-number" inputMode="numeric" autoComplete="off" maxLength={9} value={form.data.number} onChange={(e) => { form.setData('number', e.target.value); form.clearErrors(); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing || form.data.number === ''}>It is this bill</Button></div>
        </form>
    );
}

function Line({ l, id, atBank }: { l: RemitLineRow; id: string; atBank: boolean }) {
    const [open, setOpen] = useState<'' | 'other' | 'aside'>('');
    const path = `/centre/matching/${id}/${l.id}`;
    const name = `line ${l.n}`;
    const less = l.asked !== null && l.cents >= 0 && l.cents < l.asked ? l.asked - l.cents : 0;
    return (
        <li data-testid="line" className={`rounded-2xl border-[1.5px] p-3.5 ${l.state === 'open' ? 'border-k' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-3"><span className="min-w-40 flex-1"><b className="block font-head text-lg break-words">{l.patient || l.member || `Line ${l.n}`}</b><span className="text-mute break-words">{[l.ours && `Number ${l.ours}`, l.day && day(l.day)].filter(Boolean).join(', ')}</span></span><span className="text-right"><b className="num text-xl">{money(l.cents)}</b>{less > 0 && <span className="block text-mute">{money(less)} less</span>}</span></div>
            {l.words && <p className="mt-1 break-words">They say: {l.words}</p>}
            {l.state === 'done' && l.bill && <div className="mt-2 flex flex-wrap items-center gap-2.5"><Pill area="money" icon={l.how === 'itself' ? Sparkles : Check}>{l.how === 'itself' ? 'By itself' : `By ${l.by}`}</Pill><button type="button" className="min-h-11 min-w-40 flex-1 text-left font-semibold underline underline-offset-4 break-words" onClick={() => router.visit(`/centre/bills/${l.bill!.id}`)}>Bill {l.bill.number}, {l.bill.patient}</button><Button quiet icon={Undo2} className={small} aria-label={`Take back ${name}`} onClick={() => router.post(`${path}/undo`, {}, { preserveScroll: true })}>Take back</Button></div>}
            {l.state === 'aside' && <div className="mt-2 flex flex-wrap items-center gap-2.5"><Pill area="control" icon={CircleHelp}>Put aside</Pill><span className="flex-1 text-mute">By {l.by}</span><Button quiet className={small} aria-label={`Look again at ${name}`} onClick={() => router.post(`${path}/undo`, {}, { preserveScroll: true })}>Look again</Button></div>}
            {l.state === 'open' && <div className="mt-2.5 rounded-2xl bg-k-tint p-3.5">
                {l.bill ? <p className="break-words"><b>Is it bill {l.bill.number}?</b> {l.bill.patient}, {day(l.bill.day)}, {money(l.bill.total)}, {money(l.bill.open)} open.</p> : <b>We do not know this one.</b>}
                {l.why.length > 0 && <p className="mt-1 break-words"><span className="font-semibold">Fits:</span> {l.why.join(', ')}.</p>}{l.but.map((b) => <p key={b} className="mt-1 break-words"><span className="font-semibold">Look:</span> {b}</p>)}
                {open === 'other' ? <Other path={path} onDone={() => setOpen('')} /> : open === 'aside' ? <WordsForm path={`${path}/aside`} label="Why? For example: not our patient" button="Put it aside" onDone={() => setOpen('')} />
                    : <div className="mt-2.5 flex flex-wrap gap-2">{l.bill && atBank && <Button className={small} icon={Check} aria-label={`Yes, ${name}`} onClick={() => router.post(path, {}, { preserveScroll: true })}>Yes, that is it</Button>}{atBank && <Button quiet className={small} aria-label={`Another bill for ${name}`} onClick={() => setOpen('other')}>Another bill</Button>}<Button quiet className={small} aria-label={`Put aside ${name}`} onClick={() => setOpen('aside')}>Put aside</Button></div>}
            </div>}
        </li>
    );
}

/** One payment of a medical aid, and each claim in it. */
export default function MatchingOne({ remit: r, ...frame }: CentreFrame & { remit: RemitPage }) {
    const s = remitSays({ atBank: r.atBank, open: r.sum.open, aside: r.sum.aside });
    const [all, setAll] = useState(false);
    const work = r.lines.filter((l) => l.state !== 'done');
    const done = r.lines.filter((l) => l.state === 'done');
    return (
        <CentreShell at={frame.finance != null ? 'finance' : 'claims'} title="Payment of a medical aid" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/matching')}>All payments</Button></div>
            <section className="hero flex flex-wrap items-center justify-between gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-0"><h2 className="text-3xl break-words">{r.scheme}, {money(r.cents)}</h2><p className="mt-1 text-lg">Paid on {day(r.on)}{r.reference && `, ${r.reference}`}</p></div><Pill area={s.area}>{s.words}</Pill></section>
            <Tiles tiles={[{ area: 'money', icon: Sparkles, value: String(r.sum.itself), label: 'By itself', note: `Of ${r.many}` }, { area: 'centres', icon: ListChecks, value: String(r.sum.person), label: 'By a person' }, { area: 'day', icon: CircleHelp, value: String(r.sum.open), label: 'Need one tap', note: r.sum.aside ? `${r.sum.aside} put aside` : undefined }, { area: 'support', icon: HandCoins, value: money(r.sum.less), label: 'Less than we asked' }]} />
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.6fr_1fr]">
                <div className="grid min-w-0 gap-4">
                    {work.length > 0 && <Card area="day" title="Look at these"><ul className="grid gap-2.5">{work.map((l) => <Line key={l.id} l={l} id={r.id} atBank={r.atBank} />)}</ul></Card>}
                    {done.length > 0 && <Card area="money" title={`${done.length} ${done.length === 1 ? 'claim has its bill' : 'claims have their bill'}`}><ul className="grid gap-2.5">{(all ? done : done.slice(0, 12)).map((l) => <Line key={l.id} l={l} id={r.id} atBank={r.atBank} />)}</ul>{done.length > 12 && !all && <Button quiet className="mt-3" onClick={() => setAll(true)}>Show all {done.length}</Button>}</Card>}
                </div>
                <div className="grid min-w-0 gap-4">
                    <Card area={r.atBank ? 'money' : 'store'} title="At the bank" note={r.bank ? undefined : 'Without it nothing is written down'}>
                        {r.bank ? <><p className="break-words"><b>{day(r.bank.day)}, {money(r.bank.cents)}</b><span className="block text-mute">{r.bank.words}{r.bank.itself && '. Found by itself'}</span></p>{r.sum.itself + r.sum.person === 0 && <Button quiet className={`${small} mt-3`} onClick={() => router.post(`/centre/matching/${r.id}/bank/undo`, {}, { preserveScroll: true })}>It is another line</Button>}</>
                            : r.atBank ? <p>They paid nothing, so there is nothing to look for.</p> : r.ties.length ? <><p>Is it one of these?</p><ul className="mt-2 grid gap-2">{r.ties.map((l) => <li key={l.id} className="flex flex-wrap items-center gap-2.5 rounded-2xl border-[1.5px] border-line p-3"><span className="min-w-36 flex-1 break-words"><b>{day(l.day)}, {money(l.cents)}</b><span className="block text-mute">{l.words || 'No words'}</span></span><Button className={small} aria-label={`That is it: ${day(l.day)}, ${l.words}`} onClick={() => router.post(`/centre/matching/${r.id}/bank`, { line: l.id }, { preserveScroll: true })}>That is it</Button></li>)}</ul></>
                            : <><p>No line of the bank has this amount in these days. {frame.finance != null ? 'Read a newer file of your bank.' : 'Ask who works with finance to read a newer file of the bank.'}</p>{frame.finance != null && <Button icon={Landmark} className="mt-3" onClick={() => router.visit('/centre/finance/bank')}>Read a file of the bank</Button>}</>}
                    </Card>
                    <Card title="What happened" note="Nobody can change these lines"><ul className="grid gap-2">{r.notes.map((n) => <li key={n.id} className="border-b border-line pb-2 break-words last:border-0">{n.words}<span className="block text-mute">{when(n.at)}, {n.by}</span></li>)}</ul></Card>
                </div>
            </div>
        </CentreShell>
    );
}
