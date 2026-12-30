import { newKey } from '@bwm/domain/bill';
import { finalNext, finalRules, finalSum, firstLines, needsWhy, ownWhole, unitCount, type FinalFile, type FinalLeft, type FinalLine, type WorkLine } from '@bwm/domain/stay-final';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarCheck, Check, CircleAlert, HandCoins, PiggyBank, Plus, Printer, ReceiptText, Save } from 'lucide-react';
import { useState } from 'react';
import { Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day, money } from '@/kit/money';
import { MoneyPill } from '@/kit/ownMoney';
import type { CentreFrame } from '@/kit/page';
import { MakePlan } from '@/kit/payplan';
import { Chips, small, WordsForm, wrong } from '@/kit/special';
import { Button, Card, Field } from '@/kit/ui';

const clock = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
const vats: [string, string][] = [['standard', 'With VAT'], ['zero', 'VAT of 0%'], ['exempt', 'No VAT']];

function Others({ f }: { f: FinalFile }) {
    return (
        <Card area="store" title="Other bills from these days" note="Does something stand on both?">
            {f.others.length === 0 ? <p>None in this program.</p> : <ul className="grid gap-2.5">{f.others.map((o) => <li key={o.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap justify-between gap-2"><b className="font-head text-lg">Bill {o.number}, {day(o.day)}</b><b className="num">{money(o.total)}</b></div><p className="break-words">{o.lines.join(', ')}</p></li>)}</ul>}
        </Card>
    );
}

/** The program found it, a person compares. Every other number needs a reason. */
function Write({ f, path, onDirty }: { f: FinalFile; path: string; onDirty: (yes: boolean) => void }) {
    const left = f.found.holes.map((h) => ({ key: h.key, why: f.draft?.left.find((l) => l.key === h.key && l.count === h.count)?.why ?? '' }));
    const form = useForm<{ list: string; lines: WorkLine[]; left: { key: string; why: string }[]; words: string; key: string }>({ list: f.draft?.list ?? f.fits ?? (f.lists.length === 1 ? f.lists[0]!.id : ''), lines: firstLines(f), left, words: f.draft?.words ?? '', key: newKey() });
    const d = form.data;
    const e = form.errors as Record<string, string | undefined>;
    const prices = f.lists.find((l) => l.id === d.list)?.prices ?? {};
    const sum = finalSum(d.lines, prices);
    const name = (id: string) => f.items.find((i) => i.id === id) ?? f.draft?.lines.find((l) => l.item === id);
    const free = f.items.filter((i) => prices[i.id] !== undefined && !d.lines.some((l) => l.item === i.id));
    const set = <K extends keyof typeof d>(k: K, v: (typeof d)[K]) => { form.setData((x) => ({ ...x, [k]: v })); form.clearErrors(); onDirty(true); };
    const change = (i: number, more: Partial<WorkLine>) => set('lines', d.lines.map((l, n) => (n === i ? { ...l, ...more } : l)));
    return (
        <form noValidate className="grid gap-4" onSubmit={(x) => { x.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: () => { onDirty(false); form.setData('key', newKey()); } }); }}>
            <Card area="money" title="What stands on the bill" note={f.draft ? `Draft of ${f.draft.by}, ${clock(f.draft.at)}` : 'The program found this. Compare it with your papers'}>
                {f.lists.length === 0 ? <p>No price list counts for this stay. Somebody writes one under Prices of a stay, and somebody else says yes.</p> : <Field label="Price list" unit={f.fits === null ? 'none fits this person by itself' : undefined} htmlFor="final-list" error={e.list}><select id="final-list" value={d.list} onChange={(x) => set('list', x.target.value)}><option value="">Choose</option>{f.lists.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}</select></Field>}
                <ul className="mt-4 grid gap-3" aria-label="Lines">{d.lines.map((l, i) => {
                    const of = name(l.item);
                    const found = f.found.counts[l.item] ?? 0;
                    const price = prices[l.item];
                    const asks = needsWhy(l, f.found.counts);
                    return (
                        <li key={l.item} data-testid="final-line" className={`rounded-2xl border-2 p-3.5 ${asks ? 'border-k bg-k-tint' : 'border-line'}`}>
                            <div className="flex flex-wrap items-start justify-between gap-2"><b className="min-w-32 flex-1 font-head text-lg break-words">{of?.name}<span className="block font-sans text-base font-normal text-mute">{price === undefined ? <span className="font-semibold text-bad">No price in this list</span> : `${money(price)} each`}</span></b><b className="num text-xl">{money(Number(l.count) * (price ?? 0) || 0)}</b></div>
                            <div className="mt-2 flex flex-wrap items-center gap-3"><input aria-label={`How many: ${of?.name}`} inputMode="numeric" maxLength={4} className="num !w-24" value={l.count} onChange={(x) => change(i, { count: x.target.value.replace(/\D/g, '') })} /><span>{found === 0 ? 'Added by a person' : `Found: ${unitCount(found, of?.unit ?? 'once')}`}{f.found.typed.includes(l.item) && ', counted by a person during the stay'}</span></div>
                            {wrong(e[`lines.${i}.count`])}
                            {asks && <div className="mt-2"><Field label="Why?" unit="your hospital reads it, the patient does not" htmlFor={`why-${i}`} error={e[`lines.${i}.why`]}><input id={`why-${i}`} maxLength={200} autoComplete="off" value={l.why} onChange={(x) => change(i, { why: x.target.value })} /></Field></div>}
                        </li>
                    );
                })}</ul>
                {d.lines.length === 0 && <p>Nothing was found. Add what belongs to this stay.</p>}
                {free.length > 0 && d.lines.length < finalRules.mostLines && <div className="mt-4"><Field label="Add something" htmlFor="final-add"><span className="flex gap-2.5"><select id="final-add" value="" onChange={(x) => x.target.value && set('lines', [...d.lines, { item: x.target.value, count: '1', why: '' }])}><option value="">Choose from the price list</option>{free.map((i) => <option key={i.id} value={i.id}>{i.name}</option>)}</select><Plus aria-hidden className="mt-3 shrink-0" /></span></Field></div>}
                <p className="mt-4 flex flex-wrap justify-between gap-3 border-t-2 border-ink pt-3 font-head text-2xl font-bold"><span>Together</span><span className="num" data-testid="final-total">{money(sum.total)}</span></p>
                {sum.missing.length > 0 && <p className="mt-1 font-semibold text-bad">Something has no price in this list. It is not in the sum.</p>}
            </Card>
            {f.found.holes.length > 0 && <Card area="day" title="Used, but without a price" note="It does not stand on the bill. Say what happens with it">
                <ul className="grid gap-3">{f.found.holes.map((h, i) => <li key={h.key} className="rounded-2xl bg-[#fff1cf] p-3.5"><b className="font-head text-lg break-words">{h.name}</b><p>{unitCount(h.count, h.unit)}</p><Field label="What happens with it?" unit="for example: we do not charge it" htmlFor={`left-${i}`}><input id={`left-${i}`} maxLength={200} autoComplete="off" value={d.left[i]?.why ?? ''} onChange={(x) => set('left', d.left.map((l, n) => (n === i ? { ...l, why: x.target.value } : l)))} /></Field></li>)}</ul>
            </Card>}
            <Card title="For the patient"><Field label="Something to explain?" unit="if you like, nothing about the illness" htmlFor="final-words" error={e.words}><textarea id="final-words" rows={2} maxLength={400} value={d.words} onChange={(x) => set('words', x.target.value)} /></Field></Card>
            <Button type="submit" icon={Save} quiet={!form.isDirty && f.draft !== null} className="min-h-14 text-xl max-sm:w-full" disabled={form.processing || f.lists.length === 0}>Save the draft</Button>
        </form>
    );
}

function Vat({ items, may }: { items: { id: string; name: string }[]; may: boolean }) {
    return (
        <div className="mb-4 rounded-2xl bg-[#fff1cf] p-3.5"><b>Is VAT in the price?</b><p>Your accountant knows it. It is asked once for each thing.</p>
            {may ? <ul className="mt-3 grid gap-3">{items.map((i) => <li key={i.id}><Chips label={i.name} about={i.name} options={vats} value="" onPick={(kind) => router.post(`/centre/stay-bills/vat/${i.id}`, { kind }, { preserveScroll: true })} /></li>)}</ul> : <p className="mt-1">{items.map((i) => i.name).join(', ')}. The owner or the practice manager says it.</p>}</div>
    );
}

/** One of the first bills: somebody who did not write it compares every line. */
function Look({ f }: { f: FinalFile }) {
    const l = f.look!;
    const [no, setNo] = useState(false);
    const to = `/centre/money-today/looks/${f.draft!.id}`;
    return (
        <Card area="control" title="A second person looks" note="One of the first bills of your hospital">
            {l.state !== 'none' && <p className="break-words"><b>{l.state === 'fine' ? 'Looked at, and right.' : 'Something was found:'}</b> {l.words} <span className="text-mute">{l.by}</span></p>}
            {l.state !== 'fine' && (l.mine ? <p>You wrote this draft. Somebody else has to compare it with the papers.</p> : !f.mayLook ? <p>It waits for somebody who works with bills.</p> : no ? <WordsForm path={to} name="words" label="What is wrong?" button="Write it down" more={{ fine: false }} onDone={() => setNo(false)} />
                : <><p className="mb-3">Compare every line with the papers of the stay.</p><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setNo(true)}>Something is wrong</Button><Button icon={Check} onClick={() => router.post(to, { fine: true }, { preserveScroll: true })}>It is right</Button></div></>)}
        </Card>
    );
}

function Close({ f, path, dirty }: { f: FinalFile; path: string; dirty: boolean }) {
    const x = f.draft!;
    const form = useForm({ draft: x.id, read: false as boolean, others: false as boolean, billTo: '' });
    const address = f.address !== null && x.total > f.address.above;
    const stop = dirty ? 'Save the draft first.' : f.here ? 'This person is still here. Close it after the stay, because a night can still come.' : x.vat.length > 0 ? null : x.stops;
    if (!f.can.close) return <Card area="money" title="Close the bill"><p>The draft is ready for somebody who makes bills. That can be another person, and a second look is good.</p></Card>;
    return (
        <Card area="money" title="Close the bill" note={money(x.total)}>
            {x.vat.length > 0 && !dirty && <Vat items={x.vat} may={f.can.vat} />}
            {stop !== null ? <p className="flex items-start gap-2 font-semibold"><CircleAlert aria-hidden className="mt-0.5 shrink-0" />{stop}</p> : x.vat.length === 0 && (
                <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, draft: x.id })); form.post(`${path}/close`, { preserveScroll: true }); }}>
                    <Tick on={form.data.read} onFlip={() => { form.setData('read', !form.data.read); form.clearErrors('read'); }}>I have compared every line</Tick>{wrong(form.errors.read)}
                    <Tick on={form.data.others} onFlip={() => { form.setData('others', !form.data.others); form.clearErrors('others'); }}>{f.others.length === 0 ? 'Nothing of this was billed before' : `I have looked at the other ${f.others.length === 1 ? 'bill' : 'bills'}. Nothing stands twice`}</Tick>{wrong(form.errors.others)}
                    {address && <Field label="Address for the bill" unit={`needed with VAT above ${money(f.address!.above)}`} htmlFor="final-to" error={form.errors.billTo}><textarea id="final-to" rows={3} maxLength={300} value={form.data.billTo} onChange={(e) => form.setData('billTo', e.target.value)} /></Field>}
                    <Button type="submit" icon={Check} className="min-h-14 text-xl max-sm:w-full" disabled={form.processing}>Close it: {money(x.total)}</Button>
                    <p className="text-mute">It gets a number. After that it cannot be changed, only taken back and written new. Nothing goes out by itself.</p>
                </form>)}
        </Card>
    );
}

