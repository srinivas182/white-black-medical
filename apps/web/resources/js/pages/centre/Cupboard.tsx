import { newKey } from '@bwm/domain/bill';
import { moveWords, signed, wasteWords } from '@bwm/domain/shelf';
import { levelWords, stockLook, type Cupboard as Box, type CupboardStock } from '@bwm/domain/ward-stock';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarClock, ClipboardCheck, Hand, PackageMinus, SlidersHorizontal, Tag, Truck, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { batchWords, LockPill, NotGiving, SecondCard, TakeForm, TripCard } from '@/kit/cupboards';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { ScanCard, ScanField, useScan } from '@/kit/scan';
import { when } from '@/kit/shelf';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Does = '' | 'take' | 'count' | 'send' | 'level';
const digits = (v: string) => v.replace(/\D/g, '');

function Take({ c, scans, onDone }: { c: Box; scans: boolean; onDone: () => void }) {
    const [stay, setStay] = useState('');
    const { last, error, busy, send } = useScan({}, (s) => { if (s.result === 'patient' && s.patient && c.patients.some((p) => p.id === s.patient?.stay)) setStay(s.patient.stay); });
    const away = last?.result === 'patient' && !c.patients.some((p) => p.id === last.patient?.stay);
    const who = c.patients.find((p) => p.id === stay);
    return (
        <Card area="support" title="Take for a patient" className="mt-4"><div className="grid gap-4">
            {c.patients.length === 0 ? <><p>Nobody lies on this ward now. For a patient of another ward, open the patient first.</p><Button quiet className="justify-self-start" onClick={onDone}>Back</Button></> : <Chips label="For whom?" options={c.patients.map((p) => [p.id, p.place ? `${p.name}, ${p.place}` : p.name])} value={stay} onPick={setStay} />}
            {!who && scans && c.patients.length > 0 && <><ScanField id="take-band" label="Or scan the band" error={error} busy={busy} onCode={(x) => void send(x)} />{last && last.result !== 'patient' && <ScanCard s={last} />}{away && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>{last?.patient?.name} does not lie on this ward.</b> Open this patient first.</p>}</>}
            {who && <TakeForm key={who.id} stay={who.id} cupboard={c.id} locked={c.locked} stock={c.stock} name={who.name} to="cupboard" onDone={onDone} />}
        </div></Card>
    );
}

