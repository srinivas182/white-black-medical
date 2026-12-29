import { newKey } from '@bwm/domain/bill';
import { scanSays } from '@bwm/domain/ward-scan';
import { moveWords, signed } from '@bwm/domain/shelf';
import { amountWords, canUse, earlier, findStock, stockLook, tap, type CupboardLine, type CupboardStock, type CupboardTrip } from '@bwm/domain/ward-stock';
import { router, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, Check, Lock, Minus, PackageCheck, Plus, Search, Signature } from 'lucide-react';
import { useState } from 'react';
import { day } from './money';
import { when } from './shelf';
import { ScanCard, ScanField, useScan } from './scan';
import { small, taken, WordsForm, wrong } from './special';
import { Button, Field, Pill } from './ui';

const box = 'grid gap-2.5 rounded-2xl border-2 border-line p-3.5';
export const batchWords = (s: { batch: string; ends: string | null }) => `${s.batch ? `Batch ${s.batch}` : 'No batch'}${s.ends ? `, ends ${day(s.ends)}` : ''}`;
export const LockPill = () => <Pill area="control" icon={Lock}>Locked, two names</Pill>;
export const NotGiving = () => <p className="mt-3 text-mute">This says what was taken out of the cupboard. It is not the record of giving a medicine: that stands {usePage<{ new?: string[] }>().props.new?.includes('medicine-round') ? 'in the medicine round' : 'on the medicine paper of your hospital'}.</p>;

/** Something is on the way. Whoever counts it types the number, we do not fill it in. */
export function TripCard({ t, to, may }: { t: CupboardTrip; /** Cupboard to come back to. */ to?: string; may: 'receive' | 'settle' | null }) {
    const form = useForm({ received: '', words: '' });
    const [end, setEnd] = useState<'' | 'found' | 'lost'>('');
    const less = form.data.received !== '' && Number(form.data.received) < t.amount;
    const missing = t.received ? t.amount - t.received.amount : 0;
    return (
        <li className={`${box} ${t.received ? 'border-bad bg-[#fff5f6]' : ''}`}>
            <h3 className="text-lg break-words">{t.name}<span className="block font-body text-base font-normal text-mute">{batchWords(t)}</span></h3>
            <p className="flex flex-wrap items-center gap-1.5 break-words">{t.from}<ArrowRight size={18} aria-label="to" />{t.to}</p>
            <p className="text-mute">{t.by}, {when(t.at)}</p>
            {t.received && <p><b>{missing} of {t.amount} {t.unit} did not arrive.</b> {t.received.by}: {t.received.words}</p>}
            {may === null && <p>{t.amount} {t.unit}. Waits until {t.back ? 'the shelf' : 'the ward'} receives it.</p>}
            {may === 'receive' && <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.transform((d) => ({ ...d, to }) as never); form.post(`/centre/beds/cupboards/trips/${t.id}/receive`, { preserveScroll: true }); }}>
                <div className="flex flex-wrap items-end gap-3"><div className="w-36"><Field label="Counted" unit={t.unit} htmlFor={`r-${t.id}`} error={form.errors.received}><input id={`r-${t.id}`} inputMode="numeric" autoComplete="off" maxLength={6} value={form.data.received} onChange={(e) => { form.setData('received', e.target.value.replace(/\D/g, '')); form.clearErrors(); }} /></Field></div>
                    <Button type="submit" icon={PackageCheck} disabled={form.processing || form.data.received === ''} aria-label={`Receive ${t.name}`}>Receive</Button></div>
                {less && <Field label={`${t.amount} were sent. What do you see?`} htmlFor={`w-${t.id}`} error={form.errors.words}><input id={`w-${t.id}`} maxLength={200} autoComplete="off" value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>}
            </form>}
            {may === 'settle' && (end ? <WordsForm path={`/centre/beds/cupboards/trips/${t.id}/${end}`} name="words" label={end === 'found' ? 'Where was it?' : 'What have you done to find it?'} button={end === 'found' ? 'Put it back on the shelf' : 'Write it off'} onDone={() => setEnd('')} />
                : <div className="flex flex-wrap gap-2.5"><Button className={small} aria-label={`Found: ${t.name}`} onClick={() => setEnd('found')}>We found it</Button><Button quiet className={small} aria-label={`Lost: ${t.name}`} onClick={() => setEnd('lost')}>It is lost</Button></div>)}
        </li>
    );
}

/** A line of a locked cupboard that waits for somebody else. */
export function SecondCard({ m, to }: { m: CupboardLine; to?: string }) {
    return (
        <li className={box}>
            <p className="text-lg break-words"><b>{m.name}</b>, {signed(m.amount)} {amountWords(m.amount, m.unit).replace(/^\S+ /, '')}</p>
            <p className="break-words">{moveWords[m.kind]}{m.patient && `, ${m.patient}`}{m.words && `. ${m.words}`}<span className="block text-mute">{m.where}. {m.batch && `Batch ${m.batch}. `}{m.by}, {when(m.at)}</span></p>
            <Button quiet icon={Signature} className={`${small} justify-self-start max-sm:w-full`} aria-label={`I have seen it too: ${m.name}, ${signed(m.amount)}, ${when(m.at)}`} onClick={() => router.post(`/centre/beds/cupboards/lines/${m.id}/second`, { to }, { preserveScroll: true })}>I have seen it too</Button>
        </li>
    );
}

