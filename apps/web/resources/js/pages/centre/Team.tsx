import { land } from '@bwm/domain/place';
import { router, useForm } from '@inertiajs/react';
import { BadgeCheck, Check, Clock, KeyRound, MailOpen, Pencil, UserPlus, UserRoundCheck, UserX, UsersRound } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { CentreShell } from '@/kit/CentreShell';
import { List } from '@/kit/List';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Pill } from '@/kit/ui';

interface Member { id: string; name: string; phone: string; roles: string[]; status: 'invited' | 'ended' | 'active' | 'stopped'; ends: string | null }
interface Role { key: string; title: string; group: string; summary: string }

const groups: Record<string, string> = { centre: 'Front desk and office', 'care-team': 'Doctors and care team', laboratory: 'Laboratory and imaging', hospital: 'Hospital' };
const states = { active: ['money', Check, 'Working'], invited: ['day', MailOpen, 'Invited'], ended: ['store', Clock, 'Invitation ended'], stopped: ['control', UserX, 'Stopped'] } as const;

/** Roles in groups. One person can have more than one role. */
function RolePicker({ choices, value, onChange, error }: { choices: Role[]; value: string[]; onChange: (v: string[]) => void; error?: string }) {
    const [query, setQuery] = useState('');
    const found = choices.filter((c) => `${c.title} ${c.summary}`.toLowerCase().includes(query.toLowerCase()));
    return (
        <div>
            <Field label="Roles" htmlFor="find-role" error={error}><input id="find-role" type="search" placeholder="Find a role, for example nurse" value={query} onChange={(e) => setQuery(e.target.value)} /></Field>
            {Object.entries(groups).map(([key, name]) => {
                const inGroup = found.filter((c) => c.group === key);
                return inGroup.length > 0 && (
                    <fieldset key={key} className="mt-4">
                        <legend className="mb-2 font-semibold text-mute">{name}</legend>
                        <div className="flex flex-wrap gap-2">
                            {inGroup.map((c) => {
                                const on = value.includes(c.key);
                                return <button key={c.key} type="button" aria-pressed={on} title={c.summary} onClick={() => onChange(on ? value.filter((v) => v !== c.key) : [...value, c.key])} className={`inline-flex min-h-11 items-center gap-1.5 rounded-full border-2 px-4 text-left font-semibold ${on ? 'border-k bg-k text-white' : 'border-line hover:border-k-light'}`}>{on && <Check size={18} aria-hidden />}{c.title}</button>;
                            })}
                        </div>
                    </fieldset>
                );
            })}
            {found.length === 0 && <p className="mt-3">No role found. Try another word, or ask the owner about the package.</p>}
        </div>
    );
}

