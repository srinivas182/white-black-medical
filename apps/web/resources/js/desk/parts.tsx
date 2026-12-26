import type { Area } from '@bwm/design';
import { cardErrors, cashWaiting, deskKinds, nameOf, priceOn, type Card as Who, type DeskRow, type Pack } from '@bwm/domain/desk';
import type { Urgency } from '@bwm/domain/queue';
import { addDays } from '@bwm/domain/visit';
import { Banknote, Hand, Minus, Plus, Printer, RotateCcw, Undo2 } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';
import { day, money } from '@/kit/money';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { UrgentChoice } from '@/kit/Urgent';
import type { Mine, NewTap } from './useDesk';

export const small = '!min-h-11 !px-3.5 !text-base';
export const chip = (on: boolean) => `inline-flex min-h-11 items-center rounded-full border-2 px-4 text-left font-semibold ${on ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`;
let zone: string | undefined;
/** All times on this page are the ones of the centre. */
export const setZone = (z: string): void => { zone = z; };
export const clock = (iso: string): string => new Date(iso).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: zone });
const empty: Who = { first: '', last: '', birth: '', sex: '', phone: '', file: '' };

function Pick({ label, options, value, onPick, error }: { label: string; options: [string, string][]; value: string; onPick: (v: string) => void; error?: string }) {
    return <fieldset><legend className="mb-1.5 font-semibold">{label}</legend><div className="flex flex-wrap gap-2">{options.map(([k, t]) => <button key={k} type="button" aria-pressed={value === k} className={chip(value === k)} onClick={() => onPick(k)}>{t}</button>)}</div>{error && <p role="alert" className="mt-1.5 font-semibold text-bad">{error}</p>}</fieldset>;
}

function WhoFields({ who, errors, onChange }: { who: Who; errors: Partial<Record<keyof Who, string>>; onChange: (w: Who) => void }) {
    const box = (k: keyof Who, label: string, more: { unit?: string; type?: string; mode?: 'numeric' | 'tel' } = {}) => <Field label={label} unit={more.unit} htmlFor={`who-${k}`} error={errors[k]}><input id={`who-${k}`} type={more.type} inputMode={more.mode} autoComplete="off" maxLength={80} value={who[k]} onChange={(e) => onChange({ ...who, [k]: e.target.value })} /></Field>;
    return (
        <div className="grid gap-4">
            <div className="grid gap-4 sm:grid-cols-2">{box('first', 'First name')}{box('last', 'Last name')}{box('birth', 'Birth date', { type: 'date' })}{box('file', 'File number', { unit: 'if known', mode: 'numeric' })}{box('phone', 'Phone number', { unit: 'not needed', mode: 'tel' })}</div>
            <Pick label="Sex" options={[['female', 'Female'], ['male', 'Male'], ['other', 'Other']]} value={who.sex} onPick={(sex) => onChange({ ...who, sex })} error={errors.sex} />
        </div>
    );
}

interface FormProps { pack: Pack; onBack: () => void; onSave: (t: NewTap) => void }
const Buttons = ({ onBack, label }: { onBack: () => void; label: string }) => <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onBack}>Back</Button><Button type="submit" className="min-h-14 max-sm:flex-1">{label}</Button></div>;

export function WalkInForm({ pack, onBack, onSave }: FormProps) {
    const [who, setWho] = useState(empty);
    const [errors, setErrors] = useState<Partial<Record<keyof Who | 'because', string>>>({});
    const [data, setData] = useState<{ service: string; person: string; urgency: Urgency; because: string }>({ service: pack.services.find((s) => s.name === 'Doctor visit')?.id ?? pack.services[0]?.id ?? '', person: '', urgency: 'normal', because: '' });
    const save = (e: FormEvent) => {
        e.preventDefault();
        const wrong: typeof errors = cardErrors(who, pack.day);
        if (data.urgency !== 'normal' && !data.because.trim()) wrong.because = 'Type in a few words why this person cannot wait.';
        setErrors(wrong);
        if (!Object.keys(wrong).length) onSave({ kind: 'walkin', who, ...data, label: '' });
    };
    return (
        <Card title="Somebody without appointment" note="Look at the ID. The number of the ID is typed in later">
            <form noValidate className="grid gap-5" onSubmit={save}>
                <WhoFields who={who} errors={errors} onChange={(w) => { setWho(w); setErrors({}); }} />
                <UrgentChoice urgency={data.urgency} because={data.because} error={errors.because} onChange={(c) => { setData({ ...data, ...c }); setErrors({}); }} />
                <Pick label="What for?" options={pack.services.map((s) => [s.id, s.name])} value={data.service} onPick={(service) => setData({ ...data, service })} />
                <Pick label="With whom?" options={[['', 'Who is free first'], ...pack.people.map((p): [string, string] => [p.id, p.name])]} value={data.person} onPick={(person) => setData({ ...data, person })} />
                <Buttons onBack={onBack} label="Give a number" />
            </form>
        </Card>
    );
}

