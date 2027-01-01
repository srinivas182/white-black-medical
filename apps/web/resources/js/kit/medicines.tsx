import { newKey } from '@bwm/domain/bill';
import { forms, scheduleKeys, schedules, type FormKey, type Prescriber, type Schedule, type ScriptWarning } from '@bwm/domain/script';
import { asksDoctor, checkWords, endWords, homeSources, hourWords, medicineWays, mostMedicineLines, orderWords, talkWords, type HomeSource, type HourKind, type MedicineSheet, type MedicineWay, type StayMedicine, type TalkKind } from '@bwm/domain/stay-medicines';
import { router, useForm } from '@inertiajs/react';
import { Check, CircleHelp, Eye, Info, OctagonX, Pencil, Plus, Printer, RefreshCw, ShieldAlert, Signature, Trash2, TriangleAlert, UserCheck, X } from 'lucide-react';
import { useRef, useState } from 'react';
import { ask } from './ask';
import { at, Tick } from './calls';
import { day } from './money';
import { Registration } from './PrescribeForm';
import { Chips, small, taken, WordsForm, wrong } from './special';
import { Button, Card, Choice, Field, Notice, Pill, type Message } from './ui';

interface Typed { name: string; strength: string; form: FormKey | ''; amount: string; spelled: string; way: MedicineWay | ''; schedule: Schedule | ''; kind: HourKind | ''; at: string[]; why: string; most: string; gap: string; from: string; until: string; words: string }
const empty = (today: string): Typed => ({ name: '', strength: '', form: '', amount: '', spelled: '', way: '', schedule: '', kind: '', at: [''], why: '', most: '', gap: '', from: today, until: '', words: '' });
const typedOf = (m: StayMedicine, today: string): Typed => ({ name: m.name, strength: m.strength, form: m.form, amount: m.amount, spelled: m.spelled, way: m.way, schedule: m.schedule, kind: m.hours.kind, at: m.hours.at.length ? m.hours.at : [''], why: m.hours.why, most: m.hours.most === null ? '' : String(m.hours.most), gap: m.hours.gap === null ? '' : String(m.hours.gap), from: m.from > today ? m.from : today, until: m.until ?? '', words: m.words });
const sent = (l: Typed) => ({ ...l, at: l.at.filter(Boolean), most: l.most || null, gap: l.gap || null, until: l.until || null });

