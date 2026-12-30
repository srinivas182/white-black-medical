import { percent, taxSays, vendorAll, vendorLeft, waySays, type CountryMoneyPage, type LocalWay } from '@bwm/domain/local-money';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Check, Percent, Plus, Smartphone, Store, UserRoundCheck } from 'lucide-react';
import { useState } from 'react';
import { VendorPoints } from '@/kit/firstvendor';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { day } from '@/kit/money';
import { small, taken } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

type P = CountryMoneyPage;

/** A few boxes and one button. All forms of this page are this simple. */
function Few({ path, boxes, button, onDone, words }: { path: string; boxes: { key: string; label: string; unit?: string; date?: { min?: string; max?: string }; first?: string; most?: number }[]; button: string; onDone: () => void; words?: string }) {
    const form = useForm<Record<string, string>>(Object.fromEntries(boxes.map((b) => [b.key, b.first ?? ''])));
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            {words && <p>{words}</p>}
            {boxes.map((b) => <Field key={b.key} label={b.label} unit={b.unit} htmlFor={`few-${b.key}`} error={form.errors[b.key]}><input id={`few-${b.key}`} type={b.date ? 'date' : 'text'} {...b.date} className={b.date ? 'sm:!w-56' : undefined} maxLength={b.date ? undefined : (b.most ?? 120)} autoComplete="off" value={form.data[b.key]} onChange={(e) => { form.setData(b.key, e.target.value); form.clearErrors(b.key); }} /></Field>)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} disabled={form.processing}>{button}</Button></div>
        </form>
    );
}

const lock = (setBusy: (b: boolean) => void) => ({ preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });

function Tax({ p }: { p: P }) {
    const [adds, setAdds] = useState(false);
    const [busy, setBusy] = useState(false);
    const path = `/hq/countries/${p.code}/money/tax`;
    if (p.rate === null) return <Card area="setup" title="Tax"><p>The country is not in the program yet. The technical team writes the first rate there, after an accountant has said it.</p></Card>;
    return (
        <Card area="setup" title="Tax on services" note="From its day on, bills use the new rate by themselves">
            <ul className="grid gap-1.5">{p.rates.map((r) => <li key={r.from} className="flex justify-between gap-3 border-b border-line pb-1.5 last:border-0"><span>{r.from > p.today ? 'From' : 'Since'} {day(r.from)}</span><b className="num text-lg">{percent(r.rate)}</b></li>)}</ul>
            {p.changes.length > 0 && <><h3 className="mt-4 text-lg">Written here</h3><ul className="mt-2 grid gap-3">{p.changes.map((c) => <li key={c.id} data-testid="tax" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 basis-40 font-head text-lg">{percent(c.rate)} from {day(c.from)}</b><Pill area={taxSays[c.state][1]}>{taxSays[c.state][0]}</Pill></div>
                <p className="text-mute break-words">{c.source}. Typed by {c.by}{c.checked && `, checked by ${c.checked}`}</p>{c.state === 'waits' && c.mine && <p>You have typed it. Another person has to look at the source.</p>}
                {c.state !== 'counts' && <div className="mt-2 flex flex-wrap gap-2">{c.state === 'waits' && !c.mine && <Button icon={Check} className={small} disabled={busy} aria-label={`The source says so: ${percent(c.rate)} from ${day(c.from)}`} onClick={() => router.post(`${path}/${c.id}/check`, {}, lock(setBusy))}>The source says so</Button>}<Button quiet className={small} disabled={busy} aria-label={`Take out ${percent(c.rate)} from ${day(c.from)}`} onClick={() => router.post(`${path}/${c.id}/off`, {}, lock(setBusy))}>Take out</Button></div>}</li>)}</ul></>}
            {adds ? <Few path={path} button="Write it down" onDone={() => setAdds(false)} boxes={[{ key: 'rate', label: 'New tax', unit: 'percent', most: 6 }, { key: 'from', label: 'First day', date: { min: p.tomorrow } }, { key: 'source', label: 'Where does it stand?', unit: 'law, page or letter', most: 300 }]} /> : <Button quiet icon={Plus} className={`${small} mt-3`} onClick={() => setAdds(true)}>The tax changes</Button>}
        </Card>
    );
}

function WayRow({ w, p }: { w: LocalWay; p: P }) {
    const [read, setRead] = useState(false);
    const [busy, setBusy] = useState(false);
    const path = `/hq/countries/${p.code}/money/ways/${w.id}`;
    return (
        <li data-testid="way" className="rounded-2xl border-[1.5px] border-line p-3.5"><div className="flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 basis-40 font-head text-lg break-words">{w.title}</b><Pill area={waySays[w.state][1]}>{waySays[w.state][0]}</Pill></div>
            <p className="break-words">{w.numberName}, for example {w.numberHint}. {w.codeName}.</p><p className="text-mute break-words">{w.source}. Written by {w.by}</p>{w.checked && <p className="break-words">Read by {w.checked.expert}, {w.checked.is}, {day(w.checked.on)}. Typed by {w.checked.by}</p>}
            {read ? <Few path={`${path}/check`} button="Centres may use it" onDone={() => setRead(false)} words="Somebody who lives there pays like this, and says that the words are right." boxes={[{ key: 'expert', label: 'Who has read it?' }, { key: 'is', label: 'What does this person do there?' }, { key: 'on', label: 'On which day?', date: { max: p.today }, first: p.today }]} />
                : w.state !== 'off' && <div className="mt-2 flex flex-wrap gap-2">{w.state === 'waits' && (w.mine ? <p className="w-full text-mute">You have written it. Another person of HQ types who has read it.</p> : <Button icon={UserRoundCheck} className={small} aria-label={`Somebody has read it: ${w.title}`} onClick={() => setRead(true)}>Somebody has read it</Button>)}<Button quiet className={small} disabled={busy} aria-label={`Do not use it any more: ${w.title}`} onClick={() => router.post(`${path}/off`, {}, lock(setBusy))}>Do not use it any more</Button></div>}</li>
    );
}

