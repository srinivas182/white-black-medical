import { newKey } from '@bwm/domain/bill';
import { blank, checkLook, fileHead, lineLook, readPaste, typedAgain, typedSum, whyList, whys, type CheckFile, type CheckLine, type TypedLine, type WhyKey } from '@bwm/domain/bill-check';
import { unitCount } from '@bwm/domain/stay-final';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CircleCheck, FlaskConical, Pencil, Plus, ReceiptText, RefreshCw, X } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

/** The bill of the old system: pasted, or typed line by line. The total from the paper has to fit. */
function Old({ f, onDone }: { f: CheckFile; onDone?: () => void }) {
    const form = useForm<{ lines: TypedLine[]; total: string; key: string }>({ lines: f.theirs ? typedAgain(f.theirs.lines) : [{ ...blank }], total: '', key: newKey() });
    const [paste, setPaste] = useState('');
    const [left, setLeft] = useState<number | null>(null);
    const d = form.data;
    const errors = form.errors as Record<string, string | undefined>;
    const put = (lines: TypedLine[]) => { form.setData((x) => ({ ...x, lines })); form.clearErrors(); };
    const set = (i: number, more: Partial<TypedLine>) => put(d.lines.map((l, j) => (j === i ? { ...l, ...more } : l)));
    const take = () => { const r = readPaste(paste, f.names, f.items); setLeft(r.left); if (r.lines.length > 0) { put(r.lines); setPaste(''); } };
    const ask = d.lines.filter((l) => l.words && !l.item).length;
    return (
        <Card area="day" title="The bill of the old system" note="Every line, also discounts. Ours comes after that" className="mt-4">
            <div className="grid gap-3 rounded-2xl bg-k-tint p-3.5"><Field label="Copy it from the old system, and paste it here" unit="name, how many, amount" htmlFor="old-paste"><textarea id="old-paste" rows={3} value={paste} onChange={(e) => { setPaste(e.target.value); setLeft(null); }} /></Field>
                <Button quiet className="justify-self-start" disabled={paste.trim() === ''} onClick={take}>Fill in the lines</Button>
                <p aria-live="polite" className="empty:hidden">{left === null ? '' : `Filled in. ${left === 0 ? 'Every row had an amount.' : `${left} ${left === 1 ? 'row' : 'rows'} without an amount left out, such as headings.`} Look at each line.`}</p></div>
            <form noValidate className="mt-4 grid gap-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, lines: x.lines.map((l) => ({ ...l, count: l.count.trim() === '' ? null : l.count })) }) as never); form.post(`/centre/bill-check/${f.id}`, { preserveScroll: 'errors', onSuccess: (p) => { if (taken(p)) onDone?.(); } }); }}>
                <ol className="grid gap-3">{d.lines.map((l, i) => { const id = (k: string) => `old-${i}-${k}`; const e = (k: string) => errors[`lines.${i}.${k}`]; return (
                    <li key={i} className="grid items-start gap-3 rounded-2xl border-[1.5px] border-line p-3.5 lg:grid-cols-[2fr_6rem_9rem_2fr_auto]">
                        <Field label={`Line ${i + 1}`} htmlFor={id('words')} error={e('words')}><input id={id('words')} maxLength={120} autoComplete="off" value={l.words} onChange={(x) => set(i, { words: x.target.value })} /></Field>
                        <Field label="How many" htmlFor={id('count')} error={e('count')}><input id={id('count')} aria-label={`How many, line ${i + 1}`} inputMode="numeric" autoComplete="off" value={l.count} onChange={(x) => set(i, { count: x.target.value })} /></Field>
                        <Field label="Amount" htmlFor={id('amount')} error={e('amount')}><input id={id('amount')} aria-label={`Amount, line ${i + 1}`} inputMode="decimal" autoComplete="off" className="num" value={l.amount} onChange={(x) => set(i, { amount: x.target.value })} /></Field>
                        <Field label="What is it here?" htmlFor={id('item')} error={e('item')}><select id={id('item')} aria-label={`What is it here? Line ${i + 1}`} value={l.item} onChange={(x) => set(i, { item: x.target.value })}><option value="">Choose</option>{f.items.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}<option value="none">Nothing like it here</option></select></Field>
                        <Button quiet icon={X} className={`${small} lg:mt-7`} aria-label={`Take away line ${i + 1}`} onClick={() => put(d.lines.length === 1 ? [{ ...blank }] : d.lines.filter((_, j) => j !== i))}>Take away</Button>
                    </li>); })}</ol>
                <Button quiet icon={Plus} className="justify-self-start" onClick={() => put([...d.lines, { ...blank }])}>Another line</Button>
                {ask > 0 && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>{ask === 1 ? 'One name is new.' : `${ask} names are new.`}</b> Choose what it is here. The page knows it next time.</p>}
                {wrong(errors.lines)}
                <div className="grid items-start gap-4 sm:grid-cols-2"><Field label="Total on the old bill" unit="as it stands there" htmlFor="old-total" error={errors.total}><input id="old-total" inputMode="decimal" autoComplete="off" className="num !text-2xl" value={d.total} onChange={(x) => { form.setData('total', x.target.value); form.clearErrors('total'); }} /></Field><p className="self-center text-lg" aria-live="polite">The lines together: <b className="num">{money(typedSum(d.lines))}</b></p></div>
                <div className="flex flex-wrap gap-2.5">{onDone && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" className="min-h-14 max-sm:w-full" disabled={form.processing}>Compare them</Button></div>
            </form>
        </Card>
    );
}

function Why({ f, r, onDone }: { f: CheckFile; r: CheckLine; onDone: () => void }) {
    const form = useForm({ print: r.print, reason: '' as WhyKey | '', words: '' });
    return (
        <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/bill-check/${f.id}/reason`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="Why is it different?" about={r.name} options={whyList} value={form.data.reason} onPick={(k) => { form.setData('reason', k); form.clearErrors(); }} error={form.errors.reason} />
            {form.data.reason && <p>{whys[form.data.reason].next}</p>}
            {form.data.reason && <Field label="In a few words" unit={whys[form.data.reason].words ? 'how you know it' : 'if you want'} htmlFor={`why-${r.print}`} error={form.errors.words}><input id={`why-${r.print}`} maxLength={300} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
        </form>
    );
}

const signed = (cents: number) => (cents === 0 ? money(0) : `${cents > 0 ? '+' : '−'} ${money(Math.abs(cents))}`);
function Line({ f, r }: { f: CheckFile; r: CheckLine }) {
    const [asks, setAsks] = useState(false);
    const other = r.words.filter((w) => w.toLowerCase() !== r.name.toLowerCase());
    return (
        <li data-testid="check-line" className={`grid gap-3 rounded-2xl border-2 p-3.5 ${r.open ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><h3 className="text-lg break-words">{r.name}</h3>{other.length > 0 && <p className="text-mute break-words">There: {other.join(', ')}</p>}</div><Pill area={lineLook[r.state].area} icon={r.state === 'same' ? CircleCheck : undefined}>{lineLook[r.state].words}</Pill></div>
            <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <div><dt className="text-mute">Ours</dt><dd>{r.ours ? <><b className="num text-xl">{money(r.ours.cents)}</b><span className="block text-mute">{unitCount(r.ours.count, r.unit ?? '')}, {money(r.ours.each)} each</span></> : 'Not on it'}</dd></div>
                <div><dt className="text-mute">Old system</dt><dd>{r.theirs ? <><b className="num text-xl">{money(r.theirs.cents)}</b><span className="block text-mute">{r.theirs.count === null ? 'No number there' : `${r.unit ? unitCount(r.theirs.count, r.unit) : r.theirs.count === 1 ? 'Once' : `${r.theirs.count} times`}${r.each === null ? '' : `, ${money(r.each)} each`}`}</span></> : 'Not on it'}</dd></div>
                {r.off !== 0 && <div className="max-sm:col-span-2"><dt className="text-mute">Difference</dt><dd><b className={`num text-xl ${r.open ? 'text-bad' : ''}`}>{signed(r.off)}</b></dd></div>}
            </dl>
            {r.reason && <p className="break-words"><b>{whys[r.reason.key].title}.</b> {r.reason.words && `${r.reason.words}. `}<span className="text-mute">{r.reason.by}, {day(r.reason.at.slice(0, 10))}</span></p>}
            {r.state !== 'same' && (asks ? <Why f={f} r={r} onDone={() => setAsks(false)} /> : <Button quiet={!r.open || r.reason !== null} icon={Pencil} className={`${small} justify-self-start`} aria-label={`${r.reason ? 'Another reason' : 'Say why'}: ${r.name}`} onClick={() => setAsks(true)}>{r.reason ? 'Another reason' : 'Say why'}</Button>)}
        </li>
    );
}

/** Two bills of one stay, line by line. */
export default function BillCheckStay({ file: f, ...frame }: CentreFrame & { file: CheckFile }) {
    const [types, setTypes] = useState(false);
    const [busy, setBusy] = useState(false);
    const head = fileHead(f, money);
    const order = [...f.rows].sort((a, b) => Number(b.open) - Number(a.open) || Number(a.state === 'same') - Number(b.state === 'same') || Math.abs(b.off) - Math.abs(a.off));
    const again = f.old && !f.made && f.can.write;
    return (
        <CentreShell at="stayBills" title="Two bills" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/bill-check')}>All bills</Button>{f.bill && <Button quiet icon={ReceiptText} onClick={() => router.visit(`/centre/stay-bills/${f.id}`)}>Our bill of this stay</Button>}</div>
            <section data-area={head.area} className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><p className="font-semibold break-words">{f.patient}, stay {f.number}. {day(f.from)} to {day(f.until)}</p><h2 className="mt-1 text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg">{head.text}</p></div>
                {!f.bill && <Button icon={ReceiptText} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/stay-bills/${f.id}`)}>Write our bill</Button>}
                {again && <Button icon={RefreshCw} className="min-h-14 max-sm:w-full" disabled={busy} onClick={() => { setBusy(true); router.post(`/centre/bill-check/${f.id}/again`, { key: newKey() }, { onFinish: () => setBusy(false) }); }}>Write the bill again</Button>}
            </section>
            {f.old && f.made && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>Our bill was made with the old price, and it stays as it is.</b> Take the whole bill back on its own page first. Then write a new one.</p>}
            {f.bill && (f.theirs === null || types) && <Old key={f.theirs?.at ?? 'new'} f={f} onDone={f.theirs === null ? undefined : () => setTypes(false)} />}
            {f.theirs && f.ours !== null && !types && <>
                <Card area="money" title="Line by line" note={f.list ? `Our prices: ${f.list.replace(/\d{4}-\d{2}-\d{2}/, day)}` : undefined} className="mt-4">
                    <ul className="grid gap-3">{order.map((r) => <Line key={r.print} f={f} r={r} />)}</ul>
                    <dl className="mt-4 grid grid-cols-2 gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-3"><div><dt>Ours</dt><dd className="num text-2xl">{money(f.ours)}</dd></div><div><dt>Old system</dt><dd className="num text-2xl">{money(f.theirs.total)}</dd></div><div><dt>Difference</dt><dd className="num text-2xl">{signed(f.theirs.total - f.ours)}</dd></div></dl>
                    <p className="mt-3 text-mute">Typed by {f.theirs.by}, {day(f.theirs.at.slice(0, 10))} at {f.theirs.at.slice(11)}. The differences of all lines together are the difference of the totals.</p>
                    <Button quiet icon={Pencil} className="mt-3" onClick={() => setTypes(true)}>Type the old bill again</Button>
                </Card>
                {f.aids.here && <Card area="support" title="Try it with a medical aid" note="Three made-up ones, only on a test system. No name goes there" className="mt-4">
                    {f.aids.rows === null ? <Button quiet icon={FlaskConical} onClick={() => router.visit(`/centre/bill-check/${f.id}?aids=1`, { preserveScroll: true })}>Try our amounts</Button> : <>
                        <ul className="grid gap-3 lg:grid-cols-3">{f.aids.rows.map((a) => <li key={a.scheme} className="grid content-start gap-2 rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-start justify-between gap-2"><h3 className="text-lg">{a.scheme}</h3><Pill area={a.good ? 'money' : 'store'}>{a.good ? 'Adds up' : 'Does not add up'}</Pill></div><p className="text-mute">{a.does}</p><dl className="grid gap-1">{[['We ask', a.asked], ['It pays', a.paid], ['Stays open', a.own]].map(([k, v]) => <div key={k} className="flex justify-between gap-3 border-b border-line pb-1"><dt>{k}</dt><dd className="num">{money(Number(v))}</dd></div>)}</dl></li>)}</ul>
                        <p className="mt-3 text-mute">It shows if {f.aids.rows[0]?.lines === 1 ? 'the line adds' : `all ${f.aids.rows[0]?.lines} lines add`} up to the cent. It says nothing about what a real medical aid pays.</p></>}
                </Card>}
            </>}
            {!f.bill && <p className="mt-4"><Pill area={checkLook.bill.area}>{checkLook.bill.words}</Pill></p>}
        </CentreShell>
    );
}
