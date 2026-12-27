import { newKey } from '@bwm/domain/bill';
import { awakeWords, ageOn, cardReasons, cardWords, nextTime, sexWords, tapGroups, taps, tripEnds, tripMeasures, withoutCard, type CardOpen, type CardReason, type LineKind, type Sex, type Tap, type TapGroup, type TripEnd, type TripPage } from '@bwm/domain/trips';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, CircleCheck, CreditCard, FolderOpen, Hospital, Phone, Printer, QrCode, Siren, Undo2 } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small } from '@/kit/special';
import { HandoverSheet, TakenBy, TripLines, TripPill } from '@/kit/trips';
import { Button, Card, Field } from '@/kit/ui';

type Say = (kind: LineKind, body: Record<string, unknown>, onDone?: () => void) => void;
type Errors = Record<string, string | undefined>;
const first = (e: Errors, ...keys: string[]) => keys.map((k) => e[k]).find(Boolean) ?? Object.values(e).find(Boolean);

/** Large buttons, one tap each. The time of the tap counts. */
function Recorder({ t, say, busy, error }: { t: TripPage; say: Say; busy: boolean; error?: string }) {
    const [at, setAt] = useState<TapGroup | 'values' | 'words'>('see');
    const [ask, setAsk] = useState<Tap | null>(null);
    const [words, setWords] = useState('');
    const [values, setValues] = useState<Record<string, string>>({});
    const next = nextTime(t.lines);
    const tap = (x: Tap) => { if (x.ask) { setWords(''); setAsk(x); } else say('tap', { tap: x.key }); };
    const tabs: [typeof at, string][] = [['see', tapGroups.see], ['do', tapGroups.do], ['values', 'Measured'], ['words', 'Words'], ['time', tapGroups.time]];
    return (
        <Card area="store" title="Tap what you see and do" note="Each tap keeps its time">
            {next && <Button icon={Siren} disabled={busy} className="mb-3 min-h-20 w-full !text-2xl" onClick={() => say('tap', { tap: next.key })}>{next.title}</Button>}
            <div role="group" aria-label="What do you write down" className="mb-3 flex flex-wrap gap-2">{tabs.map(([k, title]) => <button key={k} type="button" aria-pressed={at === k} onClick={() => { setAt(k); setAsk(null); }} className={`min-h-12 rounded-xl border-2 px-3.5 font-semibold ${at === k ? 'border-k bg-k text-white' : 'border-line'}`}>{title}</button>)}</div>
            {ask ? (
                <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); say('tap', { tap: ask.key, words }, () => setAsk(null)); }}>
                    <Field label={ask.ask!} htmlFor="ask" error={error}><input id="ask" autoFocus maxLength={300} autoComplete="off" value={words} onChange={(e) => setWords(e.target.value)} /></Field>
                    <div className="flex flex-wrap gap-2.5"><Button quiet className="min-h-14" onClick={() => setAsk(null)}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={busy}>{ask.title}</Button></div>
                </form>
            ) : at === 'values' ? (
                <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); say('values', { values }, () => setValues({})); }}>
                    <div className="grid grid-cols-2 gap-3">{tripMeasures.map((m) => <Field key={m.key} label={m.title} unit={m.unit} htmlFor={`m-${m.key}`}><input id={`m-${m.key}`} inputMode="decimal" autoComplete="off" className="num !text-2xl" value={values[m.key] ?? ''} onChange={(e) => setValues({ ...values, [m.key]: e.target.value })} /></Field>)}</div>
                    <Chips label="Awake" options={Object.entries(awakeWords)} value={values.awake ?? ''} onPick={(k) => setValues({ ...values, awake: values.awake === k ? '' : k })} />
                    {error && <p role="alert" className="font-semibold text-bad">{error}</p>}
                    <Button type="submit" className="min-h-16 text-xl" disabled={busy}>Write it down</Button>
                </form>
            ) : at === 'words' ? (
                <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); say('words', { words }, () => setWords('')); }}>
                    <Field label="What happened, what is hurt, and where?" htmlFor="said" error={error}><textarea id="said" rows={4} maxLength={1000} value={words} onChange={(e) => setWords(e.target.value)} /></Field>
                    <Button type="submit" className="min-h-16 text-xl" disabled={busy}>Write it down</Button>
                </form>
            ) : <div className="grid grid-cols-2 gap-2.5">{taps.filter((x) => x.group === at).map((x) => <button key={x.key} type="button" disabled={busy} onClick={() => tap(x)} className="min-h-20 rounded-2xl border-2 border-k bg-k-tint px-3 font-head text-lg font-bold break-words disabled:opacity-60">{x.title}</button>)}</div>}
        </Card>
    );
}

