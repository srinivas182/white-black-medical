import { land } from '@bwm/domain/place';
import { newKey } from '@bwm/domain/bill';
import { emptyItem, forms, inWords, mostItems, mostRepeats, scheduleKeys, schedules, withSchedule, type FormKey, type Prescriber, type PrescribePage, type Schedule, type ScriptItem, type ScriptWarning } from '@bwm/domain/script';
import { Check, CircleCheck, Info, Pencil, Plus, Printer, RotateCcw, ShieldAlert, Signature, Trash2, TriangleAlert, UserCheck } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { AskStart } from '@bwm/domain/repeat';
import { ask } from './ask';
import { day } from './money';
import { Button, Card, Choice, Field, Notice, Pill, type Message } from './ui';

/** What the law wants to read about the doctor. Asked once. */
export function Registration({ old, onDone, onBack }: { old: Prescriber | null; onDone: (p: Omit<Prescriber, 'name'>, said: Message) => void; onBack?: () => void }) {
    const [f, setF] = useState({ qualification: old?.qualification ?? '', registration: old?.registration ?? '', practice: old?.practice ?? '', credential: old?.credential ?? '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<Message | null>(null);
    const field = (k: keyof typeof f, more = {}) => ({ id: `me-${k}`, value: f[k], autoComplete: 'off', onChange: (e: { target: { value: string } }) => { setF({ ...f, [k]: e.target.value }); setErrors({}); }, ...more });
    const save = async () => { const got = await ask<{ message: Message }>('PUT', '/centre/scripts/me', f); if (got.ok) onDone(f, got.data.message); else { setErrors(got.errors); setMessage(Object.keys(got.errors).length ? null : got.message); } };
    return (
        <Card area="setup" title="Your registration" note="The law wants this on every prescription. You fill it in once.">
            <Notice message={message} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Qualification" htmlFor="me-qualification" error={errors.qualification}><input {...field('qualification', { maxLength: 80, placeholder: 'MBChB' })} /></Field>
                <Field label={`Number at the ${land().offices.council.name}`} htmlFor="me-registration" error={errors.registration}><input {...field('registration', { maxLength: 14, placeholder: 'MP 0123456' })} /></Field>
                <Field label="Practice number" unit="you can leave this empty" htmlFor="me-practice" error={errors.practice}><input {...field('practice', { maxLength: 9, inputMode: 'numeric' })} /></Field>
                <Field label="Account at the signature service" unit="only if you have one" htmlFor="me-credential" error={errors.credential}><input {...field('credential', { maxLength: 200 })} /></Field>
            </div>
            <p className="mt-3 text-mute">Your colleagues, your patients and the pharmacy can read the numbers. We do not check them at the council.</p>
            <div className="mt-4 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={Check} onClick={() => void save()}>Save my numbers</Button>{onBack && <Button quiet onClick={onBack}>Back</Button>}</div>
        </Card>
    );
}

function Item({ i, n, only, errors, change, remove }: { i: ScriptItem; n: number; only: boolean; errors: Record<string, string>; change: (i: ScriptItem) => void; remove: () => void }) {
    const id = (k: string) => `rx-${n}-${k}`;
    const err = (k: string) => errors[`items.${n}.${k}`];
    const most = mostRepeats(i.schedule);
    return (
        <fieldset className="min-w-0 rounded-3xl border-[1.5px] border-line p-4">
            <legend className="sr-only">Medicine {n + 1}</legend>
            <div className="mb-3 flex items-center justify-between gap-3"><p className="font-head text-lg font-bold">{i.name.trim() || `Medicine ${n + 1}`}</p>{!only && <button type="button" aria-label={`Take out medicine ${n + 1}`} onClick={remove} className="grid size-11 shrink-0 place-items-center rounded-xl hover:bg-k-tint"><Trash2 size={20} aria-hidden /></button>}</div>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Name on the box" htmlFor={id('name')} error={err('name')}><input id={id('name')} autoComplete="off" maxLength={80} value={i.name} onChange={(e) => change({ ...i, name: e.target.value })} /></Field>
                <Field label="Strength" htmlFor={id('strength')} error={err('strength')}><input id={id('strength')} autoComplete="off" maxLength={40} placeholder="500 mg" value={i.strength} onChange={(e) => change({ ...i, strength: e.target.value })} /></Field>
                <Field label="What is it?" htmlFor={id('form')} error={err('form')}><select id={id('form')} value={i.form} onChange={(e) => change({ ...i, form: e.target.value as FormKey })}><option value="" disabled>Choose</option>{(Object.keys(forms) as FormKey[]).map((k) => <option key={k} value={k}>{forms[k].title}</option>)}</select></Field>
                <Field label="How many each time" unit={i.form ? forms[i.form].unit : undefined} htmlFor={id('quantity')} error={err('quantity')}><input id={id('quantity')} inputMode="numeric" autoComplete="off" maxLength={4} value={i.quantity} onChange={(e) => change({ ...i, quantity: e.target.value.replace(/\D/g, '') })} /></Field>
                <div className="sm:col-span-2"><Field label="How to take it" htmlFor={id('how')} error={err('how')}><input id={id('how')} autoComplete="off" maxLength={200} placeholder="In words that the patient understands" value={i.how} onChange={(e) => change({ ...i, how: e.target.value })} /></Field></div>
                <Field label="Schedule on the box" htmlFor={id('schedule')} error={err('schedule')}><select id={id('schedule')} value={i.schedule} onChange={(e) => change(withSchedule(i, e.target.value as Schedule))}><option value="" disabled>Choose</option>{scheduleKeys.map((k) => <option key={k} value={k}>{schedules[k].title}</option>)}</select></Field>
                <Field label="Repeats after the first time" htmlFor={id('repeats')} error={err('repeats')}><select id={id('repeats')} value={i.repeats} disabled={most === 0} onChange={(e) => change({ ...i, repeats: e.target.value })}>{Array.from({ length: most + 1 }, (_, k) => <option key={k} value={String(k)}>{k === 0 ? 'None' : k}</option>)}</select></Field>
            </div>
            {Number(i.repeats) > 0 && <div className="mt-4 sm:max-w-xs"><Field label="Days between two times" unit={i.schedule === '5' ? 'the law wants this' : 'then the patient gets a reminder'} htmlFor={id('every')} error={err('every')}><input id={id('every')} inputMode="numeric" autoComplete="off" maxLength={2} placeholder="28" value={i.every} onChange={(e) => change({ ...i, every: e.target.value.replace(/\D/g, '') })} /></Field></div>}
            {i.quantity && i.form && <p className="mt-3 rounded-2xl bg-k-tint p-3"><b>The pharmacy may give:</b> {inWords(i)}.{i.schedule && schedules[i.schedule].note && ` ${schedules[i.schedule].note}.`}</p>}
        </fieldset>
    );
}

/** Writes and signs a prescription. Asks the server without leaving the page, so it works next to a call too. */
export function PrescribeForm({ page, start = null, allergies = '', onDone, onBack }: { page: PrescribePage; /** The patient has asked for these. */ start?: AskStart | null; /** What another place knows. */ allergies?: string; onDone: (id: string, said: Message) => void; onBack?: () => void }) {
    const base = `/centre/patients/${page.patient.id}/scripts`;
    const [me, setMe] = useState(page.prescriber);
    const [numbers, setNumbers] = useState(page.prescriber === null);
    const [items, setItems] = useState<ScriptItem[]>(start?.items.length ? start.items : [emptyItem()]);
    const [f, setF] = useState({ allergies: page.told || allergies, takes: page.takes, address: page.address, pin: '' });
    const [way, setWay] = useState<'service' | 'paper'>(page.signer && page.prescriber?.credential ? 'service' : 'paper');
    const [warnings, setWarnings] = useState<ScriptWarning[]>([]);
    const [looked, setLooked] = useState(false);
    const [reasons, setReasons] = useState<Record<string, string>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(false);
    const [key] = useState(newKey);
    const turn = useRef(0);
    const named = items.filter((i) => i.name.trim().length > 1);
    const question = JSON.stringify([named.map((i) => [i.name, i.strength]), f.allergies, f.takes]);
    const some = named.length > 0;

    // While the doctor types: a warning at the end comes too late.
    useEffect(() => {
        const mine = ++turn.current;
        if (!some) { setWarnings([]); setLooked(false); return; }
        const timer = setTimeout(() => {
            const [medicines, allergic, takes] = JSON.parse(question) as [[string, string][], string, string];
            void ask<{ warnings: ScriptWarning[] }>('POST', `${base}/check`, { items: medicines.map(([name, strength]) => ({ name, strength })), allergies: allergic, takes }).then((got) => { if (turn.current === mine) { setLooked(got.ok); if (got.ok) setWarnings(got.data.warnings); } });
        }, 700);
        return () => clearTimeout(timer);
    }, [question, some, base]);

    const set = (change: Partial<typeof f>) => { setF({ ...f, ...change }); setErrors({}); };
    const put = (n: number, i: ScriptItem) => { setItems(items.map((o, k) => (k === n ? i : o))); setErrors({}); };
    const again = (b: PrescribePage['before'][number]) => { const { day: _, ...i } = b; const free = items.findIndex((o) => !o.name.trim()); setItems(free >= 0 ? items.map((o, k) => (k === free ? i : o)) : [...items, i]); };
    const open = warnings.filter((w) => w.stops && (reasons[w.id] ?? '').trim().length < 3);
    const sign = async () => {
        setBusy(true); setMessage(null);
        const got = await ask<{ signed: string | null; warnings: ScriptWarning[]; message: Message }>('POST', base, { items, ...f, way, reasons, key, ask: start?.id });
        setBusy(false); setF((o) => ({ ...o, pin: '' }));
        if (got.ok && got.data.signed) { onDone(got.data.signed, got.data.message); return; }
        if (got.ok) setWarnings(got.data.warnings); else setErrors(got.errors);
        setMessage(got.ok ? got.data.message : got.message);
    };

    if (page.patient.unchecked) return <Card area="day" title="First check who this is"><p>The desk or you must look at the ID of {page.patient.name}. A prescription needs the right person.</p>{onBack && <Button quiet className="mt-4" onClick={onBack}>Back</Button>}</Card>;
    if (numbers) return <Registration old={me} onDone={(p, said) => { setMe({ name: me?.name ?? '', ...p }); setNumbers(false); setMessage(said); if (page.signer && p.credential) setWay('service'); }} onBack={me ? () => setNumbers(false) : onBack} />;
    return (
        <div className="grid min-w-0 gap-4" data-area="money">
            <Notice message={message} />
            {!page.centre.address && <p className="rounded-3xl bg-[#fff1cf] p-4"><b>The address of the centre is missing.</b> The law wants it on the paper. The owner fills it in under Settings.</p>}
            <Card title="Medicines" note="Type them from the box or your own list. The computer suggests nothing.">
                {page.before.length > 0 && <div className="mb-4"><p className="mb-2 font-semibold">Written before</p><div className="flex flex-wrap gap-2">{page.before.map((b) => <button key={`${b.name}${b.strength}`} type="button" onClick={() => again(b)} className="inline-flex min-h-11 items-center gap-2 rounded-full border-2 border-line px-4 text-left font-semibold hover:border-k-light"><RotateCcw size={17} aria-hidden className="shrink-0" /><span className="break-words">{b.name} {b.strength}<span className="font-normal text-mute">, {day(b.day)}</span></span></button>)}</div></div>}
                <div className="grid gap-4">{items.map((i, n) => <Item key={n} i={i} n={n} only={items.length === 1} errors={errors} change={(c) => put(n, c)} remove={() => { setItems(items.filter((_, k) => k !== n)); setErrors({}); }} />)}</div>
                {errors.items && <p role="alert" className="mt-2 font-semibold text-bad">{errors.items}</p>}
                {items.length < mostItems && <Button quiet icon={Plus} className="mt-4 max-sm:w-full" onClick={() => setItems([...items, emptyItem()])}>Another medicine</Button>}
            </Card>
            <Card area="store" title="Ask the patient" note="Filled in from what was written before. Ask again.">
                <div className="grid gap-4">
                    <Field label="Allergies" htmlFor="rx-allergies" error={errors.allergies}><textarea id="rx-allergies" rows={2} maxLength={500} value={f.allergies} onChange={(e) => set({ allergies: e.target.value })} className="field-sizing-content" /></Field>
                    {!f.allergies.trim() && <Button quiet className="justify-self-start max-sm:w-full" onClick={() => set({ allergies: 'Asked, none known' })}>I asked: none known</Button>}
                    <Field label="Other medicines now" unit="also from a shop or a healer" htmlFor="rx-takes" error={errors.takes}><textarea id="rx-takes" rows={2} maxLength={500} value={f.takes} onChange={(e) => set({ takes: e.target.value })} className="field-sizing-content" /></Field>
                    <Field label="Home address of the patient" htmlFor="rx-address" error={errors.address}><input id="rx-address" autoComplete="off" maxLength={200} value={f.address} onChange={(e) => set({ address: e.target.value })} /></Field>
                    {!page.patient.idNumber && <p className="text-mute">There is no ID number in the file. The law wants one. The desk can add it.</p>}
                </div>
            </Card>
            <section aria-live="polite" aria-label="Warnings" className="grid gap-3 empty:hidden">
                {warnings.map((w) => (
                    <div key={w.id} className={`rounded-3xl p-4 ${w.stops ? 'bg-[#fde7ea]' : 'bg-[#fff1cf]'}`}>
                        <p className="flex items-start gap-3 text-lg">{w.kind === 'allergy' ? <ShieldAlert size={28} aria-hidden className="shrink-0 text-bad" /> : <TriangleAlert size={28} aria-hidden className="shrink-0" />}<span className="min-w-0"><b className="break-words">{w.words}</b><span className="block text-base break-words">{[w.more, w.from].filter(Boolean).join(' ')}</span></span></p>
                        {w.stops && <div className="mt-3"><Field label="Why is it right for this patient?" unit="the pharmacist reads it" htmlFor={`why-${w.id}`}><input id={`why-${w.id}`} maxLength={200} autoComplete="off" value={reasons[w.id] ?? ''} onChange={(e) => setReasons({ ...reasons, [w.id]: e.target.value })} /></Field></div>}
                    </div>
                ))}
                {some && looked && warnings.length === 0 && <p className="flex items-start gap-3 rounded-3xl bg-[#e2f5ec] p-4"><CircleCheck aria-hidden className="mt-0.5 shrink-0" /><span>{page.checker ? <><b>No warning from {page.checker}.</b> You decide.</> : <><b>No same words found.</b> This is not a medical check: we only compare what you typed with the allergies and other medicines.</>}</span></p>}
            </section>
            <Card area="centres" title="Sign">
                <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="How do you sign?">
                    {page.signer && <Choice on={way === 'service'} onPick={() => setWay('service')} icon={Signature} area="centres" title="Electronically" note={page.signer.practice ? 'Practice only. No pharmacy may use it' : 'With your PIN. The patient needs no paper'} />}
                    <Choice on={way === 'paper'} onPick={() => setWay('paper')} icon={Printer} area="money" title="Print and sign by hand" note="Counts only with your pen on it" />
                </div>
                {!page.signer && <p className="mt-3 flex items-start gap-3 text-mute"><Info aria-hidden className="mt-0.5 shrink-0" />A picture of a signature does not count in South Africa. An owner can connect an accredited signature service under Integrations.</p>}
                {way === 'service' && !me?.credential && <p className="mt-3">Your account at the signature service is missing. Add it with “My numbers”.</p>}
                {way === 'service' && !!me?.credential && <div className="mt-4 sm:max-w-xs"><Field label="Your PIN at the signature service" htmlFor="rx-pin" error={errors.pin}><input id="rx-pin" type="password" autoComplete="off" maxLength={40} value={f.pin} onChange={(e) => set({ pin: e.target.value })} /></Field><p className="mt-1 text-mute">We pass it on and never keep it.</p></div>}
                <p className="mt-4 flex flex-wrap items-center gap-2"><Pill area="centres" icon={UserCheck}>{me?.qualification}, {me?.registration}</Pill><Button quiet icon={Pencil} className="!min-h-11 !px-3.5 !text-base" onClick={() => setNumbers(true)}>My numbers</Button></p>
                {open.length > 0 && <p className="mt-3 font-semibold">{open.length === 1 ? 'One warning needs' : `${open.length} warnings need`} your reason first.</p>}
                <div className="mt-4 flex flex-wrap gap-2.5 max-sm:*:w-full"><Button icon={way === 'service' ? Signature : Printer} className="min-h-14" disabled={busy || open.length > 0} onClick={() => void sign()}>{busy ? 'One moment' : way === 'service' ? 'Sign the prescription' : 'Make the paper'}</Button>{onBack && <Button quiet className="min-h-14" onClick={onBack}>Back</Button>}</div>
            </Card>
        </div>
    );
}