export function WishForm({ pack, onBack, onSave }: FormProps) {
    const [who, setWho] = useState(empty);
    const [errors, setErrors] = useState<Partial<Record<keyof Who, string>>>({});
    const [data, setData] = useState<{ service: string; person: string; part: 'any' | 'morning' | 'afternoon'; until: string }>({ service: pack.services[0]?.id ?? '', person: '', part: 'any', until: addDays(pack.day, 14) });
    const save = (e: FormEvent) => {
        e.preventDefault();
        const wrong = cardErrors(who, pack.day);
        if (!who.phone.trim()) wrong.phone = 'We need a number to call back.';
        setErrors(wrong);
        if (!Object.keys(wrong).length) onSave({ kind: 'wish', who, ...data });
    };
    return (
        <Card title="Wants an appointment" note="Do not promise a time: somebody else may take it. Say that you call back">
            <form noValidate className="grid gap-5" onSubmit={save}>
                <WhoFields who={who} errors={errors} onChange={(w) => { setWho(w); setErrors({}); }} />
                <Pick label="What for?" options={pack.services.map((s) => [s.id, s.name])} value={data.service} onPick={(service) => setData({ ...data, service })} />
                <Pick label="With whom?" options={[['', 'Anybody'], ...pack.people.map((p): [string, string] => [p.id, p.name])]} value={data.person} onPick={(person) => setData({ ...data, person })} />
                <Pick label="Which part of the day?" options={[['any', 'Any time'], ['morning', 'Morning'], ['afternoon', 'Afternoon']]} value={data.part} onPick={(part) => setData({ ...data, part: part as typeof data.part })} />
                <Field label="Until which day?" htmlFor="until"><input id="until" type="date" min={pack.day} value={data.until} onChange={(e) => setData({ ...data, until: e.target.value })} /></Field>
                <Buttons onBack={onBack} label="Write it down" />
            </form>
        </Card>
    );
}

