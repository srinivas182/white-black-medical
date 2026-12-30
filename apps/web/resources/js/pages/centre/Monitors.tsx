import { driftWords, monitorLook, monitorSettings, signKeys, signs, type CodeRow, type MonitorList, type MonitorRow, type SignKey } from '@bwm/domain/monitors';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Copy, HeartPulse, KeyRound, MonitorOff, Plus, Trash2, Unplug } from 'lucide-react';
import { useState } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small, taken, wrong } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';
import { useLive } from '@/kit/useLive';

const clock = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
type Errors = Record<string, string | undefined>;

function About({ m, p, onDone }: { m: MonitorRow | null; p: MonitorList; onDone: () => void }) {
    const form = useForm({ name: m?.name ?? '', place: m?.place ?? '', serial: m?.serial ?? '', machine: m?.machine ?? '' });
    const [e, d] = [form.errors as Errors, form.data];
    const set = (more: Partial<typeof d>) => { form.setData((x) => ({ ...x, ...more })); form.clearErrors(); };
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4 sm:grid-cols-2" onSubmit={(ev) => { ev.preventDefault(); form.transform((x) => ({ ...x, machine: x.machine || null }) as never); form.post(m ? `/centre/theatre/monitors/${m.id}` : '/centre/theatre/monitors', { preserveScroll: true, onSuccess: (r) => { if (taken(r)) onDone(); } }); }}>
            <Field label="Name" unit="stick it on the device too" htmlFor="m-name" error={e.name}><input id="m-name" maxLength={80} autoComplete="off" value={d.name} onChange={(ev) => set({ name: ev.target.value })} /></Field>
            <Field label="Room" htmlFor="m-place" error={e.place}><input id="m-place" maxLength={80} autoComplete="off" value={d.place} onChange={(ev) => set({ place: ev.target.value })} /></Field>
            <Field label="Number of the device" unit="can stay empty" htmlFor="m-serial" error={e.serial}><input id="m-serial" maxLength={60} autoComplete="off" value={d.serial} onChange={(ev) => set({ serial: ev.target.value })} /></Field>
            <Field label="On your list of machines" unit="then its service stands here" htmlFor="m-machine" error={e.machine}><select id="m-machine" value={d.machine} onChange={(ev) => set({ machine: ev.target.value })}><option value="">Not on it</option>{p.machines.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</select></Field>
            <div className="flex flex-wrap gap-2.5 sm:col-span-2"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>Save</Button></div>
        </form>
    );
}

