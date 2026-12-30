import { newKey } from '@bwm/domain/bill';
import { driftWords, gapMinutes, monitorLook, newest, numbersHead, signKeys, signs, spanWords, type MonitorWith, type NumbersFile, type SignKey } from '@bwm/domain/monitors';
import { router, useForm } from '@inertiajs/react';
import { Activity, ArrowLeft, Check, CircleAlert, Clock, PencilLine, Plug, PlugZap, Unplug, X } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import { Strips } from '@/kit/monitors';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

const clock = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
type Errors = Record<string, string | undefined>;

function Connect({ f, onDone }: { f: NumbersFile; onDone: () => void }) {
    const [ask, setAsk] = useState<string | null>(null);
    const [key] = useState(newKey);
    const go = (monitor: string, over: boolean) => router.post(`/centre/theatre/${f.id}/numbers/connect`, { monitor, over, key }, { onSuccess: (p) => { if (taken(p)) onDone(); } });
    return (
        <Card area="support" title="Which monitor stands beside this patient?" note="Read the name that is stuck on the device">
            {f.monitors.length === 0 ? <p>No monitor can send now. Write by hand.</p> : <ul className="grid gap-2">{f.monitors.map((m) => <li key={m.id} className="rounded-2xl border-[1.5px] border-line p-3"><div className="flex flex-wrap items-center gap-3"><p className="min-w-44 flex-1 break-words"><b className="font-head text-lg">{m.name}</b><span className="block text-mute">{m.place}</span>{m.busy && <span className="block font-semibold">At another operation since {clock(m.busy)}</span>}{m.out && <span className="block font-semibold text-bad">Your list of machines says: do not use it</span>}</p><Pill area={monitorLook[m.state].area}>{monitorLook[m.state].words}</Pill>{ask !== m.id && <Button quiet icon={Plug} className={small} aria-label={`Connect ${m.name}, ${m.place}`} onClick={() => (m.busy ? setAsk(m.id) : go(m.id, false))}>Connect</Button>}</div>
                {ask === m.id && <div className="mt-3 rounded-2xl bg-[#fff1cf] p-3"><p><b>Is the other operation over?</b> Then its connection ends now, and the numbers come here.</p><div className="mt-3 flex flex-wrap gap-2.5"><Button quiet onClick={() => setAsk(null)}>No, another monitor</Button><Button onClick={() => go(m.id, true)}>It is over. Connect here</Button></div></div>}</li>)}</ul>}
            <Button quiet className="mt-3" onClick={onDone}>Back</Button>
        </Card>
    );
}

function Type({ f, onDone }: { f: NumbersFile; onDone: () => void }) {
    const form = useForm({ values: Object.fromEntries(signKeys.map((k) => [k, ''])) as Record<SignKey, string>, carbon: 'mmHg', early: false as boolean, day: f.at.slice(0, 10), time: f.at.slice(11), key: newKey() });
    const [e, d] = [form.errors as Errors, form.data];
    return (
        <Card area="support" title="Write by hand" note="From the screen of the monitor, or from your paper">
            <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); form.transform((x) => ({ values: x.values, carbon: x.carbon, at: x.early ? `${x.day} ${x.time}` : null, key: x.key }) as never); form.post(`/centre/theatre/${f.id}/numbers`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">{signKeys.map((k) => <Field key={k} label={signs[k].title} unit={k === 'carbon' ? d.carbon : signs[k].units[0]} htmlFor={`n-${k}`} error={e[`values.${k}`]}><input id={`n-${k}`} inputMode="decimal" autoComplete="off" maxLength={6} value={d.values[k]} onChange={(ev) => { form.setData('values', { ...d.values, [k]: ev.target.value }); form.clearErrors(); }} /></Field>)}</div>
                {d.values.carbon !== '' && <Chips label="Unit of the carbon dioxide" options={signs.carbon.units.map((u) => [u, u])} value={d.carbon} onPick={(u) => form.setData('carbon', u)} />}
                {wrong(e.values)}
                <Chips label="When?" about="When" options={[['now', 'Now'], ['early', 'Earlier']]} value={d.early ? 'early' : 'now'} onPick={(v) => form.setData('early', v === 'early')} error={e.at} />
                {d.early && <div className="grid gap-3 sm:grid-cols-2"><Field label="Day" htmlFor="n-day"><input id="n-day" type="date" value={d.day} onChange={(ev) => form.setData('day', ev.target.value)} /></Field><Field label="Time" htmlFor="n-time"><input id="n-time" type="time" value={d.time} onChange={(ev) => form.setData('time', ev.target.value)} /></Field></div>}
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>Write it down</Button></div>
            </form>
        </Card>
    );
}