/** Cash for what is done today. The whole amount: a part of it is written on the bill later. */
export function CashForm({ pack, row, onBack, onSave }: FormProps & { row: DeskRow | null }) {
    const [who, setWho] = useState(empty);
    const [errors, setErrors] = useState<Partial<Record<keyof Who | 'lines', string>>>({});
    const [doctor, setDoctor] = useState(row?.personId ?? '');
    const [count, setCount] = useState<Record<string, number>>(row ? { [row.serviceId]: 1 } : {});
    const [given, setGiven] = useState('');
    const priced = pack.services.filter((s) => priceOn(s, doctor) !== null);
    const lines = priced.filter((s) => (count[s.id] ?? 0) > 0);
    const total = lines.reduce((sum, s) => sum + priceOn(s, doctor)! * count[s.id]!, 0);
    const change = Math.round(Number(given.replace(/\s/g, '').replace(',', '.')) * 100) - total;
    const step = (id: string, by: number) => { setCount((c) => ({ ...c, [id]: Math.min(99, Math.max(0, (c[id] ?? 0) + by)) })); setErrors({}); };
    const save = (e: FormEvent) => {
        e.preventDefault();
        const wrong: typeof errors = row ? {} : cardErrors(who, pack.day);
        if (total === 0) wrong.lines = 'Choose at least one service.';
        setErrors(wrong);
        if (!Object.keys(wrong).length) onSave({ kind: 'cash', on: row?.id ?? '', who: row ? null : who, name: row?.patient ?? nameOf(who), doctor, lines: lines.map((s) => ({ service: s.id, quantity: count[s.id]! })), expected: total, paper: '' });
    };
    return (
        <Card title={row ? `Cash from ${row.patient}` : 'Cash'} note="Only cash. The card machine and a medical aid need the internet">
            <form noValidate className="grid gap-5" onSubmit={save}>
                {!row && <WhoFields who={who} errors={errors} onChange={(w) => { setWho(w); setErrors({}); }} />}
                <Pick label="Treated by" options={[['', 'Not on the bill'], ...pack.people.map((p): [string, string] => [p.id, p.name])]} value={doctor} onPick={setDoctor} />
                <fieldset><legend className="mb-1.5 font-semibold">What was done?</legend>
                    <ul className="grid gap-2">{priced.map((s) => { const n = count[s.id] ?? 0; return <li key={s.id} className={`flex items-center gap-3 rounded-2xl border-2 p-2.5 pl-3.5 ${n ? 'border-k bg-k-tint' : 'border-line'}`}><span className="min-w-0 flex-1"><b className="break-words">{s.name}</b><span className="block text-mute">{money(priceOn(s, doctor)!)}</span></span>{n > 0 && <><Button quiet icon={Minus} className="!px-3" aria-label={`One ${s.name} less`} onClick={() => step(s.id, -1)} /><b className="num min-w-6 text-center text-xl">{n}</b></>}<Button quiet icon={Plus} className="!px-3" aria-label={n ? `One ${s.name} more` : `Add ${s.name}`} onClick={() => step(s.id, 1)} /></li>; })}</ul>
                    {errors.lines && <p role="alert" className="mt-1.5 font-semibold text-bad">{errors.lines}</p>}
                </fieldset>
                <div className="grid items-end gap-4 rounded-2xl bg-k-tint p-4 sm:grid-cols-2"><p>To pay<b className="num block text-4xl">{money(total)}</b></p><div><Field label="Cash given" unit="helps with the change" htmlFor="given"><input id="given" inputMode="decimal" autoComplete="off" value={given} onChange={(e) => setGiven(e.target.value)} /></Field></div>{given !== '' && Number.isFinite(change) && <p className="text-lg font-semibold sm:col-span-2" aria-live="polite">{change >= 0 ? `Give back ${money(change)}` : `${money(-change)} is missing`}</p>}</div>
                <Buttons onBack={onBack} label="Take the cash and print" />
            </form>
        </Card>
    );
}

/** The paper that the patient takes along. The bill with its number comes when the internet is back. */
export function Receipt({ tap, pack, onBack }: { tap: Extract<Mine['tap'], { kind: 'cash' }>; pack: Pack; onBack: () => void }) {
    return (
        <main className="mx-auto max-w-[36rem] p-4 sm:p-8 print:p-0" data-area="day">
            <div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet onClick={onBack}>Back to the desk</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print</Button></div>
            <header className="border-b-2 border-ink pb-4"><p className="font-head text-2xl font-bold break-words">{pack.centre.name}</p>{pack.centre.address && <p className="whitespace-pre-line">{pack.centre.address}</p>}<h1 className="mt-4 text-3xl">Receipt for cash</h1><p>Paper {tap.paper}, {day(pack.day)}, {clock(tap.at)}</p></header>
            <p className="py-4">From <b>{tap.name}</b></p>
            <ul>{tap.lines.map((l) => { const s = pack.services.find((o) => o.id === l.service); const price = s ? priceOn(s, tap.doctor) ?? 0 : 0; return <li key={l.service} className="flex justify-between gap-4 border-t border-line py-2.5"><span>{s?.name}<span className="block text-mute">{l.quantity} × {money(price)}</span></span><span className="tabular-nums">{money(price * l.quantity)}</span></li>; })}</ul>
            <p className="flex justify-between border-t-2 border-ink pt-3 text-xl font-bold"><span>Paid in cash</span><span className="num">{money(tap.expected)}</span></p>
            <p className="mt-6">Written without internet, by {pack.person.name}. The bill with its own number follows. Keep this paper until then.</p>
        </main>
    );
}

