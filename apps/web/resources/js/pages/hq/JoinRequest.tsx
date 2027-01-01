import type { NextPlace } from '@bwm/domain/watch';
import { router, useForm } from '@inertiajs/react';
import { Check, DoorOpen, MessageSquareText, X } from 'lucide-react';
import { useState } from 'react';
import { HqShell, type HqFrame } from '@/kit/HqShell';
import { StatePill, type OutLine } from '@/kit/Outbox';
import { Button, Card, Field } from '@/kit/ui';
import { OwnGroup, WhereItGoes } from '@/kit/WhereItGoes';
import { RequestPill, type RequestLine } from './Requests';

interface Request extends RequestLine {
    needed: string[]; /** Began alone: how far it is. */ own: { council: string | null; sent: boolean; steps: number; of: number } | null;
    done: string[]; practiceNumber: string | null; contact: string; phone: string; email: string | null; reason: string | null; handledBy: string | null; sameName: boolean; partner?: { name: string; own: boolean } | null; agent?: { name: string; own: boolean } | null; before: number; message: OutLine | null;
    log: { id: number; actor: string; action: string; check: string | null; at: string }[];
}

const checks: Record<string, [string, string]> = {
    practice: ['Practice number is right', 'Look it up in the official register. The name must fit.'],
    council: ['Registered at the council', 'Look it up in the register of the council. Name, field and "active" must fit.'],
    person: ['It is really this person', 'Call a number you found yourself, not the one in the request.'],
    agreement: ['Agreement is signed', 'Package, price and data protection.'],
};
const said = (l: Request['log'][number]) => ({ 'join.checked': `ticked: ${checks[l.check ?? '']?.[0]}`, 'join.unchecked': `took back: ${checks[l.check ?? '']?.[0]}`, 'join.approved': 'said yes and opened the centre', 'join.refused': 'said no' })[l.action] ?? l.action;