function Cross({ f, onDone }: { f: NumbersFile; onDone: () => void }) {
    const form = useForm({ sign: '' as SignKey | '', day: f.at.slice(0, 10), since: '', till: '', words: '', key: newKey() });
    const [e, d] = [form.errors as Errors, form.data];
    const [half, setHalf] = useState('');
    const here = f.signs.map((s) => s.key).filter((k, i, a) => a.indexOf(k) === i);
    // Over midnight: an end before the beginning belongs to the next day.
    const next = (x: string) => new Date(Date.parse(`${x}T12:00:00Z`) + 86_400_000).toISOString().slice(0, 10);
    return (
        <Card area="support" title="Cross out wrong numbers" note="They stay readable. Your reason and your name stand beside them">
            <form noValidate className="grid gap-4" onSubmit={(ev) => { ev.preventDefault(); if (!d.since || !d.till) { setHalf('Choose from when until when.'); return; } form.transform((x) => ({ sign: x.sign || null, since: `${x.day} ${x.since}`, till: `${x.till < x.since ? next(x.day) : x.day} ${x.till}`, words: x.words, key: x.key }) as never); form.post(`/centre/theatre/${f.id}/numbers/wrong`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <Field label="Which ones?" htmlFor="w-sign" error={e.sign}><select id="w-sign" value={d.sign} onChange={(ev) => form.setData('sign', ev.target.value as SignKey | '')}><option value="">All numbers</option>{here.map((k) => <option key={k} value={k}>{signs[k].title}</option>)}</select></Field>
                <div className="grid gap-3 sm:grid-cols-3"><Field label="Day" htmlFor="w-day"><input id="w-day" type="date" value={d.day} onChange={(ev) => form.setData('day', ev.target.value)} /></Field><Field label="From" htmlFor="w-since" error={e.since}><input id="w-since" type="time" value={d.since} onChange={(ev) => { form.setData('since', ev.target.value); setHalf(''); }} /></Field><Field label="Until" htmlFor="w-till" error={e.till}><input id="w-till" type="time" value={d.till} onChange={(ev) => { form.setData('till', ev.target.value); setHalf(''); }} /></Field></div>
                {wrong(half)}
                <Field label="Why are they not true?" htmlFor="w-words" error={e.words}><input id="w-words" maxLength={200} autoComplete="off" value={d.words} onChange={(ev) => { form.setData('words', ev.target.value); form.clearErrors(); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>Cross them out</Button></div>
            </form>
        </Card>
    );
}

function With({ f, l }: { f: NumbersFile; l: MonitorWith }) {
    const [ends, setEnds] = useState(false);
    const s = monitorLook[l.state];
    return (
        <li className="border-b border-line pb-3 last:border-0"><div className="flex flex-wrap items-center gap-2"><b className="font-head text-lg break-words">{l.monitor}</b><Pill area={l.till ? 'setup' : s.area}>{l.till ? 'Ended' : s.words}</Pill></div><p>{l.place}, since {clock(l.since)}, {l.by}</p>
            {l.compared && <p>Compared with the screen: {l.compared.by}, {clock(l.compared.at)}</p>}
            {l.till && <p>{l.ended}, {clock(l.till)}{l.wrong && '. Its numbers are not shown'}</p>}
            {!l.till && l.state === 'clock' && <p className="font-semibold">The clock of the device is {driftWords(l.drift)}. The times here are put right.</p>}
            {!l.till && f.may && (ends ? <div className="mt-2 flex flex-wrap gap-2"><Button quiet onClick={() => setEnds(false)}>Back</Button><Button onClick={() => router.post(`/centre/theatre/${f.id}/numbers/${l.id}/end`, {}, { preserveScroll: true })}>End it now</Button></div> : <Button quiet icon={Unplug} className={`${small} mt-2`} aria-label={`End the connection of ${l.monitor}`} onClick={() => setEnds(true)}>End the connection</Button>)}</li>
    );
}

/** What the monitors wrote during one operation. A copy for the record, and never an alarm. */
export default function TheatreNumbers({ file: f, ...frame }: CentreFrame & { file: NumbersFile }) {
    const [form, setForm] = useState<'connect' | 'type' | 'cross' | null>(null);
    const on = f.links.some((l) => !l.till);
    const { stale } = useLive('file', f, 20, f.open);
    const head = numbersHead(f);
    const close = () => setForm(null);
    const toSee = f.links.find((l) => !l.till && !l.sure && (l.quiet ?? 0) < gapMinutes && l.last);
    const now = newest(f);
    const sum = f.gaps.reduce((n, g) => n + g.minutes, 0);
    const count = Math.max(0, ...f.signs.map((s) => s.points.filter((p) => p[2] === 'monitor').length));
    const say = (l: MonitorWith, same: boolean) => router.post(`/centre/theatre/${f.id}/numbers/${l.id}/same`, { same }, { preserveScroll: true });
    return (
        <CentreShell at="theatre" title="Numbers" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/theatre/${f.id}`)}>The operation</Button></div>
            {f.open && <p className="mb-3 rounded-2xl border-2 border-ink p-3 text-lg"><b>This page has no alarm.</b> Look at the monitor beside the patient. What it shows counts.</p>}
            {stale && <p role="alert" className="mb-3 rounded-2xl border-[3px] border-bad bg-[#fff5f6] p-4 text-lg font-bold text-bad">This page is old. Nothing new comes in. Look at your internet, and at the monitor.</p>}
            <section role={head.state === 'quiet' || head.state === 'missing' ? 'alert' : undefined} data-area={head.area} className={`hero rounded-3xl p-5 lg:p-7 ${head.state === 'quiet' ? 'border-[3px] border-bad' : ''}`}><p className="break-words">{f.name}{f.number !== null && `, file ${f.number}`}. {f.what}</p><h2 className="mt-1 text-3xl break-words">{head.title}</h2><p className="mt-1 text-lg break-words">{head.text}</p>
                {f.may && form === null && <div className="mt-4 flex flex-wrap gap-2.5">{f.open && <Button icon={PlugZap} quiet={on} className={on ? '' : 'min-h-14 max-sm:w-full'} onClick={() => setForm('connect')}>{on ? 'One more monitor' : 'Connect a monitor'}</Button>}<Button icon={PencilLine} quiet={head.state !== 'quiet'} className={head.state === 'quiet' ? 'min-h-14 max-sm:w-full' : ''} onClick={() => setForm('type')}>Write by hand</Button>{f.signs.length > 0 && <Button quiet icon={X} onClick={() => setForm('cross')}>Cross out</Button>}</div>}</section>
            {form && <div className="mt-4">{form === 'connect' ? <Connect f={f} onDone={close} /> : form === 'type' ? <Type f={f} onDone={close} /> : <Cross f={f} onDone={close} />}</div>}
            {toSee && f.may && <section aria-label="Compare" className="mt-4 rounded-3xl border-[3px] border-k p-4 sm:p-5" data-area="support"><h2 className="text-2xl">Look at the screen of {toSee.monitor}, {toSee.place}</h2><p className="mt-1">Does it show the same as here, for this patient?{toSee.compared && ' There was a long pause, so please look again.'}</p><div className="mt-3 flex flex-wrap gap-2.5"><Button icon={Check} className="min-h-14 flex-1" onClick={() => say(toSee, true)}>Yes, the same</Button><Button quiet icon={CircleAlert} className="min-h-14" onClick={() => say(toSee, false)}>No, not the same</Button></div></section>}
            {on && now.length > 0 && <Card title="The last numbers" note={`As they came. Older than ${gapMinutes} minutes is not shown as now, blood pressure and temperature 15 minutes`} className="mt-4"><dl className="grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-3 lg:grid-cols-4">{now.map((n) => <div key={n.key + n.unit} className="min-w-0 border-l-4 border-line pl-3"><dt className="leading-tight">{n.title}</dt><dd><span className="num font-head text-3xl font-bold">{n.value ?? '–'}</span>{n.value !== null && <span className="text-mute"> {n.unit}</span>}<span className={`block ${n.value === null ? 'font-semibold text-bad' : 'text-mute'}`}>{n.ago < 1 ? 'just now' : n.value === null ? `nothing for ${spanWords(n.ago)}` : `${spanWords(n.ago)} ago`}{n.value !== null && n.typed && ', typed'}</span></dd></div>)}</dl></Card>}
            <Tiles tiles={[{ area: 'support', icon: Activity, value: String(count), label: 'Minutes with numbers' }, { area: sum > 0 ? 'store' : 'money', icon: Clock, value: `${sum} min`, label: 'Without numbers', note: f.gaps.length === 0 ? undefined : f.gaps.length === 1 ? '1 gap' : `${f.gaps.length} gaps` }, { area: 'day', icon: PencilLine, value: String(f.typed.length), label: 'Typed by hand' }, { area: 'control', icon: X, value: String(f.marks.filter((m) => !m.undone).length), label: 'Crossed out' }]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.7fr_1fr]">
                <div className="grid min-w-0 gap-4"><Strips f={f} /></div>
                <div className="grid min-w-0 gap-4">
                    {f.links.length > 0 && <Card title="Monitors"><ul className="grid gap-3">{f.links.map((l) => <With key={l.id} f={f} l={l} />)}</ul></Card>}
                    <Card title="Gaps" note={`More than ${gapMinutes} minutes without a number`}>{f.gaps.length ? <ul className="grid gap-2">{f.gaps.map((g) => <li key={g.from + g.monitor} className="border-b border-line pb-2 last:border-0"><b className="num">{g.from.slice(11)} to {g.open ? 'now' : g.till.slice(11)}</b>, {spanWords(g.minutes)}<span className="block text-mute">{g.monitor}</span></li>)}</ul> : <p>{f.links.length ? 'None.' : 'No monitor was connected.'}</p>}</Card>
                    {f.typed.length > 0 && <Card title="Typed by hand"><ul className="grid gap-2">{f.typed.map((t) => <li key={t.id} className="border-b border-line pb-2 break-words last:border-0"><b className="num">{t.at.slice(11)}</b> {signKeys.flatMap((k) => (t.values[k] ? [`${signs[k].title} ${t.values[k]![0]} ${t.values[k]![1]}`] : [])).join(', ')}<span className="block text-mute">{t.by}{t.written && `, typed in at ${clock(t.written)}`}</span></li>)}</ul></Card>}
                    {f.marks.length > 0 && <Card title="Crossed out"><ul className="grid gap-2">{f.marks.map((m) => <li key={m.id} className={`border-b border-line pb-2 break-words last:border-0 ${m.undone ? 'opacity-60' : ''}`}><b>{m.sign ? signs[m.sign].title : 'All numbers'}, {m.since.slice(11)} to {m.till.slice(11)}</b><span className="block">{m.words}</span><span className="block text-mute">{m.by}{m.undone && `. Taken back by ${m.undone}`}</span>{!m.undone && f.may && <Button quiet className={`${small} mt-1`} aria-label={`They were right: ${m.words}`} onClick={() => router.post(`/centre/theatre/${f.id}/numbers/wrong/${m.id}/undo`, {}, { preserveScroll: true })}>They were right</Button>}</li>)}</ul></Card>}
                </div>
            </div>
        </CentreShell>
    );
}