const areaOf: Record<Mine['tap']['kind'], Area> = { arrive: 'centres', inside: 'support', done: 'money', gone: 'control', walkin: 'centres', cash: 'day', wish: 'support' };
export function about(k: Mine, names: Map<string, string>): string {
    const t = k.tap;
    const who = t.kind === 'walkin' || t.kind === 'wish' ? nameOf(t.who) : t.kind === 'cash' ? `${t.name}, ${money(t.expected)}, paper ${t.paper}` : names.get(t.on) ?? '';
    return `${who}${who ? ', ' : ''}${clock(t.at)}`;
}

/** What waits, and what can still be taken back. */
export function Waits({ list, names, onBack }: { list: Mine[]; names: Map<string, string>; onBack: (k: Mine) => void }) {
    if (!list.length) return <p className="rounded-2xl bg-k-tint p-4">Nothing waits. Everything is sent.</p>;
    return <ul className="grid gap-2" aria-label="What waits to be sent">{list.map((k) => <li key={k.tap.key} className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-2xl border border-line p-3"><Pill area={areaOf[k.tap.kind]}>{deskKinds[k.tap.kind]}</Pill><span className="min-w-36 flex-1 break-words">{about(k, names)}</span>{!k.tried && k.tap.kind !== 'cash' && <Button quiet icon={Undo2} className={small} aria-label={`Take back: ${deskKinds[k.tap.kind]}, ${about(k, names)}`} onClick={() => onBack(k)}>Take back</Button>}</li>)}</ul>;
}

/** The server cannot decide this alone. It stays here until a person has. */
export function Stuck({ k, names, line, onAnswer, onHand }: { k: Mine; names: Map<string, string>; line: boolean; onAnswer: (choice?: { same?: string; not_same?: string[] }) => void; onHand: (why: string) => void }) {
    const [why, setWhy] = useState<string | null>(null);
    const a = k.answer!;
    const label = `${deskKinds[k.tap.kind]}, ${about(k, names)}`;
    let what: ReactNode = null;
    let more: ReactNode = null;
    if (a.state === 'doubles' && !a.list.some((d) => d.sure)) more = <Button quiet className={small} disabled={!line} onClick={() => onAnswer({ not_same: a.list.map((d) => d.id) })}>Somebody else: make a new file</Button>;
    if (a.state === 'stopped') more = <Button quiet icon={RotateCcw} className={small} disabled={!line} onClick={() => onAnswer()}>Try again</Button>;
    if (a.state === 'doubles') what = (
        <>
            <p className="mt-1 font-semibold">Is this the same person? Two files for one person are dangerous: allergies can be missed.</p>
            <ul className="my-3 grid gap-2">{a.list.map((d) => <li key={d.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-white p-3"><span className="min-w-40 flex-1"><b className="break-words">{d.name}</b><span className="block">Born {day(d.birthDate)}, file {d.number}</span><span className="block text-mute">{d.why}</span></span><Button className={small} disabled={!line} aria-label={`The same person: file ${d.number}`} onClick={() => onAnswer({ same: d.id })}>The same person</Button></li>)}</ul>
        </>
    );
    if (a.state === 'stopped') what = <p className="mt-1 mb-3">{a.text}</p>;
    return (
        <li className="rounded-3xl bg-[#fff1cf] p-4" aria-label={label}>
            <p className="font-head text-lg font-bold break-words">{label}</p>
            {what}
            {why === null ? <div className="flex flex-wrap gap-2.5">{more}<Button quiet icon={Hand} className={small} disabled={!line} onClick={() => setWhy('')}>Solved by hand</Button></div>
                : <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-white p-3.5" onSubmit={(e) => { e.preventDefault(); if (why.trim()) onHand(why); }}><Field label="How was it solved?" unit="it stays in the list" htmlFor={`why-${k.tap.key}`}><input id={`why-${k.tap.key}`} maxLength={200} autoComplete="off" value={why} onChange={(e) => setWhy(e.target.value)} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setWhy(null)}>Back</Button><Button type="submit" disabled={!why.trim()}>It is solved</Button></div></form>}
        </li>
    );
}

export const CashNote = ({ list }: { list: Mine[] }) => (cashWaiting(list) === 0 ? null : <p className="mt-3 flex items-start gap-2"><Banknote size={20} aria-hidden className="mt-0.5 shrink-0" />{money(cashWaiting(list))} lies in the drawer and is not in the program yet. Send first, then count the drawer.</p>);