function Vendor({ p }: { p: P }) {
    const [pick, setPick] = useState('');
    const [says, setSays] = useState('');
    const [busy, setBusy] = useState(false);
    const path = `/hq/countries/${p.code}/money/vendor`;
    const v = p.vendor;
    return (
        <Card area="store" title="First vendor" note="Who sells first in this country. Choosing it opens nothing">
            {v ? <><div className="mb-3 flex flex-wrap items-center gap-2"><b className="min-w-0 flex-1 basis-40 font-head text-xl break-words">{v.name}</b><Pill area={vendorLeft(v) ? 'day' : 'money'}>{vendorAll(v) - vendorLeft(v)} of {vendorAll(v)} ready</Pill></div><p className="mb-3 text-mute">{v.town}. Chosen by {v.by}</p>
                <VendorPoints v={v} say={(key) => { const a = v.asks.find((x) => x.key === key)!; return says === key ? <Few path={`${path}/${key}`} button="Save the answer" onDone={() => setSays('')} boxes={[{ key: 'words', label: 'The answer', most: 500 }, { key: 'person', label: 'Who has said it?' }, { key: 'on', label: 'On which day?', date: { max: p.today }, first: p.today }]} /> : <Button quiet className={`${small} mt-1.5`} aria-label={`${a.last ? 'Change the answer' : 'Write the answer'}: ${a.title}`} onClick={() => setSays(key)}>{a.last ? 'Change the answer' : 'Write the answer'}</Button>; }} />
                <Button quiet className={`${small} mt-3`} disabled={busy} onClick={() => router.post(path, { vendor: null }, lock(setBusy))}>Not the first any more</Button></>
                : p.vendors.length ? <form className="grid gap-3" onSubmit={(e) => { e.preventDefault(); if (pick) router.post(path, { vendor: pick }, lock(setBusy)); }}><Field label="Vendor" htmlFor="v-pick"><select id="v-pick" value={pick} onChange={(e) => setPick(e.target.value)}><option value="">Choose</option>{p.vendors.map((x) => <option key={x.id} value={x.id}>{x.name}{x.stage === 'new' && ' (we are still checking it)'}</option>)}</select></Field><Button type="submit" className="justify-self-start" disabled={!pick || busy}>This one begins</Button></form> : <p>No vendor of this country is with us yet. A company registers by itself, under Sell in the store.</p>}
        </Card>
    );
}

export default function CountryMoney({ page: p, ...frame }: HqFrame & { page: P }) {
    const [adds, setAdds] = useState(false);
    const waits = p.ways.filter((w) => w.state === 'waits').length + p.changes.filter((c) => c.state === 'waits').length;
    const [now, old] = [p.ways.filter((w) => w.state !== 'off'), p.ways.filter((w) => w.state === 'off')];
    const next = p.rates.find((r) => r.from > p.today);
    return (
        <HqShell at="countries" title={`Money in ${p.title}`} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/hq/countries/${p.code}`)}>{p.title}</Button></div>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl break-words">{waits ? (waits === 1 ? 'One thing waits for a second person' : `${waits} things wait for a second person`) : 'Nothing waits for a second person'}</h2><p className="mt-1 max-w-[62ch] text-lg">The money of patients goes straight to the centre. We are connected to none of these services, and we take no part of it.</p></section>
            <Tiles tiles={[
                { area: 'setup', icon: Percent, value: p.rate === null ? 'None' : percent(p.rate), label: 'Tax today', note: next ? `${percent(next.rate)} from ${day(next.from)}` : 'No change is known' }, { area: 'day', icon: Smartphone, value: String(p.ways.filter((w) => w.state === 'used').length), label: 'More ways to pay', note: 'Besides cash, card and bank' },
                { area: 'centres', icon: UserRoundCheck, value: String(waits), label: 'Wait for a second person' }, { area: 'store', icon: Store, value: p.vendor ? `${vendorAll(p.vendor) - vendorLeft(p.vendor)} of ${vendorAll(p.vendor)}` : 'Not yet', label: 'First vendor', note: p.vendor ? 'Points ready' : 'Choose one' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid min-w-0 gap-4"><Tax p={p} />
                    <Card area="day" title="How people pay there" note="We never guess. Somebody who pays like this reads it first">{now.length ? <ul className="grid gap-3">{now.map((w) => <WayRow key={w.id} w={w} p={p} />)}</ul> : <p>None is written yet.</p>}
                        {old.length > 0 && <details className="mt-2"><summary className="flex min-h-11 cursor-pointer items-center font-semibold">{old.length} not used any more</summary><ul className="grid gap-3">{old.map((w) => <WayRow key={w.id} w={w} p={p} />)}</ul></details>}
                        {adds ? <Few path={`/hq/countries/${p.code}/money/ways`} button="Write it down" onDone={() => setAdds(false)} boxes={[{ key: 'title', label: 'Name', unit: 'as people say it', most: 60 }, { key: 'number_name', label: 'What is the number of a shop called?', most: 60 }, { key: 'number_hint', label: 'An example of such a number', most: 60 }, { key: 'code_name', label: 'What is the code of a payment called?', most: 60 }, { key: 'source', label: 'Where does it stand?', unit: 'page or letter of the service', most: 300 }]} /> : <Button quiet icon={Plus} className={`${small} mt-3`} onClick={() => setAdds(true)}>One more way</Button>}</Card></div>
                <Vendor p={p} />
            </div>
        </HqShell>
    );
}