const Lines = ({ lines, left }: { lines: FinalLine[]; left: FinalLeft[] }) => (
    <><ul className="grid gap-2.5">{lines.filter((l) => l.count > 0 || l.why).map((l) => <li key={l.item} className="flex justify-between gap-3 border-b border-line pb-2.5"><span className="min-w-0 break-words"><b>{l.name}</b><span className="block text-mute">{unitCount(l.count, l.unit)}, {money(l.cents)} each</span>{l.count !== l.found && <span className="block">{l.found === 0 ? 'Added by a person.' : `The program found ${l.found}.`} {l.why}</span>}</span><span className="whitespace-nowrap tabular-nums">{money(l.count * l.cents)}</span></li>)}</ul>
        {left.map((l) => <p key={l.key} className="mt-2 rounded-xl bg-[#fff1cf] p-2.5 break-words"><b>Not charged: {l.name}, {unitCount(l.count, l.unit)}.</b> {l.why}</p>)}</>
);

function Closed({ f, path }: { f: FinalFile; path: string }) {
    const c = f.closed!;
    const [plan, setPlan] = useState(false);
    const [busy, setBusy] = useState(false);
    const [key] = useState(newKey);
    return (
        <div className="grid items-start gap-4 lg:grid-cols-2">
            <Card area="money" title={`Bill ${c.number}`} note={`Closed by ${c.by}, ${clock(c.at)}`} action={<MoneyPill state={c.state} />}><Lines lines={c.lines} left={c.left} />
                <p className="mt-3 flex justify-between gap-3 font-head text-2xl font-bold"><span>Whole bill</span><span className="num">{money(c.total)}</span></p>
                {c.words && <p className="mt-2 break-words"><b>For the patient:</b> {c.words}</p>}
                <div className="mt-4 flex flex-wrap gap-2.5"><Button quiet icon={Printer} onClick={() => router.visit(`/centre/bills/${c.bill}/paper`)}>The paper</Button><Button quiet icon={ReceiptText} onClick={() => router.visit(`/centre/bills/${c.bill}`)}>Open the bill</Button></div>
            </Card>
            <div className="grid min-w-0 gap-4">
                <Card area={c.due > 0 ? 'store' : 'centres'} title="What the patient pays now"><p className="num font-head text-4xl font-bold" data-testid="final-due">{money(c.due)}</p>
                    {c.aid > 0 && <p>The medical aid paid {money(c.aid)}.</p>}{f.told && <p>Told before: {f.told.least === f.told.most ? money(f.told.most) : `${money(f.told.least)} to ${money(f.told.most)}`}.{ownWhole(c) > f.told.most && <b> It is more now. Explain why, before you ask for it.</b>}</p>}
                    <p className="mt-3 rounded-2xl bg-k-tint p-3.5 text-lg font-semibold">{finalNext(f)}</p>
                    {f.held > 0 && <div className="mt-4 rounded-2xl border-[1.5px] border-line p-3.5"><p className="flex items-center gap-2"><PiggyBank aria-hidden className="shrink-0" /><span><b>{money(f.held)}</b> deposit is here.</span></p><div className="mt-2.5 flex flex-wrap gap-2.5">{f.can.close && c.due > 0 && <Button icon={HandCoins} disabled={busy} onClick={() => router.post(`${path}/deposit`, { key }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>Use {money(Math.min(f.held, c.due))} for this bill</Button>}{c.due === 0 && f.admission && c.open === 0 && <p>What is left belongs to the patient. Give it back on the page of the admission.</p>}</div></div>}
                    {f.can.close && f.aid && c.open > 0 && <Button quiet className="mt-4" icon={HandCoins} onClick={() => router.visit(`/centre/bills/${c.bill}`)}>{c.part === null ? 'Write down the own part' : 'Change the own part'}</Button>}
                </Card>
                {f.plan && f.plan.owes > 0 && <Card area="centres" title="Is it too much at once?" note="Paying in parts costs nothing extra">{f.plan.has ? <><p>There is a plan already.</p><Button quiet className={`${small} mt-2.5`} onClick={() => router.visit('/centre/plans')}>Look at the plan</Button></> : plan ? <MakePlan r={{ id: f.file, cents: f.plan.owes }} today={f.plan.today} onDone={() => setPlan(false)} /> : <><p>{money(f.plan.owes)} in all, for everything this patient pays now. Both agree, or it does not count.</p><Button icon={CalendarCheck} className="mt-3" onClick={() => setPlan(true)}>Offer to pay in parts</Button></>}</Card>}
                <Others f={f} />
            </div>
        </div>
    );
}

/** One stay, one bill. */
export default function StayBill({ file: f, ...frame }: CentreFrame & { file: FinalFile }) {
    const path = `/centre/stay-bills/${f.id}`;
    const [dirty, setDirty] = useState(false);
    const [none, setNone] = useState(false);
    return (
        <CentreShell at="stayBills" title="Bill of a stay" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/stay-bills')}>All stays</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{f.patient.name}</h2><p className="mt-1 text-lg">{day(f.from)} to {f.until ? day(f.until) : 'today, still here'}, {unitCount(f.nights, 'night')}</p><p>File {f.patient.number}, stay {f.number}. {f.aid ? `Medical aid: ${f.aid}` : 'Pays without a medical aid'}</p></section>
            {f.died && <p className="mt-4 rounded-2xl bg-[#e8ecff] p-4"><b>This person has died.</b> No message goes out, and the bill does not come up in an account by itself. Somebody talks with the family first.</p>}
            {f.back && !f.closed && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4"><b>The bill was taken back.</b> You can write a new one.</p>}
            {f.none && <p className="mt-4 rounded-2xl bg-[#fff1cf] p-4 break-words"><b>No bill from here:</b> {f.none.why}<span className="block text-mute">{f.none.by}, {clock(f.none.at)}. You can still write one below.</span></p>}
            <div className="mt-4">{f.closed ? <Closed f={f} path={path} /> : (
                <div className="grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                    <Write key={f.draft?.id ?? 'new'} f={f} path={path} onDirty={setDirty} />
                    <div className="grid min-w-0 gap-4">
                        <Others f={f} />
                        {(f.told || f.held > 0) && <Card area="support" title="Good to know">{f.told && <p>The patient was told: {f.told.least === f.told.most ? `about ${money(f.told.most)}` : `${money(f.told.least)} to ${money(f.told.most)}`} to pay.</p>}{f.held > 0 && <p>{money(f.held)} deposit is here. After closing it can pay the bill.</p>}</Card>}
                        {f.draft && f.look && <Look f={f} />}
                        {f.draft && <Close key={f.draft.id} f={f} path={path} dirty={dirty} />}
                        {f.can.close && !f.here && !f.none && (none ? <Card title="No bill from here"><WordsForm path={`${path}/none`} label="Why?" button="Take it off the list" more={{ key: newKey() }} onDone={() => setNone(false)} /></Card> : <Button quiet onClick={() => setNone(true)}>It was billed in another way</Button>)}
                    </div>
                </div>)}</div>
        </CentreShell>
    );
}
