import { costKinds, fits, type BankLine, type BankPage, type CostKind } from '@bwm/domain/finance';
import { matchRules, type AskColumns } from '@bwm/domain/matching';
import { router, useForm } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, Check, FileUp, Landmark, Sparkles } from 'lucide-react';
import { useState } from 'react';
import { ColumnPick } from '@/kit/matching';
import { ChartCard, LineChart } from '@/kit/charts';
import { FinanceShell } from '@/kit/finance';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { chip } from '@/kit/passport';
import { small, taken, WordsForm, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Choices { payments: { id: string; number: number; bill: number; day: string; way: string; cents: number }[]; costs: { id: string; title: string; day: string; cents: number }[] }
interface Props extends CentreFrame { bank: BankPage & { choices: Choices }; columns: AskColumns | null }
const rand = (v: number) => money(Math.round(v * 100));
const send = (line: string, what: string, data: Record<string, string | string[]> = {}) => router.post(`/centre/finance/bank/${line}/${what}`, data, { preserveScroll: true });

function ReadFile({ onDone, ask }: { onDone: () => void; ask: AskColumns | null }) {
    const form = useForm<{ file: File | null; other: boolean; mark: string; chosen: Record<string, string> }>({ file: null, other: false, mark: '', chosen: {} });
    const { errors: e } = form;
    return (
        <form noValidate className="grid gap-3" onSubmit={(x) => { x.preventDefault(); form.transform((d) => ({ ...d, mark: ask?.mark ?? '', chosen: ask ? d.chosen : {} })); form.post('/centre/finance/bank', { preserveScroll: true, onSuccess: (p) => { form.reset(); if (taken(p)) onDone(); } }); }}>
            <Field label="File of your bank" unit="OFX or CSV" htmlFor="file" error={e.file}><input id="file" type="file" accept=".ofx,.csv,.txt,.qfx" onChange={(x) => { form.setData('file', x.target.files?.[0] ?? null); form.clearErrors(); }} /></Field>
            {e.other && <div className="rounded-2xl bg-[#fff1cf] p-3.5"><p role="alert" className="font-semibold">{e.other}</p><label className="mt-1 flex min-h-12 items-center gap-3 font-normal"><input type="checkbox" className="!size-6 shrink-0" checked={form.data.other} onChange={(x) => form.setData('other', x.target.checked)} /><span>Yes, this account belongs to the centre too</span></label></div>}
            {ask && <ColumnPick ask={ask} titles={matchRules.bankColumns} value={form.data.chosen} onChange={(c) => { form.setData('chosen', c); form.clearErrors(); }} error={(e as Record<string, string>).columns} />}
            <Button type="submit" icon={FileUp} disabled={form.processing || !form.data.file}>Read the file</Button>
            <p className="text-mute">Download it on the page of your bank. We read it once and do not keep it. We never ask for the password of your bank.</p>
        </form>
    );
}

/** Choose payments by hand and see at once if they add up. */
function ByHand({ line: l, choices, parts, onBack }: { line: BankLine; choices: Choices; /** May a bill be paid in parts? */ parts: boolean; onBack: () => void }) {
    const [ids, setIds] = useState<string[]>([]);
    const [way, setWay] = useState<'payments' | 'cost' | 'new' | 'other'>(l.cents > 0 ? 'payments' : 'cost');
    const form = useForm<{ kind: CostKind | ''; name: string }>({ kind: /\b(fee|fees|charge|charges)\b/i.test(l.words) ? 'bank' : '', name: '' });
    const sum = choices.payments.filter((p) => ids.includes(p.id)).reduce((a, p) => a + p.cents, 0);
    const rest = sum - l.cents;
    const [costs, setCosts] = useState<string[]>([]);
    const chosen = choices.costs.filter((c) => costs.includes(c.id)).map((c) => c.cents);
    const open = chosen.reduce((a, c) => a + c, 0);
    const fit = fits(l.cents, chosen, parts);
    const ways: [typeof way, string][] = [['payments', 'Payments'], ['cost', 'A cost that is there'], ['new', l.cents < 0 ? 'A new cost' : 'Money back for a cost'], ['other', 'Something else']];
    return (
        <div className="mt-3 rounded-2xl bg-k-tint p-3.5">
            <div role="group" aria-label="What is it?" className="mb-3 flex flex-wrap gap-2">{ways.map(([k, t]) => <button key={k} type="button" aria-pressed={way === k} className={chip(way === k)} onClick={() => setWay(k)}>{t}</button>)}</div>
            {way === 'payments' && <>
                {choices.payments.length === 0 && <p>No payments without a line of the bank.</p>}
                <ul className="grid max-h-80 gap-1.5 overflow-y-auto">{choices.payments.map((p) => <li key={p.id}><label className="flex min-h-12 items-center gap-3 font-normal rounded-xl bg-white px-3 py-1.5"><input type="checkbox" className="!size-6 shrink-0" checked={ids.includes(p.id)} onChange={(x) => setIds((o) => (x.target.checked ? [...o, p.id] : o.filter((i) => i !== p.id)))} /><span className="min-w-0 flex-1">Bill {p.bill}, {p.way.toLowerCase()}<span className="block text-mute">{day(p.day)}</span></span><b className="whitespace-nowrap tabular-nums">{money(p.cents)}</b></label></li>)}</ul>
                <p className="mt-3 font-semibold" aria-live="polite">{ids.length === 0 ? `The bank says ${money(l.cents)}.` : rest === 0 ? 'It adds up.' : `Chosen: ${money(sum)}. That is ${money(Math.abs(rest))} ${rest > 0 ? 'more' : 'less'} than the bank says.`}</p>
                <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button icon={Check} disabled={ids.length === 0} onClick={() => send(l.id, 'match', { kind: 'payments', ids })}>These are it</Button></div>
            </>}
            {way === 'cost' && <>
                {choices.costs.length === 0 ? <p>No open costs. Choose "{ways[2]![1]}".</p> : <ul className="grid max-h-80 gap-1.5 overflow-y-auto">{choices.costs.map((c) => <li key={c.id}><label className="flex min-h-12 items-center gap-3 font-normal rounded-xl bg-white px-3 py-1.5"><input type="checkbox" className="!size-6 shrink-0" checked={costs.includes(c.id)} onChange={(x) => setCosts((o) => (x.target.checked ? [...o, c.id] : o.filter((i) => i !== c.id)))} /><span className="min-w-0 flex-1 break-words">{c.title}<span className="block text-mute">{day(c.day)}</span></span><b className="whitespace-nowrap">{money(c.cents)}</b></label></li>)}</ul>}
                <p className="mt-3 font-semibold" aria-live="polite">{costs.length === 0 ? `The bank says ${money(l.cents)}.` : fit === 'yes' ? 'It adds up.' : fit === 'part' ? `A part. ${money(open + l.cents)} stays open.` : `Chosen: ${money(open)}. The bank says ${money(-l.cents)}.`}</p>
                <div className="mt-3 flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button icon={Check} disabled={fit === 'no'} onClick={() => send(l.id, 'match', { kind: 'cost', ids: costs })}>{fit === 'part' ? 'It is a part' : 'That is what we paid'}</Button></div>
            </>}
            {way === 'new' && <form noValidate className="grid gap-3" onSubmit={(x) => { x.preventDefault(); form.post(`/centre/finance/bank/${l.id}/cost`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onBack(); } }); }}>
                <Field label="What is it for?" htmlFor="kind" error={form.errors.kind}><select id="kind" value={form.data.kind} onChange={(x) => form.setData('kind', x.target.value as CostKind)}><option value="">Choose</option>{Object.entries(costKinds).map(([k, t]) => <option key={k} value={k}>{t}</option>)}</select></Field>
                <Field label="Name" htmlFor="cost-name" error={form.errors.name}><input id="cost-name" maxLength={80} autoComplete="off" value={form.data.name} onChange={(x) => form.setData('name', x.target.value)} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button type="submit" disabled={form.processing}>Make it a cost</Button></div>
            </form>}
            {way === 'other' && <WordsForm path={`/centre/finance/bank/${l.id}/other`} name="words" label="What is it? For example: money of the owner" button="Write it down" onDone={onBack} />}
            {wrong((form.errors as Record<string, string>).ids)}
        </div>
    );
}