export default function JoinRequest({ request: r, place: usual, groups, ...frame }: HqFrame & { request: Request; place: NextPlace | null; groups: { name: string; place: NextPlace }[] }) {
    const [refusing, setRefusing] = useState(false);
    const [busy, setBusy] = useState(false);
    const yes = useForm({ name: r.centre, here: false, group: '' });
    const place = groups.find((g) => g.name === yes.data.group)?.place ?? usual;
    const no = useForm({ reason: '' });
    const open = r.stage === 'new' || r.stage === 'checking';
    const missing = r.needed.filter((k) => !r.done.includes(k)).length;
    const tick = (key: string) => router.put(`/hq/requests/${r.id}/checks`, { checks: r.done.includes(key) ? r.done.filter((k) => k !== key) : [...r.done, key] }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const rows: [string, string][] = [['Package', r.package], ['Town', r.town], ['Practice number', r.practiceNumber ?? 'Not given. Ask for it.'], ...(r.own ? [['Number at the council', r.own.council ?? 'Not typed yet'], ['Set up alone', `${r.own.steps} of ${r.own.of} steps`]] as [string, string][] : []), ['Person', r.contact], ['Phone', r.phone], ...(r.email ? [['Email', r.email] as [string, string]] : []), ['Asked', r.asked], ...(r.handledBy ? [['Handled by', r.handledBy] as [string, string]] : [])];

    return (
        <HqShell at="requests" title={`Request ${r.number}`} frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl break-words">{r.centre}</h2><p className="mt-1 text-lg">{r.package}, {r.town}</p><p className="mt-2"><RequestPill stage={r.stage} /></p></div>
                <Button quiet className="max-sm:w-full" onClick={() => router.visit('/hq/requests')}>All requests</Button>
            </section>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    <Card title={r.needed.length === 4 ? 'Four checks' : 'Three checks'} note={open ? 'Tick each one when you have done it' : undefined}>
                        <ul className="grid gap-2.5">
                            {r.needed.map((key) => {
                                const [title, how] = checks[key]!;
                                const on = r.done.includes(key);
                                return (
                                    <li key={key}>
                                        <button type="button" role="checkbox" aria-checked={on} disabled={!open || busy} onClick={() => tick(key)} className={`flex w-full items-center gap-3.5 rounded-2xl border-2 p-3.5 text-left ${on ? 'border-k bg-k-tint' : 'border-line'}`}>
                                            <span className={`grid size-8 shrink-0 place-items-center rounded-xl border-2 ${on ? 'border-k bg-k text-white' : 'border-[#8b94a8]'}`}>{on && <Check size={20} aria-hidden />}</span>
                                            <span><b className="font-head text-lg">{title}</b><span className="block text-mute">{how}</span></span>
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    </Card>
                    {open && frame.mayOpen && !refusing && (
                        <Card title="Your answer">
                            <form noValidate onSubmit={(e) => { e.preventDefault(); yes.post(`/hq/requests/${r.id}/approve`); }} className="grid gap-4">
                                <Field label="Name of the centre" htmlFor="name" error={yes.errors.name}><input id="name" value={yes.data.name} onChange={(e) => yes.setData('name', e.target.value)} />{r.sameName && <p className="mt-1.5">A centre with this name exists. Add the suburb.</p>}</Field>
                                <OwnGroup groups={groups} value={yes.data.group} onPick={(v) => { yes.setData((d) => ({ ...d, group: v, here: false })); yes.clearErrors('here'); }} />
                                {place && <WhereItGoes place={place} here={yes.data.here} onHere={(v) => yes.setData('here', v)} error={yes.errors.here} />}
                                <div className="flex flex-wrap gap-2.5"><Button quiet icon={X} onClick={() => setRefusing(true)}>Say no</Button><Button type="submit" icon={DoorOpen} className="flex-1" disabled={yes.processing || missing > 0 || r.own?.sent === false}>{r.own?.sent === false ? 'The numbers are missing' : missing > 0 ? `${missing} ${missing === 1 ? 'check' : 'checks'} to do` : 'Yes, open the centre'}</Button></div>
                            </form>
                        </Card>
                    )}
                    {open && !frame.mayOpen && <Card title="Who decides?"><p>Tick the checks you have done. Onboarding or the super admin gives the answer.</p></Card>}
                    {open && refusing && (
                        <Card title="Why not?" note="The person who asked can read this">
                            <form noValidate onSubmit={(e) => { e.preventDefault(); no.post(`/hq/requests/${r.id}/refuse`, { onSuccess: () => setRefusing(false) }); }} className="grid gap-4">
                                <Field label="Reason" htmlFor="reason" error={no.errors.reason}><textarea id="reason" rows={3} value={no.data.reason} onChange={(e) => no.setData('reason', e.target.value)} placeholder="Say what is missing, so they can ask again" /></Field>
                                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setRefusing(false)}>Back</Button><Button type="submit" className="flex-1" disabled={no.processing}>Send this no</Button></div>
                            </form>
                        </Card>
                    )}
                    {r.message && <Card title="Message to them" action={<StatePill state={r.message.state} />}><p className="flex items-start gap-3 rounded-2xl bg-k-tint p-4"><MessageSquareText size={22} aria-hidden className="mt-0.5 shrink-0" /><span>{r.message.text}{r.message.reason && <span className="mt-1 block text-mute">{r.message.reason} Call them instead.</span>}</span></p></Card>}
                </div>
                <div className="grid gap-4">
                    <Card title="What they told us">
                        <dl className="grid gap-2.5">{rows.map(([k, v]) => <div key={k} className="flex flex-wrap justify-between gap-x-4 border-b border-line pb-2.5 last:border-0 last:pb-0"><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}</dl>
                        {r.agent && <p className="mt-3 rounded-2xl bg-k-tint p-3.5 break-words">Came through the agent <b>{r.agent.name}</b>. {r.agent.own ? 'This phone number belongs to the agent, or to an agent above, so there is no commission for it.' : 'The practice has read that this agent gets a commission.'}</p>}
                        {r.partner && <p className="mt-3 rounded-2xl bg-k-tint p-3.5 break-words">Came through <b>{r.partner.name}</b>. {r.partner.own ? 'This phone number belongs to the partner itself, so there is no fee for it.' : 'The practice has read that this partner gets a fee.'}</p>}
                        {r.before > 0 && <p className="mt-3 rounded-2xl bg-k-tint p-3.5">This phone number asked {r.before} {r.before === 1 ? 'time' : 'times'} before.</p>}
                    </Card>
                    <Card title="What happened">
                        <ul className="grid gap-3">{r.log.map((l) => <li key={l.id}><b>{l.actor}</b> {said(l)}<span className="block text-mute">{l.at}</span></li>)}<li>The request came in<span className="block text-mute">{r.asked}</span></li></ul>
                    </Card>
                </div>
            </div>
        </HqShell>
    );
}
