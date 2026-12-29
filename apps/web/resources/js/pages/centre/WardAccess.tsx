import { leftOut, longWords, lookedShare, waitsForLook, type AccessPage, type OpeningRow } from '@bwm/domain/ward-access';
import { router, useForm } from '@inertiajs/react';
import { Check, DoorOpen, Eye, ShieldCheck, TriangleAlert, Users } from 'lucide-react';
import { useState } from 'react';
import { BedTabs } from '@/kit/beds';
import { CentreShell } from '@/kit/CentreShell';
import { ChartCard, ColumnChart } from '@/kit/charts';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Chips, small, taken, WordsForm } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

const names = (all: string[]) => (all.length > 6 ? `${all.slice(0, 6).join(', ')} and ${all.length - 6} more` : all.join(', '));

function Rule({ p, onDone }: { p: AccessPage; onDone: () => void }) {
    const r = p.rule;
    const form = useForm({ on: true, before: r ? String(r.before) : '', after: r ? String(r.after) : '', open: r ? String(r.open) : '', always: r?.always ?? [], words: '' });
    const out = leftOut(p.people, form.data.always);
    const minutes = (k: 'before' | 'after' | 'open', label: string, unit: string) => <Field label={label} unit={unit} htmlFor={`rule-${k}`} error={form.errors[k]}><input id={`rule-${k}`} inputMode="numeric" autoComplete="off" value={form.data[k]} onChange={(e) => { form.setData(k, e.target.value); form.clearErrors(k); }} /></Field>;
    const flip = (k: string) => form.setData('always', form.data.always.includes(k) ? form.data.always.filter((x) => x !== k) : [...form.data.always, k]);
    return (
        <form noValidate className="grid gap-5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/access', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}>
            <fieldset><legend className="font-semibold">Who sees every ward, always?</legend><p className="mb-2 text-mute">Your choice. All others open the ward where they are planned.</p>
                <div className="grid gap-2 sm:grid-cols-2">{p.roles.map((x) => { const on = form.data.always.includes(x.key); return <button key={x.key} type="button" role="checkbox" aria-checked={on} onClick={() => flip(x.key)} className={`flex min-h-14 items-center gap-3 rounded-2xl border-2 p-3 text-left ${on ? 'border-k bg-k-tint' : 'border-line'}`}><span className={`grid size-7 shrink-0 place-items-center rounded-lg border-2 ${on ? 'border-k bg-k text-white' : 'border-[#8b94a8]'}`}>{on && <Check size={18} aria-hidden />}</span><span><b>{x.title}</b><span className="block text-mute">{x.people} {x.people === 1 ? 'person' : 'people'}, {x.planned} planned this week</span></span></button>; })}</div>
                {form.errors.always && <p role="alert" className="mt-1 font-semibold text-[#a3123f]">{form.errors.always}</p>}</fieldset>
            {out.length > 0 && <p className="flex gap-3 rounded-2xl bg-[#fff1cf] p-4"><TriangleAlert size={24} aria-hidden className="mt-0.5 shrink-0" /><span><b>{out.length} {out.length === 1 ? 'person has' : 'people have'} no shift this week and would see no ward:</b> {names(out)}. Plan them, or choose their role.</span></p>}
            <div className="grid gap-4 sm:grid-cols-3">{minutes('before', 'Before a shift', 'minutes')}{minutes('after', 'After a shift', 'minutes')}{minutes('open', '"I need it now" lasts', 'minutes')}</div>
            <Field label="Who decided this?" unit="for example the clinical lead and the lawyer" htmlFor="rule-words" error={form.errors.words}><input id="rule-words" autoComplete="off" maxLength={200} value={form.data.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Turn it on</Button></div>
        </form>
    );
}

function Opening({ o, check }: { o: OpeningRow; check: boolean }) {
    const [no, setNo] = useState(false);
    return (
        <li className="rounded-2xl border-[1.5px] border-line p-4">
            <div className="mb-1 flex flex-wrap gap-1.5">{o.look ? <Pill area={o.look.right ? 'money' : 'support'}>{o.look.right ? 'It was right' : 'It was not right'}</Pill> : <Pill area="day">Nobody has looked yet</Pill>}{o.ward && <Pill area="centres">{o.ward}</Pill>}</div>
            <p className="break-words"><b className="font-head text-lg">{o.who}</b> opened <b>{o.patient}</b></p><p className="text-lg break-words">“{o.why}”</p><p className="text-mute">{day(o.at.slice(0, 10))}, {o.at.slice(11)}</p>
            {o.look && <p className="mt-1 break-words text-mute">{o.look.by}, {day(o.look.at.slice(0, 10))}{o.look.words && `: ${o.look.words}`}</p>}
            {check && !o.look && (o.mine ? <p className="mt-2 text-mute">Yours. Somebody else looks at it.</p> : no ? <WordsForm path={`/centre/beds/openings/${o.id}`} name="words" label="What do you do about it?" button="It was not right" more={{ right: false }} onDone={() => setNo(false)} />
                : <div className="mt-3 flex flex-wrap gap-2.5"><Button className="!min-h-12" aria-label={`It was right: ${o.who}, ${o.patient}`} onClick={() => router.post(`/centre/beds/openings/${o.id}`, { right: true }, { preserveScroll: true })}>It was right</Button><Button quiet className="!min-h-12" aria-label={`It was not right: ${o.who}, ${o.patient}`} onClick={() => setNo(true)}>It was not right</Button></div>)}
        </li>
    );
}

/** The own rule of the hospital, and everything that was opened outside of it. */
export default function WardAccess({ page: p, ...frame }: CentreFrame & { page: AccessPage }) {
    const [change, setChange] = useState(false);
    const [off, setOff] = useState(false);
    const waits = waitsForLook(p.rows);
    const [show, setShow] = useState<'waits' | 'all'>(waits.length ? 'waits' : 'all');
    const [r, share] = [p.rule, lookedShare(p.rows)];
    const always = p.roles.filter((x) => r?.always.includes(x.key));
    const per = Object.entries(p.rows.reduce<Record<string, number>>((n, o) => ({ ...n, [o.who]: (n[o.who] ?? 0) + 1 }), {})).map(([name, many]) => ({ name, many })).sort((a, b) => b.many - a.many).slice(0, 8);
    const series = [{ name: 'It was right', values: p.chart.right }, { name: 'It was not right', values: p.chart.wrong }, { name: 'Nobody has looked yet', values: p.chart.waits }];
    return (
        <CentreShell at="beds" title="Who opens what" frame={frame}>
            <BedTabs at="access" can={{ ask: false, setup: p.can.setup }} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{!r?.on ? 'Everybody opens every ward' : waits.length ? `Look at ${waits.length} ${waits.length === 1 ? 'opening' : 'openings'}` : 'People open their own ward'}</h2><p className="mt-1 text-lg">{r?.on ? 'In an emergency anybody opens a patient at once, with a reason.' : 'You can decide that people open the ward where they are planned. Nobody is ever locked out in an emergency.'}</p></div>{p.can.set && !change && <Button icon={ShieldCheck} className="min-h-14 max-sm:w-full" onClick={() => setChange(true)}>{r?.on ? 'Change the rule' : 'Write your rule'}</Button>}</section>
            <Tiles tiles={[
                { area: r?.on ? 'money' : 'control', icon: ShieldCheck, value: r?.on ? 'On' : 'Off', label: 'Your rule' }, { area: 'day', icon: Eye, value: String(waits.length), label: 'To look at' },
                { area: 'support', icon: DoorOpen, value: String(p.rows.length), label: 'Openings in 90 days' }, { area: 'centres', icon: Users, value: share === null ? 'None' : `${share}%`, label: 'Somebody looked at' },
            ]} />
            {change && <Card title="Your rule" note="It counts from the moment you save it" className="mt-4"><Rule p={p} onDone={() => setChange(false)} /></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[2fr_1fr]">
                <Card title="Opened on another ward" note="The last 90 days"><div className="mb-3"><Chips label="Show" options={[['waits', 'To look at'], ['all', 'All']] as ['waits' | 'all', string][]} value={show} onPick={setShow} /></div>
                    {(show === 'waits' ? waits : p.rows).length === 0 ? <p>{show === 'waits' ? 'You have looked at everything.' : 'Nobody needed another ward.'}</p> : <ul className="grid gap-3">{(show === 'waits' ? waits : p.rows).slice(0, 60).map((o) => <Opening key={o.id} o={o} check={p.can.check} />)}</ul>}</Card>
                <div className="grid gap-4">
                    <Card title="The rule now">{!r ? <p>You have not written one yet.</p> : <div className="grid gap-2">
                        {r.on ? <><p><b>{longWords(r.before)}</b> before a shift to <b>{longWords(r.after)}</b> after it.</p><p>"I need it now" lasts <b>{longWords(r.open)}</b>.</p><p><b>Every ward:</b> {always.map((x) => x.title).join(', ')}</p></> : <p><b>It is off.</b></p>}
                        <p className="break-words text-mute">{r.words.replace(/\.$/, '')}. {r.by}, {day(r.at.slice(0, 10))}</p>
                        {r.on && p.can.set && (off ? <OffForm r={r} onDone={() => setOff(false)} /> : <Button quiet className={small} onClick={() => setOff(true)}>Turn it off</Button>)}</div>}</Card>
                    <Card title="Who opened most" note="Many can mean that the plan is wrong"><List rows={per} id={(x) => x.name} caption="Who opened most" empty="Nobody." columns={[{ title: 'Name', cell: (x) => <b className="break-words">{x.name}</b> }, { title: 'Times', right: true, cell: (x) => <span className="num font-bold">{x.many}</span> }]} /></Card>
                </div>
            </div>
            <ChartCard title="Openings on another ward" note="The last 14 days" className="mt-4" first="Day" labels={p.chart.labels} series={series}><ColumnChart label="Openings for each day" labels={p.chart.labels} series={series} /></ChartCard>
        </CentreShell>
    );
}

function OffForm({ r, onDone }: { r: NonNullable<AccessPage['rule']>; onDone: () => void }) {
    const form = useForm({ on: false, before: r.before, after: r.after, open: r.open, always: r.always, words: '' });
    return <form noValidate className="grid gap-3 rounded-2xl bg-k-tint p-3.5" onSubmit={(e) => { e.preventDefault(); form.post('/centre/beds/access', { preserveScroll: true, onSuccess: (x) => { if (taken(x)) onDone(); } }); }}><Field label="Who decided to turn it off, and why?" htmlFor="off-words" error={form.errors.words}><input id="off-words" autoComplete="off" maxLength={200} value={form.data.words} onChange={(e) => form.setData('words', e.target.value)} /></Field><div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Turn it off now</Button></div></form>;
}
