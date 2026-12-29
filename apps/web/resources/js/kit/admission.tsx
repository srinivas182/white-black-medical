import { depositWays, documents, heldAll, permissionStates, shownBand, standsWords, type AdmissionFile, type DepositWay, type PermissionState } from '@bwm/domain/admissions';
import { money } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { BadgeCheck, Printer } from 'lucide-react';
import { useState } from 'react';
import { day } from './money';
import { Chips, small, taken, wrong } from './special';
import { Button, Card, Field, Pill } from './ui';

export const at = (iso: string) => `${day(iso.slice(0, 10))}, ${iso.slice(11)}`;
const newKey = () => crypto.randomUUID();
interface Part { a: AdmissionFile }

/** Look who this is. The birth date is typed as it was said, and the program compares it. */
function Check({ a, again, onDone }: Part & { again: boolean; onDone: () => void }) {
    const form = useForm({ unknown: false, name: false, born: '', document: '', told: 'patient', words: '', why: '', key: newKey() });
    const d = form.data;
    return (
        <form noValidate className="grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, born: x.born || null, document: x.document || null, told: x.unknown ? 'nobody' : x.told })); form.post(`/centre/admissions/${a.id}/band`, { preserveScroll: true, onSuccess: () => form.setData('key', newKey()) }); }}>
            {!d.unknown && <>
                <p><b>Do not say the name yourself.</b> Ask: "What is your name? When were you born?"</p>
                <Chips label="Who tells you?" options={[['patient', 'The patient'], ['other', 'Somebody else']]} value={d.told} onPick={(v) => form.setData('told', v)} error={form.errors.told} />
                {d.told === 'other' && <Field label="Who is it?" unit="name, and how they know the patient" htmlFor="check-words" error={form.errors.words}><input id="check-words" maxLength={200} autoComplete="off" value={d.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>}
                <label className="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl bg-white px-3"><input type="checkbox" className="!size-6 !min-h-0 shrink-0" checked={d.name} onChange={(e) => form.setData('name', e.target.checked)} /><span>The name was said, and it is the one above</span></label>
                <Field label="Birth date, as it was said" htmlFor="check-born" error={form.errors.born}><input id="check-born" type="date" max={a.today} value={d.born} onChange={(e) => { form.setData('born', e.target.value); form.clearErrors('born'); }} /></Field>
                <Chips label="Paper that you saw" options={[['', 'None'], ...Object.entries(documents)] as [string, string][]} value={d.document} onPick={(v) => form.setData('document', v)} />
            </>}
            <label className="flex min-h-12 cursor-pointer items-center gap-3 rounded-xl bg-white px-3"><input type="checkbox" className="!size-6 !min-h-0 shrink-0" checked={d.unknown} onChange={(e) => form.setData('unknown', e.target.checked)} /><span>Nobody knows who this is</span></label>
            {d.unknown && <Field label="How can others recognise this person?" unit="clothes, height, where found" htmlFor="check-looks" error={form.errors.words}><input id="check-looks" maxLength={200} autoComplete="off" value={d.words} onChange={(e) => form.setData('words', e.target.value)} /></Field>}
            {again && <Field label="Why a new band?" unit="for example lost, wet, or now known" htmlFor="check-why" error={form.errors.why}><input id="check-why" maxLength={200} autoComplete="off" value={d.why} onChange={(e) => form.setData('why', e.target.value)} /></Field>}
            <div className="flex flex-wrap gap-2.5">{again && <Button quiet onClick={onDone}>Back</Button>}<Button type="submit" icon={BadgeCheck} className="min-h-14" disabled={form.processing}>It fits, make the band</Button></div>
        </form>
    );
}

export function BandCard({ a }: Part) {
    const [again, setAgain] = useState(false);
    const now = a.bands.find((b) => !b.ended);
    const old = a.bands.filter((b) => b.ended);
    return (
        <Card area="support" title="1. Who is this?" note="No band without looking. Two things have to fit">
            {a.state === 'comes' ? <p>When the person is here, look who it is and make the band.</p> : <>
                {now && <div className="rounded-2xl border-[1.5px] border-line p-4"><Pill area={now.known ? 'money' : 'support'}>{now.known ? 'Known' : 'Not known yet'}</Pill><p className="num mt-1.5 text-2xl font-bold">{shownBand(now.code)}</p>
                    <p>{now.known ? `${now.fits.map((f, i) => (i ? f.toLowerCase() : f)).join(' and ')} fit${now.fits.length === 1 ? 's' : ''}.` : now.words}{now.known && now.told === 'other' && ` Told by: ${now.words}`}</p><p className="text-mute">{now.by}, {at(now.at)}</p>
                    <div className="mt-3 flex flex-wrap gap-2.5"><Button icon={Printer} className={small} onClick={() => router.visit(`/centre/admissions/${a.id}/band`)}>Print the band</Button>{a.can.admit && a.state === 'here' && !again && <Button quiet className={small} onClick={() => setAgain(true)}>A new band</Button>}</div></div>}
                {a.can.admit && a.state === 'here' && (!now || again) && <div className={now ? 'mt-3' : ''}><Check a={a} again={!!now} onDone={() => setAgain(false)} /></div>}
                {!now && !a.can.admit && <p>There is no band yet. Somebody at the admissions desk or on the ward makes it.</p>}
                {old.length > 0 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Old bands</summary><ul className="grid gap-2">{old.map((b) => <li key={b.id} className="border-b border-line pb-2 break-words">{shownBand(b.code)}, until {at(b.ended!)}<span className="block text-mute">{b.why}</span></li>)}</ul></details>}
            </>}
        </Card>
    );
}

export function PermissionCard({ a }: Part) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ state: PermissionState | ''; number: string; until: string; days: string; who: string; words: string; key: string }>({ state: '', number: '', until: '', days: '', who: '', words: '', key: newKey() });
    const d = form.data;
    const s = standsWords(a.stands, !!a.aid);
    const text = (k: 'number' | 'who' | 'words', label: string, unit: string, most: number) => <Field label={label} unit={unit} htmlFor={`say-${k}`} error={form.errors[k]}><input id={`say-${k}`} maxLength={most} autoComplete="off" value={d[k]} onChange={(e) => form.setData(k, e.target.value)} /></Field>;
    return (
        <Card area="day" title="3. What the medical aid says" note={a.aid ? [a.aid.name, a.aid.number].filter(Boolean).join(', ') : 'The file says: no medical aid'}>
            <Pill area={s.area}>{s.words}</Pill>
            {a.permissions.length > 0 && <ul className="mt-3 grid gap-2.5">{a.permissions.map((p) => <li key={p.id} className="border-b border-line pb-2.5 break-words last:border-0"><b>{permissionStates[p.state]}</b>{p.number && <span className="num">, number {p.number}</span>}{(p.days || p.until) && <span className="block">{[p.days && `For ${p.days} ${p.days === 1 ? 'day' : 'days'}`, p.until && `until ${day(p.until)}`].filter(Boolean).join(', ')}</span>}{p.words && <span className="block">{p.words}</span>}<span className="block text-mute">{p.who && `${p.who}. `}{p.by}, {at(p.at)}</span></li>)}</ul>}
            {a.can.permission && a.state !== 'off' && (open ? (
                <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, until: x.until || null, days: x.days || null })); form.post(`/centre/admissions/${a.id}/permission`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setOpen(false); form.reset(); form.setData('key', newKey()); } } }); }}>
                    <Chips label="What did they say?" options={Object.entries(permissionStates) as [PermissionState, string][]} value={d.state} onPick={(v) => { form.setData('state', v); form.clearErrors('state'); }} error={form.errors.state} />
                    <div className="grid gap-4 sm:grid-cols-2">{text('number', 'Their number', 'exactly as they gave it', 40)}{text('who', 'Who said it?', 'the name on the phone, or "letter"', 80)}
                        {(d.state === 'yes' || d.state === 'part') && <><Field label="For how many days?" unit="empty if nobody said" htmlFor="say-days" error={form.errors.days}><input id="say-days" inputMode="numeric" maxLength={3} value={d.days} onChange={(e) => form.setData('days', e.target.value)} /></Field><Field label="Until" unit="empty if nobody said" htmlFor="say-until" error={form.errors.until}><input id="say-until" type="date" value={d.until} onChange={(e) => form.setData('until', e.target.value)} /></Field></>}</div>
                    {text('words', 'Words', 'what is not paid, or why not', 500)}
                    <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(false)}>Back</Button><Button type="submit" disabled={form.processing}>Write it down</Button></div>
                </form>) : <Button quiet className={`${small} mt-3`} onClick={() => setOpen(true)}>Write what they said</Button>)}
            <p className="mt-3 text-mute">A yes is not yet money. And an emergency never waits for it.</p>
        </Card>
    );
}