export default function Team({ members, choices, ...frame }: CentreFrame & { members: Member[]; choices: Role[] }) {
    const [open, setOpen] = useState<Member | 'new' | null>(() => (new URLSearchParams(window.location.search).has('invite') ? 'new' : null));
    const [stopping, setStopping] = useState<string | null>(null);
    const form = useForm({ name: '', phone: '', roles: [] as string[] });
    const title = (key: string) => choices.find((c) => c.key === key)?.title ?? key;
    const start = (m: Member | 'new') => { form.clearErrors(); form.setData(m === 'new' ? { name: '', phone: '', roles: [] } : { name: m.name, phone: '', roles: m.roles }); setOpen(m); window.scrollTo(0, 0); };
    const after = { preserveState: true, onSuccess: (page: { props: Record<string, unknown> }) => { if ((page.props.message as { kind?: string } | null)?.kind === 'done') setOpen(null); } };
    const save = (e: FormEvent) => { e.preventDefault(); if (open === 'new') form.post('/centre/team', after); else if (open) form.put(`/centre/team/${open.id}`, after); };
    const count = (s: Member['status']) => String(members.filter((m) => m.status === s).length);

    return (
        <CentreShell at="team" title="Team" frame={frame}>
            {open ? (
                <Card title={open === 'new' ? 'Invite someone' : `Roles of ${open.name}`} note={open === 'new' ? 'They sign in with their own phone number. Never share a sign-in.' : 'The menu of this person changes at the next click.'} className="lg:max-w-4xl lg:p-7">
                    <form onSubmit={save} noValidate className="grid gap-5">
                        {open === 'new' && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Field label="Name" htmlFor="name" error={form.errors.name}><input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
                                <Field label="Phone number" htmlFor="phone" error={form.errors.phone}><input id="phone" type="tel" inputMode="tel" placeholder={land().phone.example} value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} /></Field>
                            </div>
                        )}
                        <RolePicker choices={choices} value={form.data.roles} onChange={(v) => form.setData('roles', v)} error={form.errors.roles} />
                        <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => setOpen(null)}>Back</Button><Button type="submit" icon={open === 'new' ? UserPlus : Check} className="flex-1 sm:flex-none" disabled={form.processing}>{open === 'new' ? 'Invite' : 'Save roles'}</Button></div>
                    </form>
                </Card>
            ) : (
                <>
                    <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                        <div className="min-w-60 flex-1"><h2 className="text-3xl">Everyone has their own sign-in</h2><p className="mt-1 text-lg">So the log always shows who did what.</p></div>
                        <Button icon={UserPlus} className="max-sm:w-full" onClick={() => start('new')}>Invite someone</Button>
                    </section>
                    {frame.can.councils && frame.new.includes('country-rules') && <div className="mt-4"><Button quiet icon={BadgeCheck} className="max-sm:w-full" onClick={() => router.visit('/centre/local-rules')}>Numbers at the council, and rules of your country</Button></div>}
                    <Tiles tiles={[
                        { area: 'money', icon: UserRoundCheck, value: count('active'), label: 'Working', note: 'With access now' },
                        { area: 'store', icon: Clock, value: count('invited'), label: 'Invited', note: count('ended') === '0' ? 'Not signed in yet' : `${count('ended')} came too late` },
                        { area: 'control', icon: UserX, value: count('stopped'), label: 'Stopped', note: 'No access' },
                        { area: 'centres', icon: UsersRound, value: String(new Set(members.filter((m) => m.status !== 'stopped').flatMap((m) => m.roles)).size), label: 'Roles in use', note: `${choices.length} in your package` },
                    ]} />
                    <Card title="People" className="mt-4">
                        <List rows={members} id={(m) => m.id} caption="People in the team" empty="Nobody yet." columns={[
                            { title: 'Name', cell: (m) => <b className="font-head text-lg">{m.name}{m.id === frame.me.id && ' (you)'}</b> },
                            { title: 'Roles', cell: (m) => <span className="whitespace-normal">{m.roles.map(title).join(', ')}</span> },
                            { title: 'Phone', cell: (m) => m.phone },
                            { title: 'State', cell: (m) => { const [area, icon, word] = states[m.status]; return <Pill area={area} icon={icon}>{m.status === 'invited' ? `${word} until ${m.ends}` : word}</Pill>; } },
                            { title: '', right: true, cell: (m) => {
                                if (m.id === frame.me.id) return null;
                                if (m.status === 'stopped') return <Button quiet className="!min-h-11" onClick={() => router.post(`/centre/team/${m.id}/let-back-in`)} aria-label={`Let ${m.name} back in`}>Let back in</Button>;
                                if (m.status === 'ended' && stopping !== m.id) return <span className="inline-flex flex-wrap gap-2"><Button icon={MailOpen} className="!min-h-11 flex-1" onClick={() => router.post(`/centre/team/${m.id}/invite-again`)} aria-label={`Invite ${m.name} again`}>Invite again</Button><Button quiet className="!min-h-11 flex-1" onClick={() => setStopping(m.id)} aria-label={`Stop access of ${m.name}`}>Stop access</Button></span>;
                                if (stopping === m.id) return <span className="inline-flex flex-wrap gap-2"><Button quiet className="!min-h-11 flex-1" onClick={() => setStopping(null)}>Keep</Button><Button area="store" className="!min-h-11 flex-1" onClick={() => router.post(`/centre/team/${m.id}/stop`, {}, { onFinish: () => setStopping(null) })}>Yes, stop</Button></span>;
                                return <span className="inline-flex flex-wrap gap-2"><Button quiet icon={Pencil} className="!min-h-11 flex-1" onClick={() => start(m)} aria-label={`Change roles of ${m.name}`}>Roles</Button>{m.status === 'active' && !m.roles.includes('centre-owner') && <Button quiet icon={KeyRound} className="!min-h-11 flex-1" onClick={() => router.post(`/centre/team/${m.id}/new-password`)} aria-label={`${m.name} forgot the password`}>Forgot password</Button>}<Button quiet className="!min-h-11 flex-1" onClick={() => setStopping(m.id)} aria-label={`Stop access of ${m.name}`}>Stop access</Button></span>;
                            } },
                        ]} />
                    </Card>
                </>
            )}
        </CentreShell>
    );
}