function Line({ line: l, choices, parts }: { line: BankLine; choices: Choices; parts: boolean }) {
    const [hand, setHand] = useState(false);
    const Icon = l.cents > 0 ? ArrowDownLeft : ArrowUpRight;
    const label = `${money(l.cents)} on ${day(l.day)}`;
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-3.5" aria-label={label}>
            <div className="flex items-start gap-3">
                <span data-area={l.cents > 0 ? 'money' : 'store'} className="grid size-11 shrink-0 place-items-center rounded-2xl bg-k-tint text-k-ink"><Icon size={22} aria-hidden /></span>
                <span className="min-w-0 flex-1"><b className="block font-head text-lg break-words">{l.words || 'No words'}</b><span className="text-mute">{day(l.day)}, {l.cents > 0 ? 'money in' : 'money out'}</span></span>
                <b className="num whitespace-nowrap text-xl">{money(l.cents)}</b>
            </div>
            {l.match && <div className="mt-3 flex flex-wrap items-center gap-3"><Pill area="money" icon={Check}>Matched</Pill><span className="min-w-40 flex-1 break-words">{l.match.title}{l.match.words && `: ${l.match.words}`}<span className="block text-mute">By {l.match.by}</span></span><Button quiet className={small} aria-label={`${l.remit ? 'Open' : 'Undo'} ${label}`} onClick={() => (l.remit ? router.visit(`/centre/matching/${l.remit}`) : send(l.id, 'undo'))}>{l.remit ? 'Open' : 'Undo'}</Button></div>}
            {!l.match && !hand && <div className="mt-3 grid gap-2">
                {l.suggestions.map((s) => (
                    <div key={s.kind + s.ids.join()} className={`flex flex-wrap items-center gap-3 rounded-2xl p-3 ${s.sure ? 'bg-[#e2f5ec]' : 'border-[1.5px] border-dashed border-line'}`}>
                        <span className="min-w-40 flex-1"><b className="break-words">{s.title}</b><span className="block text-mute">{s.more}{s.fee > 0 && `. Fee of the bank: ${money(s.fee)}`}</span></span>
                        <Button className={small} quiet={!s.sure} icon={Check} aria-label={`${s.sure ? 'Yes' : 'Maybe yes'}: ${s.title}, ${label}`} onClick={() => send(l.id, 'match', { kind: s.kind, ids: s.ids })}>That is it</Button>
                    </div>
                ))}
                {l.suggestions.length === 0 && <p className="text-mute">We found nothing that fits.</p>}
                <Button quiet className={`${small} justify-self-start`} aria-label={`Choose by hand: ${label}`} onClick={() => setHand(true)}>Choose by hand</Button>
            </div>}
            {!l.match && hand && <ByHand line={l} choices={choices} parts={parts} onBack={() => setHand(false)} />}
        </li>
    );
}