function Count({ c, onDone }: { c: Box; onDone: () => void }) {
    const form = useForm<{ key: string; lines: Record<string, { found: string; why: string }> }>({ key: newKey(), lines: {} });
    const errors = form.errors as Record<string, string | undefined>;
    const at = (id: string) => form.data.lines[id] ?? { found: '', why: '' };
    const set = (id: string, change: Partial<{ found: string; why: string }>) => { form.setData('lines', { ...form.data.lines, [id]: { ...at(id), ...change } }); form.clearErrors(`lines.${id}` as never); };
    const done = c.stock.filter((s) => at(s.id).found !== '').length;
    return (
        <Card area="day" title="Count" note="Type what you see. We do not show what should be there" className="mt-4">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/beds/cupboards/${c.id}/count`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <p aria-live="polite" className="font-semibold">{done} of {c.stock.length} counted. You can leave the rest empty.</p>
                <ul className="grid gap-2 lg:grid-cols-2">{c.stock.map((s) => { const e = errors[`lines.${s.id}`] ?? errors[`lines.${s.id}.found`]; return (
                    <li key={s.id} className="rounded-2xl border-2 border-line p-3"><div className="flex items-center gap-3"><label htmlFor={`c-${s.id}`} className="min-w-0 flex-1 break-words"><b>{s.name}</b><span className="block font-normal text-mute">{batchWords(s)}, in {s.unit}</span></label><input id={`c-${s.id}`} className="!w-24 text-right" inputMode="numeric" autoComplete="off" maxLength={6} value={at(s.id).found} onChange={(x) => set(s.id, { found: digits(x.target.value) })} /></div>
                        {(e || at(s.id).why !== '') && <div className="mt-3"><Field label="Why is it different?" htmlFor={`w-${s.id}`} error={e}><input id={`w-${s.id}`} maxLength={200} autoComplete="off" value={at(s.id).why} onChange={(x) => set(s.id, { why: x.target.value })} /></Field></div>}</li>
                ); })}</ul>
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={ClipboardCheck} disabled={form.processing || done === 0}>I have counted</Button><Button quiet onClick={onDone}>Back</Button></div>
            </form>
        </Card>
    );
}

function Send({ c, onDone }: { c: Box; onDone: () => void }) {
    const form = useForm({ key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    const [want, setWant] = useState<Record<string, string>>(() => Object.fromEntries(c.shelf.filter((s) => s.ask > 0 && s.there > 0).map((s) => [s.id, String(Math.min(s.ask, s.there))])));
    const [all, setAll] = useState(false);
    const rows = c.shelf.filter((s) => all || s.ask > 0);
    const lines = Object.entries(want).filter(([, n]) => Number(n) > 0).map(([item, amount]) => ({ item, amount: Number(amount) }));
    return (
        <Card area="support" title="Fill it up" note="Filled in from the numbers of this cupboard. What ends first goes first" className="mt-4">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, lines }) as never); form.post(`/centre/beds/cupboards/${c.id}/send`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                {rows.length === 0 && <p>Everything is full. You can still send something.</p>}
                <ul className="grid gap-2 lg:grid-cols-2">{rows.map((s) => <li key={s.id} className={`flex items-center gap-3 rounded-2xl border-2 p-3 ${Number(want[s.id]) ? 'border-k bg-k-tint' : 'border-line'}`}><label htmlFor={`s-${s.id}`} className="min-w-0 flex-1 break-words"><b>{s.name}</b><span className="block font-normal text-mute">{s.there} {s.unit} on the shelf{s.ask > 0 && `, ${s.ask} would fill it up`}</span></label><input id={`s-${s.id}`} className="!w-24 text-right" inputMode="numeric" autoComplete="off" maxLength={6} placeholder="0" value={want[s.id] ?? ''} onChange={(e) => { setWant({ ...want, [s.id]: digits(e.target.value) }); form.clearErrors(); }} /></li>)}</ul>
                {!all && c.shelf.length > rows.length && <Button quiet className={`${small} justify-self-start`} onClick={() => setAll(true)}>Show everything on the shelf</Button>}
                {wrong(errors.lines ?? Object.entries(errors).find(([k]) => k.startsWith('lines.'))?.[1])}
                <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button type="submit" icon={Truck} disabled={form.processing || lines.length === 0}>Send {lines.length} {lines.length === 1 ? 'thing' : 'things'}</Button><Button quiet onClick={onDone}>Back</Button></div>
            </form>
        </Card>
    );
}

function Level({ c, onDone }: { c: Box; onDone: () => void }) {
    const form = useForm({ key: newKey(), item: '', least: '', full: '' });
    const pick = (id: string) => { const now = c.items.find((i) => i.id === id); form.setData({ ...form.data, item: id, least: now?.least?.toString() ?? '', full: now?.full?.toString() ?? '' }); form.clearErrors(); };
    const field = (k: 'least' | 'full', label: string, unit: string) => <Field label={label} unit={unit} htmlFor={`l-${k}`} error={form.errors[k]}><input id={`l-${k}`} inputMode="numeric" maxLength={6} autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, digits(e.target.value)); form.clearErrors(k); }} /></Field>;
    return (
        <Card area="setup" title="How much belongs in it" note="Your hospital decides. We propose no numbers" className="mt-4">
            <form noValidate className="grid gap-4 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/beds/cupboards/${c.id}/levels`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { form.setData({ key: newKey(), item: '', least: '', full: '' }); } } }); }}>
                <div className="sm:col-span-2"><Field label="What is it?" htmlFor="l-item" error={form.errors.item}><select id="l-item" value={form.data.item} onChange={(e) => pick(e.target.value)}><option value="">Choose</option>{c.things.map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}</select></Field></div>
                {field('least', 'At least', 'below it runs low')}{field('full', 'Filled up to', 'after filling')}
                <div className="flex flex-wrap gap-2.5 sm:col-span-2 max-sm:*:w-full"><Button type="submit" disabled={form.processing}>Save</Button><Button quiet onClick={onDone}>Ready</Button></div>
            </form>
        </Card>
    );
}

