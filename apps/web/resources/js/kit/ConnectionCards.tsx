import type { Area } from '@bwm/design';
import { router, useForm } from '@inertiajs/react';
import { BellRing, Check, CircleAlert, FileCheck2, Globe, Mail, MessageCircle, MessageSquareText, Pencil, Pill as PillIcon, Plug, PlugZap, Power, ScanEye, Signature, Video, type LucideIcon } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button, Card, Choice, Field, IconBox, Pill } from './ui';

interface Offer { key: string; title: string; fields: { key: string; label: string; secret: boolean; optional?: boolean }[] }
export interface ConnectionKind {
    kind: string; title: string; what: string; services: Offer[]; shared: boolean; closed: boolean;
    connected: { service: string; title: string; active: boolean; shares: boolean; values: Record<string, string>; testedAt: string | null; testOk: boolean | null; testNote: string | null; practice: boolean; hook: { address: string; word: string | null } | null } | null;
}

const looks: Record<string, [LucideIcon, Area]> = { claims: [FileCheck2, 'support'], viewer: [ScanEye, 'control'], push: [BellRing, 'day'], sms: [MessageSquareText, 'support'], whatsapp: [MessageCircle, 'money'], email: [Mail, 'centres'], online: [Globe, 'day'], call: [Video, 'money'], sign: [Signature, 'centres'], medicines: [PillIcon, 'store'] };
export const works = (c: ConnectionKind) => !!c.connected?.active && c.connected.testOk === true;

function State({ c }: { c: ConnectionKind }) {
    if (!c.connected) return c.shared ? <Pill area="centres" icon={Check}>From HQ</Pill> : <Pill area="setup" icon={Plug}>Not connected</Pill>;
    if (!c.connected.active) return <Pill area="control" icon={Power}>Off</Pill>;
    if (c.connected.testOk === null) return <Pill area="day" icon={PlugZap}>Not tested</Pill>;
    return c.connected.testOk ? <Pill area="money" icon={Check}>Works</Pill> : <Pill area="store" icon={CircleAlert}>Does not work</Pill>;
}

function Connect({ c, base, onDone }: { c: ConnectionKind; base: string; onDone: () => void }) {
    const first = c.connected?.service ?? (c.services.length === 1 ? c.services[0]!.key : '');
    const [service, setService] = useState(first);
    const form = useForm<{ service: string; keys: Record<string, string> }>({ service: first, keys: c.connected?.values ?? {} });
    const offer = c.services.find((s) => s.key === service);
    const pick = (key: string) => { setService(key); form.setData({ service: key, keys: key === c.connected?.service ? c.connected.values : {} }); };
    const save = (e: FormEvent) => { e.preventDefault(); form.put(`${base}/connections/${c.kind}`, { onSuccess: (p) => { if ((p.props.message as { kind?: string } | null)?.kind === 'done') onDone(); } }); };
    return (
        <form onSubmit={save} noValidate className="mt-4 grid gap-4 border-t border-line pt-4">
            {c.services.length > 1 && <div className="grid gap-2.5" role="group" aria-label="Which service?">{c.services.map((s) => <Choice key={s.key} on={service === s.key} onPick={() => pick(s.key)} title={s.title} />)}</div>}
            {offer?.fields.map((f) => {
                const kept = f.secret && c.connected?.service === service;
                return <Field key={f.key} label={f.label} unit={kept ? 'saved, leave empty to keep it' : undefined} htmlFor={`${c.kind}-${f.key}`}><input id={`${c.kind}-${f.key}`} type={f.secret ? 'password' : 'text'} autoComplete={f.secret ? 'new-password' : 'off'} value={form.data.keys[f.key] ?? ''} onChange={(e) => form.setData('keys', { ...form.data.keys, [f.key]: e.target.value })} /></Field>;
            })}
            {offer && <p className="text-mute">You find these in your account at the service. We lock them, and never show a secret again.</p>}
            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" icon={Check} className="flex-1" disabled={!offer || form.processing}>Save</Button></div>
        </form>
    );
}