export default function FinanceBank({ bank: b, columns, ...frame }: Props) {
    const [reading, setReading] = useState(b.files.length === 0 || columns !== null);
    const n = b.numbers;
    const series = [{ name: 'In', values: b.months.in.map((v) => v / 100) }, { name: 'Out', values: b.months.out.map((v) => v / 100) }];
    return (
        <FinanceShell at="bank" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{b.files.length === 0 ? 'Start with a file of your bank' : n.open === 0 ? 'Every line has its place' : `${n.open} ${n.open === 1 ? 'line waits' : 'lines wait'}`}</h2><p className="mt-1 text-lg">{b.files.length === 0 ? 'We compare it with your payments and costs.' : 'We suggest. You decide.'}</p></div>
                <div className="flex flex-wrap gap-2.5 max-sm:w-full max-sm:*:w-full">{n.sure > 0 && <Button icon={Sparkles} className="min-h-14" onClick={() => router.post('/centre/finance/bank/sure', {}, { preserveScroll: true })}>{n.sure === 1 ? 'Match the sure one' : `Match ${n.sure} sure ones`}</Button>}{!reading && <Button quiet icon={FileUp} className="min-h-14" onClick={() => setReading(true)}>Read a file</Button>}</div>
            </section>
            {reading && <Card title="Read a file" className="mt-4"><ReadFile ask={columns} onDone={() => setReading(false)} /></Card>}
            <Tiles tiles={[
                { area: 'centres', icon: Landmark, value: String(n.open), label: 'Without a match', note: 'Of all files' },
                { area: 'support', icon: Sparkles, value: String(n.sure), label: 'Sure ones', note: 'Only one thing fits' },
                { area: 'money', icon: ArrowDownLeft, value: money(n.in), label: 'In this month', note: 'As the bank says' },
                { area: 'store', icon: ArrowUpRight, value: money(n.out), label: 'Out this month', note: 'As the bank says' },
            ]} />
            <div className="mt-4 grid items-start gap-4 xl:grid-cols-[1.7fr_1fr]">
                <Card title="Lines of the bank" note={b.only === 'open' && n.open > b.lines.length ? `The newest ${b.lines.length} of ${n.open}` : b.only === 'done' ? 'The last match first' : 'The newest first'}>
                    <div role="group" aria-label="Which lines" className="mb-3 flex flex-wrap gap-2">{([['open', 'Without a match'], ['done', 'Done']] as const).map(([k, t]) => <button key={k} type="button" aria-pressed={b.only === k} className={chip(b.only === k)} onClick={() => router.get('/centre/finance/bank', k === 'done' ? { only: k } : {}, { preserveScroll: true })}>{t}</button>)}</div>
                    {b.lines.length === 0 ? <p className="rounded-2xl bg-k-tint p-4">{b.files.length === 0 ? 'No file yet.' : b.only === 'open' ? 'Nothing waits. Well done.' : 'Nothing is matched yet.'}</p> : <ul className="grid gap-2.5" aria-label="Lines of the bank">{b.lines.map((l) => <Line key={l.id} line={l} choices={b.choices} parts={frame.new.includes('money_check')} />)}</ul>}
                </Card>
                <div className="grid gap-4">
                    {b.files.length > 0 && <>
                        <ChartCard title="In and out" note="As the bank says, 6 months" first="Month" labels={b.months.labels} series={series} format={rand}><LineChart label="Money in and out per month" labels={b.months.labels} series={series} format={rand} /></ChartCard>
                        <Card title="Files that were read"><ul className="grid gap-2">{b.files.map((f) => <li key={f.id} className="border-b border-line pb-2 last:border-0"><b>{day(f.from)} to {day(f.to)}</b><span className="block text-mute">{f.added} new, {f.known} known{f.account && `. Account ending in ${f.account}`}. {f.by}, {day(f.day)}</span></li>)}</ul></Card>
                    </>}
                </div>
            </div>
        </FinanceShell>
    );
}