function Pay({ a, back, onDone }: Part & { back: boolean; onDone: () => void }) {
    const form = useForm<{ way: DepositWay | ''; amount: string; why: string; key: string }>({ way: '', amount: '', why: '', key: newKey() });
    const ways = (Object.entries(depositWays) as [DepositWay, string][]).filter(([k]) => (k !== 'cash' || a.can.cash) && (!back || (a.held[k] ?? 0) > 0));
    return (
        <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/admissions/${a.id}/deposit${back ? '/back' : ''}`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            {!a.can.cash && <p>Cash goes into a drawer, so reception takes it.</p>}
            <Chips label={back ? 'It goes back the way it came' : 'How did it come?'} options={ways.map(([k, t]) => [k, back ? `${t}, up to ${money(a.held[k] ?? 0)}` : t] as [DepositWay, string])} value={form.data.way} onPick={(v) => { form.setData('way', v); form.clearErrors('way'); }} error={form.errors.way} />
            <Field label="How much?" htmlFor="pay-amount" error={form.errors.amount}><input id="pay-amount" inputMode="decimal" maxLength={15} autoComplete="off" value={form.data.amount} onChange={(e) => { form.setData('amount', e.target.value); form.clearErrors('amount'); }} /></Field>
            {back && <Field label="Why does it go back?" htmlFor="pay-why" error={form.errors.why}><input id="pay-why" maxLength={200} autoComplete="off" value={form.data.why} onChange={(e) => form.setData('why', e.target.value)} /></Field>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>{back ? 'It goes back' : 'It has come'}</Button></div>
        </form>
    );
}

export function DepositCard({ a }: Part) {
    const [does, setDoes] = useState<'' | 'ask' | 'in' | 'back' | 'bill'>('');
    const ask = useForm({ cents: '', words: '' });
    const bill = useForm({ bill: '', key: newKey() });
    const asked = a.asks[0];
    const held = heldAll(a.held);
    const close = () => setDoes('');
    return (
        <Card area="money" title="4. Deposit" note="It goes to the drawer or the account of the hospital">
            <dl className="grid grid-cols-2 gap-3 rounded-2xl bg-k-tint p-4"><div><dt>Asked</dt><dd className="num text-xl font-bold">{asked && asked.cents > 0 ? money(asked.cents) : 'Nothing'}</dd></div><div><dt>Here now</dt><dd className="num text-xl font-bold">{money(held)}</dd></div></dl>
            {asked?.words && <p className="mt-2 break-words">{asked.words}</p>}
            {asked && asked.cents > held && a.state !== 'gone' && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5">{money(asked.cents - held)} is still open. <b>That is no reason to send anybody away.</b> Talk about it, and a person decides.</p>}
            {a.state === 'gone' && held > 0 && <p className="mt-3 rounded-2xl bg-[#fff1cf] p-3.5"><b>This person has gone, and {money(held)} is still here.</b> Pay a bill with it, or give it back.</p>}
            {a.money.length > 0 && <ul className="mt-3 grid gap-2.5">{a.money.map((m) => <li key={m.id} className="flex justify-between gap-3 border-b border-line pb-2.5 last:border-0"><span className="min-w-0 break-words">{m.bill ? (m.cents < 0 ? 'Went to a bill' : 'Came back from a bill') : m.cents < 0 ? 'Went back' : 'Came'}, {m.way.toLowerCase()}{m.note && <span className="block">{m.note}</span>}<span className="block text-mute">D{m.number}, {m.by}, {at(m.at)}</span></span><b className="num whitespace-nowrap">{money(m.cents)}</b></li>)}</ul>}
            {a.proposal && !asked && a.state !== 'gone' && a.state !== 'off' && does === '' && <p className="mt-3">{a.proposal.cents === null ? `Your rule: ${a.proposal.percent}% of what the patient pays at most. There is no estimate yet.` : <>Your rule proposes <b className="num">{money(a.proposal.cents)}</b>{a.proposal.percent && `, ${a.proposal.percent}% of what the patient pays at most`}.</>}</p>}
            {does === '' && a.can.deposit && <div className="mt-3 flex flex-wrap gap-2.5">{a.state !== 'gone' && a.state !== 'off' && <><Button quiet={!asked || asked.cents <= held} className={small} onClick={() => setDoes('in')}>A deposit has come</Button><Button quiet className={small} onClick={() => { if (!asked && a.proposal?.cents) ask.setData('cents', String(a.proposal.cents / 100)); setDoes('ask'); }}>{asked ? 'Ask for another amount' : 'Ask for a deposit'}</Button></>}{held > 0 && <Button quiet className={small} onClick={() => setDoes('back')}>Give it back</Button>}{a.bills.length > 0 && <Button className={small} onClick={() => setDoes('bill')}>Pay a bill with it</Button>}</div>}
            {does === 'ask' && <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); ask.post(`/centre/admissions/${a.id}/ask`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { close(); ask.reset(); } } }); }}><Field label="How much do you ask?" unit="0 for none" htmlFor="ask-cents" error={ask.errors.cents}><input id="ask-cents" inputMode="decimal" maxLength={15} autoComplete="off" value={ask.data.cents} onChange={(e) => { ask.setData('cents', e.target.value); ask.clearErrors(); }} /></Field><Field label="What is it for?" unit="the patient reads it" htmlFor="ask-words" error={ask.errors.words}><input id="ask-words" maxLength={200} autoComplete="off" value={ask.data.words} onChange={(e) => ask.setData('words', e.target.value)} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={close}>Back</Button><Button type="submit" disabled={ask.processing}>Ask for it</Button></div></form>}
            {(does === 'in' || does === 'back') && <Pay key={does} a={a} back={does === 'back'} onDone={close} />}
            {does === 'bill' && <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); bill.post(`/centre/admissions/${a.id}/deposit/bill`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { close(); bill.setData({ bill: '', key: newKey() }); } } }); }}><Chips label="Which bill?" options={a.bills.map((b) => [b.id, `Bill ${b.number}, ${money(b.open)} open`] as [string, string])} value={bill.data.bill} onPick={(v) => { bill.setData('bill', v); bill.clearErrors(); }} error={bill.errors.bill} /><div className="flex flex-wrap gap-2.5"><Button quiet onClick={close}>Back</Button><Button type="submit" disabled={bill.processing}>Pay this bill</Button></div></form>}
        </Card>
    );
}

const Witness = ({ a, value, onPick, error, patient }: Part & { value: string; onPick: (v: string) => void; error?: string; patient: boolean }) => (
    <Field label="Who saw it with you?" htmlFor="witness" error={error}><select id="witness" value={value} onChange={(e) => onPick(e.target.value)}><option value="">Choose</option>{patient && <option value="patient">The patient</option>}{a.team.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></Field>
);

export function ThingsCard({ a }: Part) {
    const [does, setDoes] = useState<'' | 'in' | 'back' | 'move'>('');
    const keep = useForm({ text: '', kept: '', witness: '' });
    const back = useForm<{ things: string[]; who: 'patient' | 'other'; other: string; witness: string }>({ things: [], who: 'patient', other: '', witness: '' });
    const move = useForm({ thing: '', kept: '' });
    const here = a.things.filter((t) => !t.back);
    const gone = a.things.filter((t) => t.back);
    const err = (e: Record<string, string>, k: string) => e[k] ?? Object.entries(e).find(([x]) => x.startsWith(`${k}.`))?.[1];
    return (
        <Card area="store" title="2. Things that we keep" note="Always two people. Never what it is worth">
            {here.length === 0 ? <p>We keep nothing now. The best place for jewellery and money is at home.</p> : <ul className="grid gap-2.5">{here.map((t) => <li key={t.id} className="rounded-2xl border-[1.5px] border-line p-3.5 break-words"><b>{t.what}</b><span className="block">Lies in: {t.kept}</span><span className="block text-mute">{t.by} and {t.witness}, {at(t.at)}</span></li>)}</ul>}
            {gone.length > 0 && <details className="mt-3"><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">What went back</summary><ul className="grid gap-2">{gone.map((t) => <li key={t.id} className="border-b border-line pb-2 break-words">{t.what}<span className="block text-mute">To: {t.back!.to}. {t.back!.by}{t.back!.witness && ` and ${t.back!.witness}`}, {at(t.back!.at)}</span></li>)}</ul></details>}
            {a.can.admit && does === '' && <div className="mt-3 flex flex-wrap gap-2.5">{a.state === 'here' && <Button quiet className={small} onClick={() => setDoes('in')}>Keep something</Button>}{here.length > 0 && <><Button quiet={a.state !== 'gone'} className={small} onClick={() => setDoes('back')}>Give things back</Button><Button quiet className={small} onClick={() => setDoes('move')}>It lies somewhere else</Button></>}</div>}
            {does === 'in' && <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); keep.transform((x) => ({ things: x.text.split('\n').map((l) => l.trim()).filter(Boolean), kept: x.kept, witness: x.witness }) as never); keep.post(`/centre/admissions/${a.id}/things`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setDoes(''); keep.reset(); } } }); }}>
                <Field label="What is it?" unit="one thing on each line, how it looks" htmlFor="keep-text" error={err(keep.errors, 'things')}><textarea id="keep-text" rows={4} placeholder={'Ring, yellow metal\nPhone, black, crack in the corner'} value={keep.data.text} onChange={(e) => { keep.setData('text', e.target.value); keep.clearErrors(); }} /></Field>
                <Field label="Where do you put it?" htmlFor="keep-kept" error={keep.errors.kept}><input id="keep-kept" maxLength={100} autoComplete="off" value={keep.data.kept} onChange={(e) => keep.setData('kept', e.target.value)} /></Field>
                <Witness a={a} patient value={keep.data.witness} onPick={(v) => { keep.setData('witness', v); keep.clearErrors('witness'); }} error={keep.errors.witness} />
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setDoes('')}>Back</Button><Button type="submit" disabled={keep.processing}>We keep it</Button></div></form>}
            {does === 'back' && <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); back.transform((x) => ({ things: x.things, other: x.who === 'other' ? x.other : null, witness: x.witness }) as never); back.post(`/centre/admissions/${a.id}/things/back`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setDoes(''); back.reset(); } } }); }}>
                <fieldset><legend className="mb-1.5 font-semibold">What goes back?</legend>{here.map((t) => <label key={t.id} className="flex min-h-12 cursor-pointer items-center gap-3 px-2"><input type="checkbox" className="!size-6 !min-h-0 shrink-0" checked={back.data.things.includes(t.id)} onChange={() => { back.setData('things', back.data.things.includes(t.id) ? back.data.things.filter((x) => x !== t.id) : [...back.data.things, t.id]); back.clearErrors(); }} /><span className="break-words">{t.what}</span></label>)}{wrong(err(back.errors, 'things'))}</fieldset>
                <Chips label="Who gets it?" options={[['patient', 'The patient'], ['other', 'Somebody else']]} value={back.data.who} onPick={(v) => back.setData((x) => ({ ...x, who: v, witness: v === 'other' && x.witness === 'patient' ? '' : x.witness }))} />
                {back.data.who === 'other' && <Field label="Name, and how you know" unit="for example: sister, passport seen" htmlFor="back-other" error={back.errors.other}><input id="back-other" maxLength={100} autoComplete="off" value={back.data.other} onChange={(e) => back.setData('other', e.target.value)} /></Field>}
                <Witness a={a} patient={back.data.who === 'patient'} value={back.data.witness} onPick={(v) => { back.setData('witness', v); back.clearErrors('witness'); }} error={back.errors.witness} />
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setDoes('')}>Back</Button><Button type="submit" disabled={back.processing}>It went back</Button></div></form>}
            {does === 'move' && <form noValidate className="mt-3 grid gap-4 rounded-2xl bg-k-tint p-4" onSubmit={(e) => { e.preventDefault(); move.post(`/centre/admissions/${a.id}/things/place`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setDoes(''); move.reset(); } } }); }}><Chips label="Which one?" options={here.map((t) => [t.id, t.what] as [string, string])} value={move.data.thing} onPick={(v) => move.setData('thing', v)} error={move.errors.thing} /><Field label="Where does it lie now?" htmlFor="move-kept" error={move.errors.kept}><input id="move-kept" maxLength={100} autoComplete="off" value={move.data.kept} onChange={(e) => move.setData('kept', e.target.value)} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setDoes('')}>Back</Button><Button type="submit" disabled={move.processing}>Write it down</Button></div></form>}
        </Card>
    );
}