function Labels({ most, onPrint, onDone }: { most: number; onPrint: (n: number) => void; onDone: () => void }) {
    const [n, setN] = useState(String(most));
    return <form noValidate className="mt-2 grid gap-3 rounded-2xl bg-k-tint p-3.5 text-left" onSubmit={(e) => { e.preventDefault(); if (Number(n) > 0) onPrint(Math.min(60, Number(n))); }}><Field label="How many labels?" unit="at most 60 at one time" htmlFor="tag-n"><input id="tag-n" inputMode="numeric" maxLength={2} autoComplete="off" value={n} onChange={(e) => setN(digits(e.target.value))} /></Field><div className="flex flex-wrap gap-2.5"><Button type="submit" disabled={!Number(n)}>Show the labels</Button><Button quiet onClick={onDone}>Back</Button></div></form>;
}

/** Away from here: back to the shelf, or thrown away. */
function Away({ c, s, onDone }: { c: Box; s: CupboardStock; onDone: () => void }) {
    const [way, setWay] = useState<'back' | 'waste'>('back');
    const form = useForm({ key: newKey(), stock: s.id, amount: s.state === 'good' || s.state === 'soon' ? '' : String(s.count), why: '', words: '' });
    return (
        <form noValidate className="mt-2 grid gap-3 rounded-2xl bg-k-tint p-3.5 text-left" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/beds/cupboards/${c.id}/${way}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {!s.book && <Chips label="What happens with it?" options={[['back', 'Back to the shelf'], ['waste', 'Thrown away']]} value={way} onPick={setWay} />}
            {s.book && <p>It stands in the book for controlled medicines. It goes back to the pharmacy, also when it is broken.</p>}
            <Field label="How many?" unit={`${s.count} ${s.unit} here`} htmlFor="aw-n" error={form.errors.amount}><input id="aw-n" inputMode="numeric" maxLength={6} autoComplete="off" value={form.data.amount} onChange={(e) => { form.setData('amount', digits(e.target.value)); form.clearErrors('amount'); }} /></Field>
            {way === 'waste' && <><Chips label="Why?" options={Object.entries(wasteWords) as [string, string][]} value={form.data.why} onPick={(v) => { form.setData('why', v); form.clearErrors('why'); }} error={form.errors.why} /><Field label="More words" unit="can stay empty" htmlFor="aw-w" error={form.errors.words}><input id="aw-w" maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field></>}
            {wrong((form.errors as Record<string, string>).stock)}
            <div className="flex flex-wrap gap-2.5"><Button type="submit" disabled={form.processing}>{way === 'back' ? 'Send it back' : 'Write it down'}</Button><Button quiet onClick={onDone}>Back</Button></div>
        </form>
    );
}