function WhoIs({ t, say, busy }: { t: TripPage; say: Say; busy: boolean }) {
    const [w, setW] = useState(t.who);
    return (
        <Card area="centres" title="Who is it?" note="Leave empty what you do not know">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); say('who', { ...w }); }}>
                <Chips label="Sex" options={Object.entries(sexWords) as [Sex, string][]} value={w.sex} onPick={(sex) => setW({ ...w, sex })} />
                <div className="grid gap-3 sm:grid-cols-[2fr_1fr]"><Field label="Name" htmlFor="who-name"><input id="who-name" autoComplete="off" maxLength={100} value={w.name} onChange={(e) => setW({ ...w, name: e.target.value })} /></Field><Field label="Age, about" htmlFor="who-age"><input id="who-age" autoComplete="off" maxLength={20} value={w.age} onChange={(e) => setW({ ...w, age: e.target.value })} /></Field></div>
                <Button type="submit" quiet className="min-h-14" disabled={busy}>Save who it is</Button>
            </form>
        </Card>
    );
}

function CardRead({ c, sex, say, busy, written }: { c: CardOpen; sex: Sex; say: Say; busy: boolean; written: boolean }) {
    const part = (title: string, lines: string[], none: string) => <div><h3 className="text-lg">{title}</h3>{lines.length ? <ul className="mt-1 list-disc pl-6">{lines.map((l) => <li key={l} className="text-lg font-semibold break-words">{l}</li>)}</ul> : <p className="text-mute">{none}</p>}</div>;
    return (
        <Card area="support" title={c.name} note={`Born ${day(c.birthDate)}. Is this the person? The words are of the patient, nobody has checked them`}>
            <div className="grid gap-4">
                {part('Must not get', c.allergies, 'Nothing is written. That does not mean that there is nothing.')}{part('Takes', c.medicines, 'Nothing is written.')}{part('Has', c.illnesses, 'Nothing is written.')}
                {c.more && <p className="break-words">{c.more}</p>}
                {c.contacts.map((p) => <a key={p.phone} href={`tel:${p.phone.replace(/[^\d+]/g, '')}`} className="inline-flex min-h-14 items-center gap-2 rounded-2xl border-2 border-k px-4 font-head text-lg font-bold"><Phone size={20} aria-hidden /><span className="min-w-0 break-words">Call {p.name}{p.who && `, ${p.who}`}</span></a>)}
                <div className="flex flex-wrap gap-2.5">{!written && <Button className="min-h-14 max-sm:w-full" disabled={busy} onClick={() => say('card', { words: cardWords(c) })}>Write it into the trip</Button>}<Button quiet className="min-h-14 max-sm:w-full" disabled={busy} onClick={() => say('who', { name: c.name, age: ageOn(c.birthDate), sex })}>It is this person</Button></div>
                <p className="text-mute">It closes at {new Date(c.until).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' })}. The hospital reads only what you write into the trip.</p>
            </div>
        </Card>
    );
}

function CardDoor({ id }: { id: string }) {
    const form = useForm({ code: '', reason: '' as CardReason | '' });
    return (
        <Card area="support" title="Emergency card" note="In the wallet, on the phone or on the fridge">
            <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/trips/${id}/card`, { preserveScroll: true }); }}>
                <Chips label="Why do you open it?" options={Object.entries(cardReasons) as [CardReason, string][]} value={form.data.reason} onPick={(k) => { form.setData('reason', k); form.clearErrors('reason'); }} error={form.errors.reason} />
                <Field label="The 12 numbers of the card" htmlFor="code" error={form.errors.code}><input id="code" inputMode="numeric" autoComplete="off" maxLength={20} className="num !text-2xl" value={form.data.code} onChange={(e) => { form.setData('code', e.target.value); form.clearErrors('code'); }} /></Field>
                <Button type="submit" icon={CreditCard} className="min-h-14" disabled={form.processing}>Open the card</Button>
                <p className="text-mute">The patient gets a message, and sees your name and the reason. {withoutCard}</p>
            </form>
        </Card>
    );
}

function HandOver({ t, say, busy, code, error }: { t: TripPage; say: Say; busy: boolean; code: { address: string; picture: string } | null; error?: string }) {
    const [way, setWay] = useState<'here' | 'link' | 'phone' | 'end' | null>(code ? 'link' : t.toUs ? 'here' : null);
    const [p, setP] = useState({ name: '', job: '', place: '' });
    const [read, setRead] = useState(false);
    const on = (k: keyof typeof p) => ({ id: `take-${k}`, value: p[k], autoComplete: 'off', onChange: (e: { target: { value: string } }) => setP({ ...p, [k]: e.target.value }) });
    const pick = (k: typeof way, title: string) => <button key={k} type="button" aria-pressed={way === k} onClick={() => setWay(k)} className={`min-h-16 rounded-2xl border-2 px-3 font-head text-lg font-bold ${way === k ? 'border-k bg-k text-white' : 'border-line'}`}>{title}</button>;
    let body: ReactNode = null;
    if (way === 'here') body = <div className="grid gap-3"><p>{t.toUs ? `Our team sees you${t.due ? ` and expects you at ${t.due.at.slice(11)}` : ''}. Somebody there opens the trip and takes over.` : 'Tell our team that you are coming. When will you be there?'}</p><div className="flex flex-wrap gap-2">{[5, 10, 20, 30, 45].map((m) => <Button key={m} quiet className="min-h-14" disabled={busy} onClick={() => say('to', { here: true, minutes: m })}>{m} minutes</Button>)}{t.toUs && <Button quiet className="min-h-14" disabled={busy} onClick={() => say('to', { here: false, minutes: null })}>We go to another place</Button>}</div></div>;
    if (way === 'link') body = code ? <div className="grid gap-3 text-center"><img src={code.picture} alt="Code for the person who takes over" className="mx-auto w-full max-w-72" /><p className="text-lg">The other person scans it, and says who takes over. It works once, for 2 hours.</p><p className="rounded-2xl bg-k-tint p-3 text-left text-sm break-all" data-testid="over-link">{code.address}</p></div>
        : <Button icon={QrCode} className="min-h-16 w-full text-xl" disabled={busy} onClick={() => router.post(`/centre/trips/${t.id}/code`, {}, { preserveScroll: true, preserveState: false })}>Show the code</Button>;
    if (way === 'phone') body = (
        <form noValidate className="grid gap-3" onSubmit={(e) => { e.preventDefault(); say('handed', p); }}>
            <p>Give this page to the person who takes over. This person reads it and types the name.</p>
            <HandoverSheet lines={t.lines} />
            <Field label="Your name" htmlFor="take-name"><input {...on('name')} /></Field><Field label="Your work" unit="for example nurse" htmlFor="take-job"><input {...on('job')} /></Field><Field label="Hospital or clinic" htmlFor="take-place"><input {...on('place')} /></Field>
            <label className="flex min-h-14 items-center gap-3 font-semibold"><input type="checkbox" checked={read} onChange={(e) => setRead(e.target.checked)} className="!size-6 !min-h-0 shrink-0" />I have read it, and I take over this patient</label>
            {error && <p role="alert" className="font-semibold text-bad">{error}</p>}
            <Button type="submit" icon={CircleCheck} className="min-h-16 text-xl" disabled={busy || !read}>I take over</Button>
        </form>
    );
    if (way === 'end') body = <div className="grid gap-2">{(Object.entries(tripEnds) as [TripEnd, string][]).map(([k, title]) => <Button key={k} quiet className="min-h-14" disabled={busy} onClick={() => say('end', { why: k })}>{title}</Button>)}</div>;
    return <Card area="money" title="Hand over" note="Once, to a person with a name"><div className="mb-4 grid grid-cols-2 gap-2.5">{pick('here', 'To our centre')}{pick('link', 'To another hospital')}{pick('phone', 'On this phone')}{pick('end', 'No handover')}</div>{body}</Card>;
}

function IntoFile({ id }: { id: string }) {
    const form = useForm({ number: '', birth: '' });
    return (
        <Card title="Put it into a file" note="When you know who it is. Both have to fit">
            <form noValidate className="grid gap-3 sm:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.post(`/centre/trips/${id}/file`, { preserveScroll: true }); }}>
                <Field label="Number of the file" htmlFor="file-number" error={form.errors.number}><input id="file-number" inputMode="numeric" autoComplete="off" value={form.data.number} onChange={(e) => { form.setData('number', e.target.value); form.clearErrors('number'); }} /></Field>
                <Field label="Birth date in the file" htmlFor="file-birth" error={form.errors.birth}><input id="file-birth" type="date" value={form.data.birth} onChange={(e) => { form.setData('birth', e.target.value); form.clearErrors('birth'); }} /></Field>
                <Button type="submit" quiet icon={FolderOpen} className="sm:justify-self-start" disabled={form.processing}>Put it into this file</Button>
            </form>
        </Card>
    );
}

/** One trip. The crew writes here, everybody else reads, and one of them takes over. */
export default function Trip({ trip: t, code, ...frame }: CentreFrame & { trip: TripPage; code: { address: string; picture: string } | null }) {
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Errors>({});
    const writes = t.mine && t.state === 'on';
    // Two people look at it: what the crew taps, and who takes over.
    useEffect(() => { if (t.state !== 'on') return; const timer = setInterval(() => { if (!document.hidden) router.reload({ only: ['trip'] }); }, 10_000); return () => clearInterval(timer); }, [t.state]);
    const say: Say = (kind, body, onDone) => router.post('/centre/trips', { key: t.key, started: t.started, lines: [{ key: newKey(), kind, body, at: new Date().toISOString() }] } as never, { preserveScroll: true, preserveState: true, onStart: () => { setBusy(true); setErrors({}); }, onSuccess: () => onDone?.(), onError: (e) => setErrors(e as Errors), onFinish: () => setBusy(false) });
    const error = first(errors, 'words', 'values', 'name', 'job', 'place');
    return (
        <CentreShell at="trips" title={`Trip ${t.number}`} frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/trips')}>Emergencies</Button>{!writes && <Button quiet icon={Printer} onClick={() => window.print()}>Print or save</Button>}{t.filed && <Button quiet icon={FolderOpen} onClick={() => router.visit(`/centre/patients/${t.filed}`)}>File of the patient</Button>}</div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{t.name}{t.age && `, ${t.age}`}</h2><p className="mt-1 text-lg">{t.crew}, since {t.started.slice(11)} on {day(t.started.slice(0, 10))}</p></div><TripPill t={t} /></section>
            {t.taken && <div className="mt-4"><TakenBy t={t} /></div>}
            {writes ? (
                <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                    <div className="grid min-w-0 gap-4"><Recorder t={t} say={say} busy={busy} error={error} /><Card title="Written down" note="The newest first">{t.lines.length ? <TripLines lines={t.lines} onUndo={(key) => <Button quiet className={small} icon={Undo2} aria-label="Take it back" disabled={busy} onClick={() => say('undo', { key })}><span className="max-sm:sr-only">Take it back</span></Button>} /> : <p>Nothing yet. Tap the large button first.</p>}</Card></div>
                    <div className="grid min-w-0 gap-4"><HandOver key={code?.address ?? String(t.toUs)} t={t} say={say} busy={busy} code={code} error={error} />{t.card ? <CardRead c={t.card} sex={t.who.sex} say={say} busy={busy} written={t.lines.some((l) => l.kind === 'card' && !l.gone)} /> : <CardDoor id={t.id} />}<WhoIs key={JSON.stringify(t.who)} t={t} say={say} busy={busy} /></div>
                </div>
            ) : (
                <div className="mt-4 grid gap-4">
                    {t.mayTake && <Card area="money" title="Do you take over this patient?" note="Read everything first. It works once, with your name"><Button icon={Hospital} className="min-h-16 text-xl max-sm:w-full" disabled={busy} onClick={() => router.post(`/centre/trips/${t.id}/take`, { read: t.read }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>I have read it, and I take over</Button></Card>}
                    <HandoverSheet lines={t.lines} />
                    <div className="grid items-start gap-4 print:hidden lg:grid-cols-2"><Card title="Every tap" note="Nobody can change it. The newest first">{t.lines.length ? <TripLines lines={t.lines} /> : <p>Nothing is written down.</p>}</Card>{!t.filed && <IntoFile id={t.id} />}</div>
                </div>
            )}
        </CentreShell>
    );
}
