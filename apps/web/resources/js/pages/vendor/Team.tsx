import { land } from '@bwm/domain/place';
import type { Area } from '@bwm/design';
import { router, useForm } from '@inertiajs/react';
import { Check, Clock, UserPlus, X, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { List } from '@/kit/List';
import { Button, Card, Choice, Field, Pill } from '@/kit/ui';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

interface Person { id: string; name: string; phone: string; role: string; key: string; admin: boolean; branch: { id: string; name: string } | null; status: 'invited' | 'late' | 'active' | 'stopped' }
const looks: Record<Person['status'], [Area, LucideIcon, string]> = { active: ['money', Check, 'Works here'], invited: ['day', Clock, 'Invited'], late: ['store', Clock, 'Came too late'], stopped: ['support', X, 'Stopped'] };

export default function Team({ team, branches, ...frame }: VendorFrame & { team: Person[]; branches: { id: string; name: string }[] }) {
    const [adding, setAdding] = useState(false);
    const [sure, setSure] = useState('');
    const form = useForm({ name: '', phone: '', role: 'vendor-catalogue-and-order-staff', branch: '' });
    const roles = [
        { key: 'vendor-catalogue-and-order-staff', title: 'Products and orders', note: 'Of all branches' }, { key: 'vendor-admin', title: 'Admin', note: 'Also licences, company and team' },
        ...(frame.new.includes('after-sale') ? [{ key: 'sales-agent', title: 'Sales agent', note: 'Writes prices. Sees no orders and no accounts' }, { key: 'returns-officer', title: 'Returns officer', note: 'Repairs, loans and what comes back. Sends no money' }] : []),
    ];
    const again = (p: Person) => { form.setData({ name: p.name, phone: p.phone, role: p.branch ? 'vendor-catalogue-and-order-staff' : p.key, branch: p.branch?.id ?? '' }); form.clearErrors(); setAdding(true); window.scrollTo(0, 0); };
    return (
        <VendorShell at="team" title="Team" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{team.filter((p) => p.status === 'active').length} with access</h2><p className="mt-1 text-lg">Each person signs in with their own phone number.</p></div>
                {!adding && <Button icon={UserPlus} className="min-h-14 max-sm:w-full" onClick={() => { form.reset(); setAdding(true); }}>Invite somebody</Button>}
            </section>
            {adding && (
                <Card title="Invite" className="mt-4 max-w-4xl">
                    <form noValidate className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/vendor/team', { onSuccess: () => setAdding(false) }); }}>
                        <div className="grid gap-4 sm:grid-cols-2"><Field label="Name" htmlFor="name" error={form.errors.name}><input id="name" autoComplete="off" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field><Field label="Phone number" htmlFor="phone" error={form.errors.phone}><input id="phone" type="tel" autoComplete="off" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} placeholder={land().phone.example} /></Field></div>
                        <div role="group" aria-label="What may this person do?" className="grid gap-2.5 sm:grid-cols-2">{roles.map((r) => <Choice key={r.key} on={form.data.role === r.key && !form.data.branch} onPick={() => form.setData((d) => ({ ...d, role: r.key, branch: '' }))} title={r.title} note={r.note} />)}{branches.map((b) => <Choice key={b.id} on={form.data.branch === b.id} onPick={() => form.setData((d) => ({ ...d, role: 'vendor-catalogue-and-order-staff', branch: b.id }))} title={`Only ${b.name}`} note="Its orders and its shelf, nothing else" />)}</div>
                        <div className="flex flex-wrap gap-2.5"><Button type="submit" icon={Check} className="max-sm:w-full" disabled={form.processing}>Send the invitation</Button><Button quiet className="max-sm:w-full" onClick={() => setAdding(false)}>Back</Button></div>
                    </form>
                </Card>
            )}
            <Card title="People" className="mt-4">
                <List rows={team} id={(p) => p.id} caption="People" empty="Nobody yet." columns={[
                    { title: 'Name', cell: (p) => <span><b className="font-head text-lg">{p.name}</b><span className="block text-mute">{p.phone}</span></span> },
                    { title: 'Role', cell: (p) => <span>{p.role}{p.branch && <span className="block text-mute">{p.branch.name}</span>}</span> },
                    { title: 'State', cell: (p) => { const [area, icon, words] = looks[p.status]; return <Pill area={area} icon={icon}>{words}</Pill>; } },
                    { title: '', right: true, cell: (p) => (p.id === frame.me.id ? <span className="text-mute">You</span> : p.status === 'late' || p.status === 'stopped' ? <Button quiet className="!min-h-11" aria-label={`Invite ${p.name} again`} onClick={() => again(p)}>Invite again</Button> : sure === p.id ? <Button className="!min-h-11" onClick={() => router.post(`/vendor/team/${p.id}/stop`, {}, { onFinish: () => setSure('') })}>Yes, stop</Button> : <Button quiet className="!min-h-11" aria-label={`Stop the access of ${p.name}`} onClick={() => setSure(p.id)}>Stop access</Button>) },
                ]} />
            </Card>
        </VendorShell>
    );
}