function Line({ l, n, only, today, errors, change, remove }: { l: Typed; n: number; only: boolean; today: string; errors: Record<string, string>; change: (more: Partial<Typed>) => void; remove: () => void }) {
    const id = (k: string) => `med-${n}-${k}`;
    const err = (k: string) => errors[`lines.${n}.${k}`];
    const text = (k: 'name' | 'strength' | 'amount' | 'spelled' | 'why' | 'words', label: string, unit: string, most: number) => <Field label={label} unit={unit || undefined} htmlFor={id(k)} error={err(k)}><input id={id(k)} autoComplete="off" maxLength={most} value={l[k]} onChange={(e) => change({ [k]: e.target.value })} /></Field>;
    return (
        <fieldset className="min-w-0 rounded-3xl border-[1.5px] border-line p-4">
            <legend className="sr-only">Medicine {n + 1}</legend>
            <div className="mb-3 flex items-center justify-between gap-3"><p className="font-head text-lg font-bold break-words">{l.name.trim() || `Medicine ${n + 1}`}</p>{!only && <button type="button" aria-label={`Take out medicine ${n + 1}`} onClick={remove} className="grid size-11 shrink-0 place-items-center rounded-xl hover:bg-k-tint"><Trash2 size={20} aria-hidden /></button>}</div>
            <div className="grid gap-4 sm:grid-cols-2">
                {text('name', 'Name of the medicine', '', 80)}{text('strength', 'Strength', 'for example 500 mg', 40)}
                <Field label="What is it?" htmlFor={id('form')} error={err('form')}><select id={id('form')} value={l.form} onChange={(e) => change({ form: e.target.value as FormKey })}><option value="" disabled>Choose</option>{(Object.keys(forms) as FormKey[]).map((k) => <option key={k} value={k}>{forms[k].title}</option>)}</select></Field>
                <Field label="Schedule on the box" htmlFor={id('schedule')} error={err('schedule')}><select id={id('schedule')} value={l.schedule} onChange={(e) => change({ schedule: e.target.value as Schedule })}><option value="" disabled>Choose</option>{scheduleKeys.map((k) => <option key={k} value={k}>{schedules[k].title}</option>)}</select></Field>
                {text('amount', 'How much each time', 'for example 1 tablet', 60)}
                <Field label="How is it given?" htmlFor={id('way')} error={err('way')}><select id={id('way')} value={l.way} onChange={(e) => change({ way: e.target.value as MedicineWay })}><option value="" disabled>Choose</option>{(Object.keys(medicineWays) as MedicineWay[]).map((k) => <option key={k} value={k}>{medicineWays[k]}</option>)}</select></Field>
                {l.schedule === '6' && text('spelled', 'The amount in words too', 'the law wants it for Schedule 6', 80)}
            </div>
            <div className="mt-4 grid gap-4">
                <Chips label="When?" about={`Medicine ${n + 1}`} options={[['times', 'Each day, at these times'], ['once', 'Only once'], ['need', 'Only when needed']] as [HourKind, string][]} value={l.kind} onPick={(kind) => change({ kind, at: kind === 'once' ? l.at.slice(0, 1) : l.at })} error={err('kind')} />
                {(l.kind === 'times' || l.kind === 'once') && <div><p className="mb-1.5 font-semibold">{l.kind === 'once' ? 'At what time?' : 'At which times?'}</p><div className="flex flex-wrap items-center gap-2">{l.at.map((h, i) => <span key={i} className="flex items-center gap-1"><input type="time" aria-label={`Medicine ${n + 1}, time ${i + 1}`} className="num !w-36" value={h} onChange={(e) => change({ at: l.at.map((x, k) => (k === i ? e.target.value : x)) })} />{l.at.length > 1 && <button type="button" aria-label={`Medicine ${n + 1}: take away time ${i + 1}`} className="grid size-11 place-items-center rounded-xl hover:bg-k-tint" onClick={() => change({ at: l.at.filter((_, k) => k !== i) })}><X size={18} aria-hidden /></button>}</span>)}{l.kind === 'times' && l.at.length < 8 && <Button quiet icon={Plus} className={small} aria-label={`Medicine ${n + 1}: one more time`} onClick={() => change({ at: [...l.at, ''] })}>One more time</Button>}</div>{wrong(err('at') ?? Object.entries(errors).find(([k]) => k.startsWith(`lines.${n}.at.`))?.[1])}</div>}
                {l.kind === 'need' && <div className="grid gap-4 sm:grid-cols-3">{text('why', 'When is it needed?', 'for example: for pain', 120)}<Field label="At most how often in 24 hours?" htmlFor={id('most')} error={err('most')}><input id={id('most')} inputMode="numeric" maxLength={2} autoComplete="off" value={l.most} onChange={(e) => change({ most: e.target.value.replace(/\D/g, '') })} /></Field><Field label="Hours between" unit="can stay empty" htmlFor={id('gap')} error={err('gap')}><input id={id('gap')} inputMode="numeric" maxLength={2} autoComplete="off" value={l.gap} onChange={(e) => change({ gap: e.target.value.replace(/\D/g, '') })} /></Field></div>}
                <div className="grid gap-4 sm:grid-cols-3"><Field label={l.kind === 'once' ? 'On which day?' : 'First day'} htmlFor={id('from')} error={err('from')}><input id={id('from')} type="date" min={today} value={l.from} onChange={(e) => change({ from: e.target.value })} /></Field>{l.kind !== 'once' && <Field label="Last day" unit="empty: until somebody stops it" htmlFor={id('until')} error={err('until')}><input id={id('until')} type="date" min={l.from} value={l.until} onChange={(e) => change({ until: e.target.value })} /></Field>}{text('words', 'For the ward', 'can stay empty', 200)}</div>
            </div>
            {l.amount && l.way && l.kind && (l.kind !== 'need' ? l.at[0] : l.most) && <p className="mt-4 rounded-2xl bg-k-tint p-3 text-lg break-words"><b>{[l.name, l.strength].filter(Boolean).join(' ')}:</b> {orderWords({ amount: l.amount, way: l.way, hours: { kind: l.kind, at: l.at.filter(Boolean).sort(), why: l.why, most: Number(l.most) || null, gap: Number(l.gap) || null } })}</p>}
        </fieldset>
    );
}