/** One card per outside service. HQ and centres use the same cards. */
export function ConnectionCards({ connections, base, canShare = false }: { connections: ConnectionKind[]; base: string; canShare?: boolean }) {
    const [open, setOpen] = useState<string | null>(null);
    const [email, setEmail] = useState('');
    const [busy, setBusy] = useState<string | null>(null);
    const send = (kind: string, step: string, data: Record<string, string | boolean> = {}) => router.post(`${base}/connections/${kind}/${step}`, data, { preserveScroll: step !== 'test', onStart: () => setBusy(kind), onFinish: () => setBusy(null) });
    return (
        <div className="grid items-start gap-4 lg:grid-cols-2 xl:grid-cols-3">
            {connections.map((c) => {
                const [icon, area] = looks[c.kind] ?? [Plug, 'setup' as const];
                const on = c.connected;
                return (
                    <Card key={c.kind} area="setup">
                        <div className="flex items-start gap-3"><IconBox icon={icon} area={area} /><div className="min-w-0 flex-1"><h3 className="text-xl">{c.title}</h3>{on && <p>{on.title}</p>}<div className="mt-1.5"><State c={c} /></div></div></div>
                        <p className="mt-3">{c.what}</p>
                        {!on && c.shared && <p className="mt-2 text-mute">HQ sends for you. Connect your own to use your own name and number.</p>}
                        {on?.practice && <p className="mt-2 rounded-2xl bg-[#fff1cf] p-3">Practice keys: no real money moves.</p>}
                        {on?.testedAt && <p className="mt-2 text-mute">Last test {on.testedAt}{on.testNote && `: ${on.testNote}`}</p>}
                        {c.closed ? <Button quiet className="mt-4 w-full" onClick={() => router.visit('/centre/package')}>Not in your package. Look at add-ons</Button> : open === c.kind ? <Connect c={c} base={base} onDone={() => setOpen(null)} /> : (
                            <div className="mt-4 grid gap-2.5">
                                {on && on.active && c.kind === 'email' && <Field label="Send the test to" htmlFor="test-email"><input id="test-email" type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} placeholder="you@example.co.za" /></Field>}
                                {on?.active && <Button icon={PlugZap} disabled={busy === c.kind} onClick={() => send(c.kind, 'test', c.kind === 'email' ? { email } : {})} aria-label={`Test ${c.title}`}>{busy === c.kind ? 'One moment' : ['online', 'call', 'sign', 'medicines', 'claims', 'viewer'].includes(c.kind) ? 'Test the keys' : 'Send a test to me'}</Button>}
                                <div className="flex flex-wrap gap-2.5">
                                    <Button quiet={!!on} icon={on ? Pencil : Plug} className="flex-1" onClick={() => setOpen(c.kind)} aria-label={`${on ? 'Change' : 'Connect'} ${c.title}`}>{on ? 'Change' : 'Connect'}</Button>
                                    {on && <Button quiet icon={Power} className="flex-1" onClick={() => send(c.kind, 'turn', { active: !on.active })} aria-label={`Turn ${c.title} ${on.active ? 'off' : 'on'}`}>{on.active ? 'Turn off' : 'Turn on'}</Button>}
                                </div>
                                {on && canShare && <button type="button" role="switch" aria-checked={on.shares} onClick={() => send(c.kind, 'share', { shared: !on.shares })} className="flex min-h-12 items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line px-3.5 text-left"><span>Centres may use it<span className="block text-mute">HQ pays for their messages</span></span><span className={`flex h-7 w-12 shrink-0 items-center rounded-full p-1 ${on.shares ? 'justify-end bg-k' : 'bg-[#8b94a8]'}`}><span className="size-5 rounded-full bg-white" /></span></button>}
                                {on?.hook && <details className="rounded-2xl bg-k-tint p-3.5"><summary className="min-h-7 cursor-pointer font-semibold">{c.kind === 'online' ? `For your ${on.title} account` : 'For your Meta account'}</summary><p className="mt-2">Webhook address:</p><p className="font-semibold break-all">{on.hook.address}</p>{on.hook.word && <><p className="mt-2">Verify token:</p><p className="font-semibold break-all">{on.hook.word}</p></>}</details>}
                            </div>
                        )}
                    </Card>
                );
            })}
        </div>
    );
}