function Codes({ m, onDone }: { m: MonitorRow; onDone: () => void }) {
    const known = m.codes.map((c) => c.code);
    const [rows, setRows] = useState<(Omit<CodeRow, 'sign'> & { sign: SignKey | '' | 'none' })[]>([...m.codes.map((c) => ({ ...c, sign: c.sign || ('none' as const) })), ...m.strange.filter((s) => !known.includes(s.code)).map((s) => ({ code: s.code, sign: '' as const, unit: s.unit }))]);
    const form = useForm({ compared: false as boolean });
    const [half, setHalf] = useState('');
    const e = form.errors as Errors;
    const set = (i: number, more: Partial<(typeof rows)[number]>) => { setRows(rows.map((r, k) => (k === i ? { ...r, ...more } : r))); setHalf(''); form.clearErrors(); };
    const units = m.strange.filter((s) => s.why === 'unit');
    return (
        <form noValidate className="mt-3 grid gap-3 rounded-2xl bg-k-tint p-4" onSubmit={(ev) => { ev.preventDefault(); if (rows.some((r) => r.sign === '' || !r.code.trim())) { setHalf('Choose for each code what it means, or "Not used here".'); return; } form.transform((d) => ({ ...d, codes: rows.map((r) => ({ code: r.code, sign: r.sign === 'none' ? '' : r.sign, unit: r.unit })) }) as never); form.post(`/centre/theatre/monitors/${m.id}/codes`, { preserveScroll: true, onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
            <p>Codes that came in stand here already. A person chooses, we never guess, and nothing is converted.</p>
            {units.map((u) => <p key={u.code} className="rounded-2xl bg-white p-3 font-semibold">{u.code} came with another unit: {u.unit || 'none'}. Its numbers are not kept.</p>)}
            {rows.map((r, i) => <div key={i} className="grid gap-2 rounded-2xl bg-white p-3 sm:grid-cols-[1fr_1.6fr_0.8fr_auto] sm:items-end"><Field label="Code of the monitor" htmlFor={`c-${i}`}><input id={`c-${i}`} maxLength={60} autoComplete="off" value={r.code} onChange={(ev) => set(i, { code: ev.target.value })} /></Field>
                <Field label="Means" htmlFor={`s-${i}`}><select id={`s-${i}`} value={r.sign} onChange={(ev) => { const sign = ev.target.value as SignKey | '' | 'none'; set(i, { sign, unit: sign !== '' && sign !== 'none' && !signs[sign].units.includes(r.unit) ? signs[sign].units[0]! : r.unit }); }}><option value="">Choose</option>{signKeys.map((k) => <option key={k} value={k}>{signs[k].title}</option>)}<option value="none">Not used here</option></select></Field>
                {r.sign !== '' && r.sign !== 'none' ? <Field label="Its unit" htmlFor={`u-${i}`}><select id={`u-${i}`} value={r.unit} onChange={(ev) => set(i, { unit: ev.target.value })}>{signs[r.sign].units.map((u) => <option key={u}>{u}</option>)}</select></Field> : <span />}
                <Button quiet icon={Trash2} aria-label={`Leave out code ${r.code || i + 1}`} onClick={() => setRows(rows.filter((_, k) => k !== i))}>Out</Button><div className="sm:col-span-4">{wrong(e[`codes.${i}`] ?? e[`codes.${i}.code`])}</div></div>)}
            <Button quiet icon={Plus} className={`${small} justify-self-start`} onClick={() => setRows([...rows, { code: '', sign: '', unit: '' }])}>One more code</Button>
            <div><label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.compared} onChange={(ev) => { form.setData('compared', ev.target.checked); form.clearErrors(); }} className="!size-6 !min-h-0 shrink-0" />I compared each line with the screen of the monitor, without a patient</label>{wrong(e.compared)}</div>
            {wrong(half || e.codes)}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" className="min-h-14 flex-1" disabled={form.processing}>Save the codes</Button></div>
        </form>
    );
}

type Open = 'about' | 'codes' | 'key' | 'stop' | null;

function One({ m, p, fresh, place }: { m: MonitorRow; p: MonitorList; fresh: string | null; place: string }) {
    const [open, setOpen] = useState<Open>(null);
    const [copied, setCopied] = useState(false);
    const s = monitorLook[m.state];
    const text = fresh ? monitorSettings(window.location.origin, place, fresh, p.every) : '';
    const close = () => setOpen(null);
    const post = (what: string) => router.post(`/centre/theatre/monitors/${m.id}/${what}`, {}, { preserveScroll: true, onSuccess: close });
    const used = m.codes.filter((c) => c.sign !== '');
    return (
        <li className={`min-w-0 rounded-3xl border-[1.5px] border-line p-4 sm:p-5 ${open === 'codes' ? 'lg:col-span-2' : ''}`}><div className="flex flex-wrap items-start justify-between gap-2"><div className="min-w-0"><h3 className="font-head text-xl font-bold break-words">{m.name}</h3><p className="break-words">{m.place}{m.serial && `, ${m.serial}`}</p></div><Pill area={s.area}>{s.words}</Pill></div>
            {s.next && <p className="mt-1">{s.next}</p>}
            {m.state === 'clock' && <p className="font-semibold">Its clock is {driftWords(m.drift)}.</p>}
            {m.with && <p className="mt-1"><b>With {m.with.name}</b> since {clock(m.with.since)}. <button type="button" className="min-h-11 font-semibold underline" onClick={() => router.visit(`/centre/theatre/${m.with!.id}/numbers`)}>See the numbers</button></p>}
            <p className="mt-1 text-mute">{m.heard ? `Heard ${clock(m.heard)}` : 'Not heard yet'}. {used.length ? `Knows ${used.map((c) => signs[c.sign as SignKey].title.toLowerCase()).join(', ')}` : 'No code explained'}{m.service && `. Next service ${day(m.service)}`}</p>
            {m.out && <p className="mt-1 font-semibold text-bad">Your list of machines says: do not use it.</p>}
            {m.strange.length > 0 && <p className="mt-2 rounded-2xl bg-[#fff1cf] p-3"><b>{m.strange.length === 1 ? 'One code needs you:' : `${m.strange.length} codes need you:`}</b> <span className="break-words">{m.strange.map((c) => c.code).join(', ')}</span></p>}
            {fresh && <section aria-label="The settings" className="mt-3 rounded-2xl bg-[#fff1cf] p-4"><p><b>You see this once.</b> The technician puts it into the program beside the monitor.</p><pre data-testid="monitor-settings" className="my-3 overflow-x-auto rounded-2xl bg-white p-3.5 text-base whitespace-pre-wrap break-all">{text}</pre><Button quiet icon={Copy} onClick={() => { void navigator.clipboard.writeText(text).then(() => setCopied(true)); }}>{copied ? 'Copied' : 'Copy the settings'}</Button></section>}
            {p.can && (open === 'about' ? <About m={m} p={p} onDone={close} /> : open === 'codes' ? <Codes m={m} onDone={close} /> : open === 'key' || open === 'stop' ? <div className="mt-3 rounded-2xl bg-k-tint p-4"><p>{open === 'key' ? 'The old key stops at once. The program beside the monitor needs the new one.' : 'Nothing comes in any more, also for an operation that goes on now.'}</p><div className="mt-3 flex flex-wrap gap-2.5"><Button quiet onClick={close}>Back</Button><Button onClick={() => post(open)}>{open === 'key' ? 'Make a new key now' : 'End it now'}</Button></div></div>
                : <div className="mt-3 flex flex-wrap gap-2"><Button quiet className={small} aria-label={`Change ${m.name}`} onClick={() => setOpen('about')}>Change</Button><Button quiet={m.strange.length === 0 && used.length > 0} className={small} aria-label={`Codes of ${m.name}`} onClick={() => setOpen('codes')}>Codes</Button><Button quiet icon={KeyRound} className={small} aria-label={`${m.keyAt ? 'New key' : 'Make the key'} for ${m.name}`} onClick={() => (m.keyAt ? setOpen('key') : post('key'))}>{m.keyAt ? 'New key' : 'Make the key'}</Button>{m.keyAt && <Button quiet icon={Unplug} className={small} aria-label={`End the key of ${m.name}`} onClick={() => setOpen('stop')}>End the key</Button>}</div>)}</li>
    );
}

/** Every monitor that can send, what it means, and how much was missed. */
export default function Monitors({ page: p, newKey, place, ...frame }: CentreFrame & { page: MonitorList; newKey: { id: string; key: string } | null; place: string }) {
    const [adds, setAdds] = useState(false);
    const { stale } = useLive('page', p, 30);
    const live = p.rows.filter((r) => r.state !== 'stopped');
    const bad = live.filter((r) => r.state === 'silent' || r.state === 'codes' || r.strange.length > 0);
    const [got, lost] = [p.chart.with, p.chart.without].map((v) => v.reduce((n, x) => n + x, 0)) as [number, number];
    const series = [{ name: 'With numbers', values: p.chart.with }, { name: 'Without', values: p.chart.without }];
    return (
        <CentreShell at="theatre" title="Monitors" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/theatre')}>Theatre</Button></div>
            {stale && <p role="alert" className="mb-3 font-semibold text-bad">Nothing new comes in. Look at your internet.</p>}
            <section data-area={bad.length ? 'day' : 'money'} className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{live.length === 0 ? 'No monitor on the list yet' : bad.length === 0 ? 'All monitors are in order' : bad.length === 1 ? '1 monitor needs you' : `${bad.length} monitors need you`}</h2><p className="mt-1 text-lg">We only listen. Nothing here can change a monitor, and its own alarm counts.</p></div>{p.can && !adds && <Button icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => setAdds(true)}>Add a monitor</Button>}</section>
            {adds && <Card area="setup" title="A new monitor" className="mt-4"><About m={null} p={p} onDone={() => setAdds(false)} /></Card>}
            <Tiles tiles={[{ area: 'money', icon: HeartPulse, value: `${live.filter((r) => r.state === 'on' || r.state === 'clock').length} of ${live.length}`, label: 'Send now' }, { area: 'store', icon: MonitorOff, value: String(live.filter((r) => r.state === 'silent').length), label: 'Not heard' }, { area: 'support', icon: Plus, value: String(live.filter((r) => r.with).length), label: 'With a patient' }, { area: 'day', icon: Unplug, value: got + lost === 0 ? '–' : `${Math.round((100 * lost) / (got + lost))} %`, label: 'Of the time without numbers', note: '14 days' }]} />
            <ul className="mt-4 grid gap-4 lg:grid-cols-2" aria-label="Monitors">{p.rows.map((m) => <One key={m.id} m={m} p={p} place={place} fresh={newKey?.id === m.id ? newKey.key : null} />)}</ul>
            <ChartCard title="Minutes in operations" note="While a monitor was connected, last 14 days" className="mt-4" labels={p.chart.labels} series={series}><ColumnChart label="Minutes in operations" labels={p.chart.labels} series={series} /></ChartCard>
        </CentreShell>
    );
}