/** Tap what you hold in your hand. One tap is one piece. */
export function TakeForm({ stay, cupboard, locked, stock, name, to, onDone }: { stay: string; cupboard: string; locked: boolean; stock: CupboardStock[]; name: string; to?: 'cupboard'; onDone: () => void }) {
    const [picked, setPicked] = useState<Record<string, number>>({});
    const [find, setFind] = useState('');
    const form = useForm({ key: newKey() });
    const errors = form.errors as Record<string, string | undefined>;
    const frame = usePage<{ can?: { wardScan?: boolean }; new?: string[] }>().props;
    const scans = !!frame.can?.wardScan && !!frame.new?.includes('ward-scans');
    // A stop puts nothing into the list. What is scanned and lies here counts one more.
    const { last, error, busy, send: scan } = useScan({ stay, cupboard }, (s) => { const of = stock.find((x) => x.id === s.stock); if (of && scanSays(s.result).look !== 'stop') setPicked((p) => tap(p, of, 1)); });
    const lies = last?.thing && scanSays(last.result).look !== 'stop' && !last.stock;
    const good = stock.filter(canUse);
    const rows = findStock(good, find);
    const things = Object.keys(picked).length;
    const send = () => { form.transform((d) => ({ ...d, cupboard, to, lines: Object.entries(picked).map(([id, amount]) => ({ stock: id, amount })) }) as never); form.post(`/centre/stays/${stay}/items`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) { setPicked({}); onDone(); } } }); };
    return (
        <div className="grid gap-3">
            {scans && good.length > 0 && <><ScanField id="take-scan" label="Scan what you take" hint="or tap it below" button="Add" error={error} busy={busy} onCode={(c) => void scan(c)} /><div aria-live="polite" className="grid gap-3">{last && <ScanCard s={last} name={name} />}{lies && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>This batch does not stand in the book of this cupboard.</b> Nothing was added. Look at the batch, or count the cupboard.</p>}</div></>}
            {good.length > 8 && <Field label="Find" unit="name or batch" htmlFor="take-find"><span className="relative block"><Search size={20} aria-hidden className="absolute top-1/2 left-3.5 -translate-y-1/2 text-mute" /><input id="take-find" autoComplete="off" className="!pl-11" value={find} onChange={(e) => setFind(e.target.value)} /></span></Field>}
            {rows.length === 0 ? <p>{good.length === 0 ? 'Nothing that you can take lies here.' : 'Nothing found. Try fewer letters.'}</p> : <ul className="grid gap-2 sm:grid-cols-2">{rows.map((s) => { const n = picked[s.id] ?? 0; const first = n > 0 ? earlier(stock, s) : null; return (
                <li key={s.id} className={`grid gap-2 rounded-2xl border-2 p-3 ${n ? 'border-k bg-k-tint' : 'border-line'}`}>
                    <div className="flex items-center gap-2"><p className="min-w-0 flex-1 break-words"><b>{s.name}</b><span className="block text-mute">{batchWords(s)}. {s.count} {s.unit} here</span></p>
                        {n > 0 && <><button type="button" aria-label={`One less: ${s.name}, ${s.batch}`} className="grid size-12 shrink-0 place-items-center rounded-xl border-2 border-k bg-white" onClick={() => setPicked(tap(picked, s, -1))}><Minus size={22} aria-hidden /></button><b aria-live="polite" className="num min-w-8 text-center text-2xl">{n}</b></>}
                        <button type="button" disabled={n >= s.count} aria-label={`One more: ${s.name}, ${s.batch}`} className="grid size-12 shrink-0 place-items-center rounded-xl bg-k text-white disabled:opacity-40" onClick={() => setPicked(tap(picked, s, 1))}><Plus size={22} aria-hidden /></button></div>
                    {s.state === 'soon' && <p><Pill area="day">{stockLook.soon.words}</Pill></p>}{first && <p className="font-semibold">Batch {first.batch} ends earlier. Take that one, if you can.</p>}
                </li>
            ); })}</ul>}
            {wrong(errors.lines ?? errors.cupboard ?? errors.stay)}
            {locked && <p className="rounded-2xl bg-[#fff1cf] p-3.5"><b>Locked cupboard.</b> Somebody else has to look at each line afterwards.</p>}
            <div className="flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={Check} className="min-h-14" disabled={form.processing || things === 0} onClick={send}>{things === 0 ? 'Tap what you take' : `Write down for ${name}`}</Button><Button quiet onClick={onDone}>Back</Button></div>
        </div>
    );
}