export default function Cupboard({ cupboard: c, ...frame }: CentreFrame & { cupboard: Box }) {
    const [does, setDoes] = useState<Does>('');
    const [away, setAway] = useState('');
    const low = c.items.filter((i) => i.low).length;
    const bad = c.stock.filter((s) => s.state === 'ended' || s.state === 'pulled').length;
    const labels = (c.can.use || c.can.fill) && frame.new.includes('ward-scans');
    const print = (stock: string | null, many: number) => router.post(`/centre/beds/cupboards/${c.id}/label`, { stock, many });
    const [tags, setTags] = useState('');
    const start = (d: Does) => { setDoes(d); setAway(''); };
    const back = () => setDoes('');
    const [all, setAll] = useState(false);
    return (
        <CentreShell at="beds" title={c.name} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/cupboards')}>All cupboards</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{c.name}</h2><p className="mt-1 text-lg">{c.ward}. {bad > 0 ? `${bad} ${bad === 1 ? 'batch has' : 'batches have'} to go back.` : low > 0 ? `${low} ${low === 1 ? 'thing runs' : 'things run'} low.` : c.stock.length === 0 ? 'Nothing lies here yet.' : 'Enough of everything.'}</p>{c.locked && <p className="mt-2"><LockPill /></p>}</div>
                {does === '' && (c.can.use ? <Button icon={Hand} className="min-h-14 max-sm:w-full" disabled={c.stock.length === 0} onClick={() => start('take')}>Take for a patient</Button> : c.can.fill && <Button icon={Truck} className="min-h-14 max-sm:w-full" onClick={() => start('send')}>Fill it up</Button>)}</section>
            {does === '' && <nav aria-label="Cupboard" className="mt-4 flex flex-wrap gap-2.5 max-sm:*:w-full">
                {c.can.use && c.stock.length > 0 && <Button quiet icon={ClipboardCheck} onClick={() => start('count')}>Count</Button>}
                {c.can.fill && c.can.use && <Button quiet icon={Truck} onClick={() => start('send')}>Fill it up</Button>}
                {c.can.setup && <Button quiet icon={SlidersHorizontal} onClick={() => start('level')}>How much belongs in it</Button>}
                {labels && <Button quiet icon={Tag} onClick={() => print(null, 1)}>Label for this cupboard</Button>}
                {c.can.setup && c.stock.length === 0 && c.receive.length + c.away.length === 0 && <Button quiet onClick={() => router.post(`/centre/beds/cupboards/${c.id}/close`)}>Close this cupboard</Button>}
            </nav>}
            {does === 'take' && <Take c={c} scans={!!frame.can.wardScan && frame.new.includes('ward-scans')} onDone={back} />}{does === 'count' && <Count c={c} onDone={back} />}{does === 'send' && <Send c={c} onDone={back} />}{does === 'level' && <Level c={c} onDone={back} />}
            {/* One thing at a time. And whoever counts must not read the number first. */}{does === '' && <>
            <Tiles tiles={[
                { area: 'centres', icon: Hand, value: String(c.items.length), label: 'Things' }, { area: 'day', icon: PackageMinus, value: String(low), label: 'Run low' },
                { area: 'store', icon: CalendarClock, value: String(c.stock.filter((s) => s.state !== 'good').length), label: 'End soon or go back' }, { area: 'support', icon: Truck, value: String(c.receive.length + c.away.length), label: 'On the way' },
            ]} />
            {c.receive.length + c.seconds.length > 0 && <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                {c.receive.length > 0 && <Card area="support" title="To receive" note="Count it, then type the number"><ul className="grid gap-3">{c.receive.map((t) => <TripCard key={t.id} t={t} to={c.id} may="receive" />)}</ul></Card>}
                {c.seconds.length > 0 && <Card area="control" title="Second name" note="Look into the cupboard before you tap"><ul className="grid gap-3">{c.seconds.map((m) => <SecondCard key={m.id} m={m} to={c.id} />)}</ul></Card>}
            </div>}
                <Card area="centres" title="What lies here" className="mt-4">
                    {c.stock.length === 0 ? <p>Nothing yet.</p> : <ul className="grid gap-2.5 lg:grid-cols-2">{c.stock.map((s) => <li key={s.id} className={`rounded-2xl border-2 p-3.5 ${s.state === 'ended' || s.state === 'pulled' ? 'border-bad bg-[#fff5f6]' : 'border-line'}`}>
                        <div className="flex items-start justify-between gap-3"><h3 className="min-w-0 text-lg break-words">{s.name}<span className="block font-body text-base font-normal text-mute">{batchWords(s)}</span></h3><p className="shrink-0 text-right"><b className="num text-2xl">{s.count}</b><span className="block text-mute">{s.unit}</span></p></div>
                        {(s.state !== 'good' || labels || (c.can.use && away !== s.id)) && <div className="mt-2 flex flex-wrap items-center gap-2">{s.state !== 'good' && <Pill area={stockLook[s.state].area}>{stockLook[s.state].words}</Pill>}{c.can.use && away !== s.id && <Button quiet={s.state === 'good' || s.state === 'soon'} icon={Undo2} className={small} aria-label={`Send back or throw away: ${s.name}, ${s.batch}`} onClick={() => { setAway(s.id); setTags(''); }}>Back or away</Button>}{labels && tags !== s.id && <Button quiet icon={Tag} className={small} aria-label={`Print labels for ${s.name}, ${s.batch}`} onClick={() => { setTags(s.id); setAway(''); }}>Labels</Button>}</div>}
                        {tags === s.id && <Labels most={Math.min(60, s.count)} onPrint={(n) => print(s.id, n)} onDone={() => setTags('')} />}
                        {away === s.id && <Away c={c} s={s} onDone={() => setAway('')} />}
                    </li>)}</ul>}
                </Card>
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <Card area="day" title="How much belongs here">{c.items.length === 0 ? <p>Nothing written yet.</p> : <ul className="grid gap-2">{c.items.map((i) => <li key={i.id} className="flex justify-between gap-3 border-b border-line pb-2 last:border-0"><span className="min-w-0 break-words"><b>{i.name}</b><span className="block text-mute">{levelWords(i)}</span></span><span className="shrink-0 text-right"><b className="num">{i.left}</b>{i.low && <span className="mt-1 block"><Pill area="day">Low</Pill></span>}</span></li>)}</ul>}</Card>
                    <div className="grid gap-4">{c.away.length > 0 && <Card area="support" title="Waits for others"><ul className="grid gap-3">{c.away.map((t) => <TripCard key={t.id} t={t} may={null} />)}</ul></Card>}
                        <Card area="control" title="Counted">{c.counts.length === 0 ? <p>Never counted yet.</p> : <ul className="grid gap-2">{c.counts.map((x) => <li key={x.at} className="flex justify-between gap-3 border-b border-line pb-2 last:border-0"><span>{when(x.at)}<span className="block text-mute">{x.by}, {x.lines} {x.lines === 1 ? 'line' : 'lines'}</span></span><b>{x.differences === 0 ? 'Everything fits' : `${x.differences} did not fit`}</b></li>)}</ul>}</Card></div>
                </div>
                <Card area="setup" title={c.locked ? 'Every line, with what was left' : 'Last lines'} note="Nobody can change them. A mistake gets a line of its own" className="mt-4">
                    <List rows={all ? c.lines : c.lines.slice(0, 10)} id={(m) => String(m.id)} caption="Lines of this cupboard" empty="Nothing yet." columns={[
                        { title: 'What', cell: (m) => <span className="break-words"><b>{m.name}</b><span className="block text-base text-mute">{moveWords[m.kind]}{m.patient && `, ${m.patient}`}{m.words && `. ${m.words}`}</span></span> },
                        { title: 'When', cell: (m) => when(m.at) }, { title: 'Who', cell: (m) => <span className="break-words">{m.by}{m.second && ` and ${m.second}`}{m.waits && <span className="block font-semibold text-[#8a5200]">Second name is missing</span>}</span> },
                        { title: 'Change', right: true, cell: (m) => <b className="num">{signed(m.amount)}</b> }, { title: 'Left here', right: true, cell: (m) => <span className="num">{m.balance}</span> },
                    ]} />
                    {!all && c.lines.length > 10 && <Button quiet className={`${small} mt-3 max-sm:w-full`} onClick={() => setAll(true)}>Show all {c.lines.length} lines</Button>}
                </Card>
            </>}
            <NotGiving />
        </CentreShell>
    );
}