/** A doctor writes and signs. The form stays full when there is a warning. */
export function OrderForm({ s, old, onDone, onBack }: { s: MedicineSheet; /** This one is changed. */ old?: StayMedicine; onDone: () => void; onBack: () => void }) {
    const sign = s.sign!;
    const [me, setMe] = useState<Omit<Prescriber, 'name'> | null>(sign.me);
    const [numbers, setNumbers] = useState(sign.me === null);
    const [lines, setLines] = useState<Typed[]>([old ? typedOf(old, s.today) : empty(s.today)]);
    const [f, setF] = useState({ allergies: s.allergies.map((a) => a.words).join('; '), pin: '', sure: false });
    const [way, setWay] = useState<'service' | 'paper'>(sign.signer && sign.me?.credential ? 'service' : 'paper');
    const [warnings, setWarnings] = useState<ScriptWarning[]>([]);
    const [reasons, setReasons] = useState<Record<string, string>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(false);
    const [key] = useState(newKey);
    const top = useRef<HTMLDivElement>(null);
    const talk = old && asksDoctor(old.state) ? old.talks[0] : undefined;
    // Another text needs another look.
    const put = (n: number, more: Partial<Typed>) => { setLines(lines.map((l, k) => (k === n ? { ...l, ...more } : l))); setErrors({}); setWarnings([]); setF((x) => ({ ...x, sure: false })); };
    const open = warnings.filter((w) => w.stops && (reasons[w.id] ?? '').trim().length < 3);
    const send = async () => {
        setBusy(true); setMessage(null);
        const got = await ask<{ signed: string | null; warnings: ScriptWarning[]; message: Message }>('POST', `/centre/stays/${s.id}/medicines`, { lines: lines.map(sent), replaces: old?.id ?? null, allergies: f.allergies, way, pin: f.pin || null, reasons, sure: f.sure, key });
        setBusy(false); setF((o) => ({ ...o, pin: '' }));
        if (got.ok && got.data.signed) { onDone(); return; }
        if (got.ok) setWarnings(got.data.warnings); else setErrors(got.errors);
        setMessage(got.ok ? got.data.message : got.message);
        top.current?.scrollIntoView();
    };
    if (numbers) return <Registration old={me ? { name: '', ...me } : null} onDone={(p, said) => { setMe(p); setNumbers(false); setMessage(said); if (sign.signer && p.credential) setWay('service'); }} onBack={me ? () => setNumbers(false) : onBack} />;
    return (
        <div ref={top} className="grid min-w-0 scroll-mt-24 gap-4" data-area="money">
            <Notice message={message} />
            {!sign.address && <p className="rounded-3xl bg-[#fff1cf] p-4"><b>The address of the hospital is missing.</b> The law wants it on a prescription. The owner fills it in under Settings.</p>}
            <Card title={old ? `Change ${old.name}` : 'Write medicines'} note={old ? 'The line before it stops, and stays readable' : 'Type them yourself. The program proposes no medicine and counts no dose'}>
                {talk && <p className="mb-4 rounded-2xl bg-[#ede9fe] p-3.5 break-words"><b>{talkWords[talk.kind]}, {talk.by}:</b> {talk.words}{talk.source && <span className="block">From: {talk.source}</span>}<span className="block">Nothing of it is filled in. You decide, and you type it.</span></p>}
                <div className="grid gap-4">{lines.map((l, n) => <Line key={n} l={l} n={n} only={lines.length === 1} today={s.today} errors={errors} change={(more) => put(n, more)} remove={() => { setLines(lines.filter((_, k) => k !== n)); setErrors({}); setWarnings([]); }} />)}</div>
                {errors.lines && wrong(errors.lines)}
                {!old && lines.length < mostMedicineLines && <Button quiet icon={Plus} className="mt-4 max-sm:w-full" onClick={() => { setLines([...lines, empty(s.today)]); setF({ ...f, sure: false }); }}>Another medicine</Button>}
            </Card>
            <Card area="store" title="Allergies" note="Filled in from what somebody wrote before. Ask again"><Field label="What did you hear?" htmlFor="med-allergies" error={errors.allergies}><textarea id="med-allergies" rows={2} maxLength={500} value={f.allergies} onChange={(e) => { setF({ ...f, allergies: e.target.value }); setErrors({}); setWarnings([]); }} /></Field>{!f.allergies.trim() && <Button quiet className="mt-3 max-sm:w-full" onClick={() => setF({ ...f, allergies: 'Asked, none known' })}>I asked: none known</Button>}</Card>
            <section aria-live="polite" aria-label="Warnings" className="grid gap-3 empty:hidden">{warnings.map((w) => (
                <div key={w.id} className={`rounded-3xl p-4 ${w.stops ? 'bg-[#fde7ea]' : 'bg-[#fff1cf]'}`}>
                    <p className="flex items-start gap-3 text-lg">{w.kind === 'allergy' ? <ShieldAlert size={28} aria-hidden className="shrink-0 text-bad" /> : <TriangleAlert size={28} aria-hidden className="shrink-0" />}<span className="min-w-0"><b className="break-words">{w.words}</b><span className="block text-base break-words">{[w.more, w.from].filter(Boolean).join('. ')}</span></span></p>
                    {w.stops && <div className="mt-3"><Field label="Why is it right for this patient?" unit="the pharmacist reads it" htmlFor={`why-${w.id}`}><input id={`why-${w.id}`} maxLength={200} autoComplete="off" value={reasons[w.id] ?? ''} onChange={(e) => setReasons({ ...reasons, [w.id]: e.target.value })} /></Field></div>}
                </div>))}</section>
            <Card area="centres" title="Read it once more, then sign">
                <p className="mb-3 rounded-2xl bg-k-tint p-3.5 text-lg"><b className="break-words">{s.patient.name}</b>, born {day(s.patient.birthDate)}, file {s.patient.number}{s.place && <span className="block">{s.place}</span>}</p>
                <Tick on={f.sure} onFlip={() => { setF({ ...f, sure: !f.sure }); setErrors({}); }}>This is the right person, and I have read each line once more</Tick>{wrong(errors.sure)}
                <div className="mt-4 grid gap-2.5 sm:grid-cols-2" role="group" aria-label="How do you sign?">{sign.signer && <Choice on={way === 'service'} onPick={() => setWay('service')} icon={Signature} area="centres" title="Electronically" note={sign.signer.practice ? 'Practice only. It counts for nobody' : 'With your PIN'} />}<Choice on={way === 'paper'} onPick={() => setWay('paper')} icon={Printer} area="money" title="Print and sign by hand" note="Counts only with your pen on it" /></div>
                {!sign.signer && <p className="mt-3 flex items-start gap-3 text-mute"><Info aria-hidden className="mt-0.5 shrink-0" />To sign in with your phone is not enough for the law. An owner can connect an accredited signature service under Integrations.</p>}
                {way === 'service' && (me?.credential ? <div className="mt-4 sm:max-w-xs"><Field label="Your PIN at the signature service" htmlFor="med-pin" error={errors.pin}><input id="med-pin" type="password" autoComplete="off" maxLength={40} value={f.pin} onChange={(e) => { setF({ ...f, pin: e.target.value }); setErrors({}); }} /></Field><p className="mt-1 text-mute">We pass it on and never keep it.</p></div> : <p className="mt-3">Your account at the signature service is missing. Add it with “My numbers”.</p>)}
                <p className="mt-4 flex flex-wrap items-center gap-2"><Pill area="centres" icon={UserCheck}>{me?.qualification}, {me?.registration}</Pill><Button quiet icon={Pencil} className={small} onClick={() => setNumbers(true)}>My numbers</Button></p>
                {open.length > 0 && <p className="mt-3 font-semibold">{open.length === 1 ? 'One warning needs' : `${open.length} warnings need`} your reason first.</p>}
                <div className="mt-4 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button quiet className="min-h-14" onClick={onBack}>Back</Button><Button icon={way === 'service' ? Signature : Printer} className="min-h-14" disabled={busy || open.length > 0} onClick={() => void send()}>{busy ? 'One moment' : way === 'service' ? 'Sign' : 'Write it down for the paper'}</Button></div>
            </Card>
        </div>
    );
}

const asks: [TalkKind, string][] = [['ask', 'Ask the doctor'], ['dose', 'Propose another dose'], ['stop', 'Ask to stop it']];
function Say({ path, onDone }: { path: string; onDone: () => void }) {
    const form = useForm<{ key: string; kind: TalkKind; words: string; source: string }>({ key: newKey(), kind: 'ask', words: '', source: '' });
    const d = form.data;
    return (
        <form noValidate className="grid gap-3.5 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post(path, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <Chips label="What do you want?" options={asks} value={d.kind} onPick={(kind) => { form.setData('kind', kind); form.clearErrors(); }} />
            <Field label={d.kind === 'dose' ? 'Which dose, and why?' : 'For the doctor'} htmlFor="say-words" error={form.errors.words}><textarea id="say-words" rows={2} maxLength={400} value={d.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            {d.kind === 'dose' && <Field label="Where does it come from?" unit="book and page, or the rule of your hospital" htmlFor="say-source" error={form.errors.source}><input id="say-source" maxLength={200} autoComplete="off" value={d.source} onChange={(e) => { form.setData('source', e.target.value); form.clearErrors('source'); }} /></Field>}
            <p className="text-mute">Nothing changes until a doctor has signed. If it is urgent, call.</p>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Send it to the doctor</Button></div>
        </form>
    );
}

/** One medicine: what was signed, who looked at it, and what is still asked. */
export function MedicineCard({ m, s, onChange }: { m: StayMedicine; s: MedicineSheet; onChange?: () => void }) {
    const [does, setDoes] = useState<'' | 'say' | 'stop' | 'said' | 'no'>('');
    const [busy, setBusy] = useState(false);
    const base = `/centre/stays/${s.id}/medicines`;
    const talk = asksDoctor(m.state) ? m.talks[0] : undefined;
    const older = m.talks.slice(talk ? 1 : 0);
    const c = checkWords[m.state];
    const alive = s.open && m.end === null;
    const back = () => setDoes('');
    const post = (path: string, more = {}) => { setBusy(true); router.post(path, { key: newKey(), ...more }, { preserveScroll: true, onFinish: () => setBusy(false) }); };
    return (
        <li className={`grid content-start gap-3 rounded-2xl border-2 p-3.5 ${m.same.length && alive ? 'border-bad' : 'border-line'} ${m.end ? 'bg-[#f4f6fb]' : ''}`}>
            <div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{m.name} {m.strength}</h3>{alive && <Pill area={c.area} icon={m.state === 'fine' ? Check : undefined}>{c.words}</Pill>}</div>
            <p className="text-lg break-words"><b>{m.amount}</b>{m.spelled && ` (${m.spelled})`}, {medicineWays[m.way].toLowerCase()}. {hourWords(m.hours)}</p>
            <p className="text-mute break-words">{forms[m.form].title}, {schedules[m.schedule].title}. From {day(m.from)}{m.until && m.until !== m.from ? ` to ${day(m.until)}` : m.hours.kind === 'once' ? '' : ', no last day'}. {m.words}</p>
            {m.same.length > 0 && alive && <p className="flex items-start gap-2 rounded-2xl bg-[#fde7ea] p-3 font-semibold"><ShieldAlert size={22} aria-hidden className="mt-0.5 shrink-0 text-bad" />This word stands in the allergies too: {m.same.join(', ')}</p>}
            {!m.signed.fits && <p role="alert" className="rounded-2xl bg-[#fde7ea] p-3 font-semibold text-bad">The signature does not fit this text. Do not use it. Call the doctor and the owner.</p>}
            <p className="text-mute">{m.by}, {at(m.at)}. {m.signed.way === 'paper' ? 'Counts with the signature on paper: look at the paper' : m.signed.way === 'practice' ? 'Signed for practice only' : 'Signed electronically'}{m.before && '. Changed from an older line'}</p>
            {m.end && <p className="rounded-2xl bg-white p-3 break-words"><b>Ended:</b> {m.end.words}. {m.end.by}, {at(m.end.at)}</p>}
            {talk && <div className="grid gap-3 rounded-2xl bg-[#ede9fe] p-3.5"><p className="break-words"><b>{talkWords[talk.kind]}:</b> {talk.words}{talk.source && <span className="block">From: {talk.source}</span>}<span className="block text-mute">{talk.by}, {at(talk.at)}</span></p>
                {s.can.order && alive && (does === 'said' || does === 'no' ? <WordsForm path={`${base}/talks/${talk.id}/${does}`} name="words" label={does === 'no' ? 'No, because' : 'Your answer'} button="Send the answer" onDone={back} /> : does === '' && <div className="flex flex-wrap gap-2.5">{talk.kind === 'ask' && <Button className={small} aria-label={`Answer about ${m.name}`} onClick={() => setDoes('said')}>Answer</Button>}{talk.kind === 'dose' && <Button icon={RefreshCw} className={small} aria-label={`Write a new dose of ${m.name}`} onClick={onChange}>Write it and sign</Button>}{talk.kind === 'stop' && <Button icon={OctagonX} className={small} aria-label={`Stop ${m.name} now`} onClick={() => setDoes('stop')}>Stop it</Button>}<Button quiet className={small} aria-label={`Say no about ${m.name}`} onClick={() => setDoes('no')}>No, with a reason</Button></div>)}
                {s.can.check && alive && <Button quiet icon={X} className={`${small} justify-self-start`} disabled={busy} aria-label={`Take back what you asked about ${m.name}`} onClick={() => post(`${base}/talks/${talk.id}/back`)}>Take it back</Button>}</div>}
            {does === 'stop' && <WordsForm path={`${base}/${m.id}/stop`} name="words" label="Why does it stop?" button="Stop this medicine" onDone={back} />}
            {does === 'say' && <Say path={`${base}/${m.id}/talks`} onDone={back} />}
            {alive && does === '' && <div className="flex flex-wrap gap-2.5">
                {s.can.check && !talk && m.state !== 'fine' && <Button icon={Eye} className="min-h-12 max-sm:w-full" disabled={busy} aria-label={`${m.name} is fine`} onClick={() => post(`${base}/${m.id}/talks`, { kind: 'fine' })}>Looked at, fine</Button>}
                {s.can.check && !talk && <Button quiet icon={CircleHelp} className={small} aria-label={`Ask about ${m.name}`} onClick={() => setDoes('say')}>Ask or propose</Button>}
                {s.can.order && talk?.kind !== 'dose' && <Button quiet icon={Pencil} className={small} aria-label={`Change ${m.name}`} onClick={onChange}>Change</Button>}
                {s.can.order && talk?.kind !== 'stop' && <Button quiet icon={OctagonX} className={small} aria-label={`Stop ${m.name}`} onClick={() => setDoes('stop')}>Stop</Button>}</div>}
            {older.length > 0 && <details><summary className="flex min-h-11 cursor-pointer items-center font-semibold underline">Who looked at it ({older.length})</summary><ul className="grid gap-2">{older.map((t) => <li key={t.id} className="border-b border-line pb-2 break-words last:border-0"><b>{talkWords[t.kind]}</b>{t.words && `: ${t.words}`}{t.source && ` From: ${t.source}`}<span className="block text-mute">{t.by}, {at(t.at)}</span>{t.end && <span className="block">{endWords[t.end.as]}{t.end.words && `: ${t.end.words}`}<span className="text-mute">, {t.end.by}, {at(t.end.at)}</span></span>}</li>)}</ul></details>}
        </li>
    );
}

export const sourceChips = Object.entries(homeSources) as [HomeSource, string][];
